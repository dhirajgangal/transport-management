<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Models\Payable;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\Receivable;
use App\Domain\Accounting\Services\DieselPayableService;
use App\Domain\Accounting\Services\FreightReceivableService;
use App\Domain\Accounting\Services\MasterOpeningBalanceService;
use App\Domain\Accounting\Services\PartyLedgerService;
use App\Domain\Accounting\Services\PumpLedgerService;
use App\Domain\Fuel\Enums\DieselPaymentMode;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\TripLoad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Phase 4B — party/pump ledgers, receipts, payments, Cases A–G (synthetic fixtures).
 */
class LedgersReceiptsPaymentsTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_case_a_multi_load_round_trip_partial_allocations(): void
    {
        $ctx = $this->seedOperationalFleet('4BA');
        $cash = $this->createCashAccount($ctx);
        $parties = [
            'A' => Party::factory()->create(['company_id' => $ctx['company']->id, 'name' => 'Party A']),
            'B' => Party::factory()->create(['company_id' => $ctx['company']->id, 'name' => 'Party B']),
            'C' => Party::factory()->create(['company_id' => $ctx['company']->id, 'name' => 'Party C']),
        ];

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '0.00',
            'planned_start_date' => now()->toDateString(),
        ])->assertCreated()->json('data.trip.id');

        TripLoad::query()->where('trip_id', $tripId)->delete();

        $loadsSpec = [
            [$parties['A'], '15000.00'],
            [$parties['B'], '8000.00'],
            [$parties['C'], '12000.00'],
            [$parties['A'], '18000.00'],
        ];
        $loadIds = [];
        foreach ($loadsSpec as $i => [$party, $freight]) {
            $loadIds[] = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
                'sequence' => $i + 1,
                'party_id' => $party->id,
                'freight_basis' => 'fixed',
                'freight_amount' => $freight,
            ])->assertCreated()->json('data.load.id');
        }

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", ['odometer_start' => '1000.0'])->assertOk();

        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $freight = app(FreightReceivableService::class);
        $recv = [];
        foreach ($loadIds as $loadId) {
            $recv[] = $freight->recognizeLoad(TripLoad::query()->findOrFail($loadId), $ctx['owner']);
        }

        $this->assertSame('53000.00', Money::add(
            Money::toApiString($recv[0]->recognized_amount),
            Money::toApiString($recv[1]->recognized_amount),
            Money::toApiString($recv[2]->recognized_amount),
            Money::toApiString($recv[3]->recognized_amount),
        ));

        // Allocations: L1 10k, L2 8k, L3 0, L4 5k
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $parties['A']->id,
            'payment_account_id' => $cash->id,
            'receipt_date' => now()->toDateString(),
            'amount' => '10000.00',
            'allocations' => [['receivable_id' => $recv[0]->id, 'amount' => '10000.00']],
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $parties['B']->id,
            'payment_account_id' => $cash->id,
            'receipt_date' => now()->toDateString(),
            'amount' => '8000.00',
            'allocations' => [['receivable_id' => $recv[1]->id, 'amount' => '8000.00']],
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $parties['A']->id,
            'payment_account_id' => $cash->id,
            'receipt_date' => now()->toDateString(),
            'amount' => '5000.00',
            'allocations' => [['receivable_id' => $recv[3]->id, 'amount' => '5000.00']],
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $outA = app(PartyLedgerService::class)->outstanding($ctx['company']->id, $parties['A']->id);
        $outB = app(PartyLedgerService::class)->outstanding($ctx['company']->id, $parties['B']->id);
        $outC = app(PartyLedgerService::class)->outstanding($ctx['company']->id, $parties['C']->id);

        $this->assertSame('18000.00', $outA['total_outstanding']);
        $this->assertSame('0.00', $outB['total_outstanding']);
        $this->assertSame('12000.00', $outC['total_outstanding']);
        $this->assertSame('30000.00', Money::add($outA['total_outstanding'], $outB['total_outstanding'], $outC['total_outstanding']));

        // Parent trip freight must not also be recognized.
        $this->assertSame(4, Receivable::query()->where('company_id', $ctx['company']->id)->count());
    }

    public function test_case_b_pump_ledger_credit_cash_and_payment(): void
    {
        $ctx = $this->seedOperationalFleet('4BB');
        $cash = $this->createCashAccount($ctx);
        $date = now()->toDateString();

        $ctx['pump']->update([
            'opening_payable_balance' => '50000.00',
            'opening_balance_date' => $date,
        ]);

        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(MasterOpeningBalanceService::class)->postPump($ctx['pump']->fresh(), $ctx['owner']);

        $credit = DieselEntry::factory()->create([
            'company_id' => $ctx['company']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'amount' => '38700.00',
            'litres' => '430.000',
            'rate_per_litre' => '90.00',
            'payment_mode' => DieselPaymentMode::Credit,
            'verified_at' => now(),
            'filled_on' => $date,
        ]);
        $cashDiesel = DieselEntry::factory()->create([
            'company_id' => $ctx['company']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'amount' => '5000.00',
            'litres' => '55.556',
            'rate_per_litre' => '90.00',
            'payment_mode' => DieselPaymentMode::Cash,
            'verified_at' => now(),
            'filled_on' => $date,
        ]);

        $dieselSvc = app(DieselPayableService::class);
        $creditPayable = $dieselSvc->postDieselEntry($credit, $ctx['owner']);
        $dieselSvc->postDieselEntry($cashDiesel, $ctx['owner'], $cash->id);

        $openingPayable = Payable::query()
            ->where('source_type', 'pump_opening')
            ->where('fuel_pump_id', $ctx['pump']->id)
            ->firstOrFail();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/pump-payments', [
            'fuel_pump_id' => $ctx['pump']->id,
            'payment_account_id' => $cash->id,
            'payment_date' => $date,
            'amount' => '25000.00',
            'allocations' => [
                ['payable_id' => $openingPayable->id, 'amount' => '25000.00'],
            ],
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $ledger = app(PumpLedgerService::class)->statement($ctx['company']->id, $ctx['pump']->id);
        $this->assertSame('43700.00', $ledger['total_diesel_purchases']);
        $this->assertSame('63700.00', Money::toApiString($ledger['outstanding_payable']));

        $dieselExpense = $this->accountDebitBalance($ctx['company']->id, '5000');
        $this->assertSame('43700.00', $dieselExpense);

        // Payment must not increase diesel expense again / duplicate payable.
        $this->assertSame(1, Payable::query()->where('diesel_entry_id', $credit->id)->count());
        $this->assertTrue((bool) $creditPayable->fresh()->affects_payable);
    }

    public function test_case_c_partial_receipt_allocation(): void
    {
        $ctx = $this->seedOperationalFleet('4BC');
        $cash = $this->createCashAccount($ctx);
        $recv = $this->recognizeSingleLoad($ctx, '25000.00');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $ctx['party']->id,
            'payment_account_id' => $cash->id,
            'receipt_date' => now()->toDateString(),
            'amount' => '10000.00',
            'allocations' => [['receivable_id' => $recv->id, 'amount' => '10000.00']],
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $ctx['party']->id,
            'payment_account_id' => $cash->id,
            'receipt_date' => now()->toDateString(),
            'amount' => '5000.00',
            'allocations' => [['receivable_id' => $recv->id, 'amount' => '5000.00']],
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->assertSame('10000.00', Money::toApiString($recv->fresh()->outstanding_amount));
    }

    public function test_case_d_customer_advance_then_apply(): void
    {
        $ctx = $this->seedOperationalFleet('4BD');
        $cash = $this->createCashAccount($ctx);
        $date = now()->toDateString();

        $incomeBefore = $this->accountCreditBalance($ctx['company']->id, '4000');

        $receiptId = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $ctx['party']->id,
            'payment_account_id' => $cash->id,
            'receipt_date' => $date,
            'amount' => '10000.00',
            'receipt_kind' => 'advance',
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.party_receipt.id');

        $this->assertSame($incomeBefore, $this->accountCreditBalance($ctx['company']->id, '4000'));
        $this->assertSame('10000.00', $this->accountCreditBalance($ctx['company']->id, '2300'));
        $this->assertSame('10000.00', $this->accountDebitBalance($ctx['company']->id, '1000'));

        $recv = $this->recognizeSingleLoad($ctx, '10000.00');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/party-receipts/{$receiptId}/allocate", [
            'receivable_id' => $recv->id,
            'amount' => '10000.00',
            'client_uuid' => (string) Str::uuid(),
        ])->assertOk();

        $this->assertSame('0.00', Money::toApiString($recv->fresh()->outstanding_amount));
        $this->assertSame('0.00', $this->accountCreditBalance($ctx['company']->id, '2300'));
    }

    public function test_case_e_receipt_reversal_restores_outstanding(): void
    {
        $ctx = $this->seedOperationalFleet('4BE');
        $cash = $this->createCashAccount($ctx);
        $recv = $this->recognizeSingleLoad($ctx, '20000.00');

        $receiptId = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $ctx['party']->id,
            'payment_account_id' => $cash->id,
            'receipt_date' => now()->toDateString(),
            'amount' => '7500.00',
            'allocations' => [['receivable_id' => $recv->id, 'amount' => '7500.00']],
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.party_receipt.id');

        $this->assertSame('12500.00', Money::toApiString($recv->fresh()->outstanding_amount));

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/party-receipts/{$receiptId}/reverse", [
            'reason' => 'Posted to wrong party',
        ])->assertOk()
            ->assertJsonPath('data.party_receipt.status', DocumentStatus::Reversed->value);

        $this->assertSame('20000.00', Money::toApiString($recv->fresh()->outstanding_amount));

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/party-receipts/{$receiptId}/reverse", [
            'reason' => 'Again',
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'already_reversed');
    }

    public function test_case_f_missing_freight_and_auto_recognition_blocked(): void
    {
        $ctx = $this->seedOperationalFleet('4BF');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '0.00',
        ])->assertCreated()->json('data.trip.id');

        TripLoad::query()->where('trip_id', $tripId)->delete();

        $loadId = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'sequence' => 1,
            'party_id' => $ctx['party']->id,
            'freight_basis' => 'fixed',
            // Omit freight_amount → freight_amount_is_set=false
        ])->assertCreated()->json('data.load.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", ['odometer_start' => '1000.0'])->assertOk();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trip-loads/{$loadId}/attempt-automatic-recognition")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'freight_recognition_policy_blocked');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trip-loads/{$loadId}/recognize")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'missing_freight_no_receivable');

        $this->assertSame(0, Receivable::query()->where('trip_load_id', $loadId)->count());
    }

    public function test_case_g_cash_transfer_no_income_expense(): void
    {
        $ctx = $this->seedOperationalFleet('4BG');
        $cash = $this->createCashAccount($ctx, 'Till Cash', 'cash');
        $bankGl = Account::query()->where('company_id', $ctx['company']->id)->where('code', '1010')->firstOrFail();
        $bank = PaymentAccount::query()->create([
            'company_id' => $ctx['company']->id,
            'name' => 'Operating Bank',
            'account_type' => 'bank',
            'gl_account_id' => $bankGl->id,
            'currency' => 'INR',
            'status' => 'active',
            'created_by' => $ctx['owner']->id,
        ]);

        // Seed cash with a receipt so transfer has funds conceptually (journals only).
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $ctx['party']->id,
            'payment_account_id' => $cash->id,
            'receipt_date' => now()->toDateString(),
            'amount' => '20000.00',
            'receipt_kind' => 'advance',
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $incomeBefore = $this->accountCreditBalance($ctx['company']->id, '4000');
        $expenseBefore = $this->accountDebitBalance($ctx['company']->id, '5000');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/payment-account-transfers', [
            'client_uuid' => (string) Str::uuid(),
            'from_payment_account_id' => $cash->id,
            'to_payment_account_id' => $bank->id,
            'transfer_date' => now()->toDateString(),
            'amount' => '20000.00',
        ])->assertCreated();

        $cashStmt = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/payment-accounts/{$cash->id}/statement")
            ->assertOk()
            ->json('data.statement');
        $bankStmt = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/payment-accounts/{$bank->id}/statement")
            ->assertOk()
            ->json('data.statement');

        // Cash: +20k receipt then -20k transfer => 0; Bank: +20k
        $this->assertSame('0.00', $cashStmt['closing_balance']);
        $this->assertSame('20000.00', $bankStmt['closing_balance']);
        $this->assertSame($incomeBefore, $this->accountCreditBalance($ctx['company']->id, '4000'));
        $this->assertSame($expenseBefore, $this->accountDebitBalance($ctx['company']->id, '5000'));
    }

    public function test_driver_denied_party_and_pump_ledgers(): void
    {
        $ctx = $this->seedOperationalFleet('4BDV');

        $this->asDriverJson($ctx, 'GET', "/api/v1/accounting/parties/{$ctx['party']->id}/ledger")
            ->assertForbidden();
        $this->asDriverJson($ctx, 'GET', "/api/v1/accounting/fuel-pumps/{$ctx['pump']->id}/ledger")
            ->assertForbidden();
        $this->asDriverJson($ctx, 'GET', '/api/v1/accounting/reports/receivables')
            ->assertForbidden();
    }

    public function test_cross_company_party_receipt_rejected(): void
    {
        $a = $this->seedOperationalFleet('4BXA');
        $b = $this->seedOperationalFleet('4BXB');
        $cashA = $this->createCashAccount($a);

        $this->asOwnerJson($a, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $b['party']->id,
            'payment_account_id' => $cashA->id,
            'receipt_date' => now()->toDateString(),
            'amount' => '100.00',
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(404);
    }

    public function test_cash_diesel_requires_explicit_payment_account(): void
    {
        $ctx = $this->seedOperationalFleet('4BCD');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);

        $entry = DieselEntry::factory()->create([
            'company_id' => $ctx['company']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'amount' => '1000.00',
            'payment_mode' => DieselPaymentMode::Cash,
            'verified_at' => now(),
            'filled_on' => now()->toDateString(),
        ]);

        try {
            app(DieselPayableService::class)->postDieselEntry($entry, $ctx['owner']);
            $this->fail('Expected payment_account_required');
        } catch (AccountingException $e) {
            $this->assertSame('payment_account_required', $e->errorCode);
        }
    }

    public function test_allocation_cannot_exceed_outstanding(): void
    {
        $ctx = $this->seedOperationalFleet('4BOV');
        $cash = $this->createCashAccount($ctx);
        $recv = $this->recognizeSingleLoad($ctx, '5000.00');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $ctx['party']->id,
            'payment_account_id' => $cash->id,
            'receipt_date' => now()->toDateString(),
            'amount' => '6000.00',
            'allocations' => [['receivable_id' => $recv->id, 'amount' => '6000.00']],
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'allocation_exceeds_outstanding');
    }

    public function test_settlement_source_keys_and_failed_allocations(): void
    {
        $ctx = $this->seedOperationalFleet('A23');
        $cash = $this->createCashAccount($ctx);
        $foreign = $this->seedOperationalFleet('A23X');
        $otherCash = $this->createCashAccount($foreign);

        foreach (['party-receipts', 'pump-payments'] as $endpoint) {
            $receipt = $endpoint === 'party-receipts';
            $table = $receipt ? 'party_receipts' : 'pump_payments';
            $key = (string) Str::uuid();
            $post = fn (array $body) => $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/'.$endpoint, $body, ['Idempotency-Key' => $key]);
            $body = [
                ($receipt ? 'party_id' : 'fuel_pump_id') => $ctx[$receipt ? 'party' : 'pump']->id,
                ($receipt ? 'receipt_date' : 'payment_date') => now()->toDateString(),
                'amount' => '12.00', 'client_uuid' => $key, 'payment_account_id' => $cash->id,
            ];
            $journals = DB::table('journal_entries')->count();
            $post(array_replace($body, ['payment_account_id' => $otherCash->id]))->assertNotFound();
            $post($body + ['allocations' => [[($receipt ? 'receivable_id' : 'payable_id') => 999999, 'amount' => '2.00']]])->assertNotFound();
            $this->assertDatabaseCount($table, 0);
            $this->assertDatabaseCount('payment_allocations', 0);
            $this->assertDatabaseCount('journal_entries', $journals);

            $post($body)->assertCreated();
            $post($body)->assertCreated();
            $post(array_replace($body, ['amount' => '13.00']))->assertConflict()->assertJsonPath('error.code', 'idempotency_conflict');
            $this->assertDatabaseCount($table, 1);
            $this->assertDatabaseCount('journal_entries', $journals + 1);
            $post(array_replace($body, ['client_uuid' => (string) Str::uuid()]))->assertCreated();
            $this->assertDatabaseCount($table, 2);
            $this->assertDatabaseCount('journal_entries', $journals + 2);
        }
    }

    public function test_rb1_repeating_a_settlement_returns_the_original_and_cancel_closes_the_key(): void
    {
        $ctx = $this->seedOperationalFleet('RB1');
        $cash = $this->createCashAccount($ctx);

        foreach (['party-receipts' => 'party_receipt', 'pump-payments' => 'pump_payment'] as $endpoint => $name) {
            $receipt = $name === 'party_receipt';
            $uri = '/api/v1/accounting/'.$endpoint;
            $body = [
                ($receipt ? 'party_id' : 'fuel_pump_id') => $ctx[$receipt ? 'party' : 'pump']->id,
                ($receipt ? 'receipt_date' : 'payment_date') => now()->toDateString(),
                'amount' => '12.00', 'client_uuid' => (string) Str::uuid(), 'payment_account_id' => $cash->id,
            ];
            $journals = DB::table('journal_entries')->count();
            $send = fn (array $payload) => $this->asOwnerJson($ctx, 'POST', $uri, $payload);

            // Without a key every retry would post again, so the key is required.
            $send(array_diff_key($body, ['client_uuid' => 1]))->assertUnprocessable();

            $first = $send($body)->assertCreated();
            $repeat = $send($body)->assertCreated();
            $this->assertSame($first->json("data.$name.id"), $repeat->json("data.$name.id"));
            $send(array_replace($body, ['amount' => '13.00']))->assertConflict()->assertJsonPath('error.code', 'idempotency_conflict');
            $this->assertDatabaseCount($receipt ? 'party_receipts' : 'pump_payments', 1);
            $this->assertDatabaseCount('journal_entries', $journals + 1);

            $this->asOwnerJson($ctx, 'GET', "$uri/{$body['client_uuid']}")->assertOk()->assertJsonPath("data.$name.id", $first->json("data.$name.id"));
            $this->asOwnerJson($ctx, 'POST', "$uri/{$body['client_uuid']}/cancel")->assertOk()->assertJsonPath('data.state', 'posted');

            $late = array_replace($body, ['client_uuid' => (string) Str::uuid()]);
            $this->asOwnerJson($ctx, 'GET', "$uri/{$late['client_uuid']}")->assertNotFound()->assertJsonPath('error.code', 'posting_not_found');
            $this->asOwnerJson($ctx, 'POST', "$uri/{$late['client_uuid']}/cancel")->assertOk()->assertJsonPath('data.state', 'cancelled');
            $this->asOwnerJson($ctx, 'GET', "$uri/{$late['client_uuid']}")->assertConflict()->assertJsonPath('error.code', 'posting_cancelled');
            $send($late)->assertConflict()->assertJsonPath('error.code', 'posting_cancelled');
            $this->assertDatabaseCount('journal_entries', $journals + 1);

            $this->asDriverJson($ctx, 'POST', "$uri/{$late['client_uuid']}/cancel")->assertForbidden();
        }
    }

    public function test_rb2_equal_allocations_each_journal_replay_once_and_reverse_completely(): void
    {
        $ctx = $this->seedOperationalFleet('RB2');
        $cash = $this->createCashAccount($ctx);
        $receiptId = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $ctx['party']->id, 'payment_account_id' => $cash->id,
            'receipt_date' => now()->toDateString(), 'amount' => '1000.00', 'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.party_receipt.id');
        $recv = $this->recognizeSingleLoad($ctx, '1000.00');
        $company = $ctx['company']->id;
        $receivableLedger = $this->accountDebitBalance($company, '1100');
        $uri = "/api/v1/accounting/party-receipts/{$receiptId}/allocate";
        $body = ['receivable_id' => $recv->id, 'amount' => '400.00', 'client_uuid' => (string) Str::uuid()];

        $this->asOwnerJson($ctx, 'POST', $uri, $body)->assertOk();
        $this->asOwnerJson($ctx, 'POST', $uri, $body)->assertOk()->assertJsonPath('data.party_receipt.allocated_amount', '400.00');
        $this->asOwnerJson($ctx, 'POST', $uri, array_replace($body, ['amount' => '100.00']))->assertConflict();
        $this->asOwnerJson($ctx, 'POST', $uri, array_replace($body, ['client_uuid' => (string) Str::uuid()]))
            ->assertOk()->assertJsonPath('data.party_receipt.allocated_amount', '800.00');

        $this->assertSame('200.00', Money::toApiString($recv->fresh()->outstanding_amount));
        $this->assertSame(Money::subtract($receivableLedger, '800.00'), $this->accountDebitBalance($company, '1100'));
        $this->assertSame('200.00', $this->accountCreditBalance($company, '2300'));

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/party-receipts/{$receiptId}/reverse", ['reason' => 'Wrong'])->assertOk();
        $this->assertSame('1000.00', Money::toApiString($recv->fresh()->outstanding_amount));
        $this->assertSame($receivableLedger, $this->accountDebitBalance($company, '1100'));
        $this->assertSame('0.00', $this->accountCreditBalance($company, '2300'));
    }

    public function test_rb2_pump_allocation_replays_once_and_invalid_amounts_are_refused(): void
    {
        $ctx = $this->seedOperationalFleet('RB3');
        $cash = $this->createCashAccount($ctx);
        $payable = Payable::query()->create([
            'company_id' => $ctx['company']->id, 'fuel_pump_id' => $ctx['pump']->id, 'payable_type' => 'diesel',
            'affects_payable' => true, 'amount' => '500.00', 'outstanding_amount' => '500.00',
            'accounting_date' => now()->toDateString(), 'source_type' => 'test', 'source_id' => 'rb3',
        ]);
        $base = ['payment_account_id' => $cash->id, 'amount' => '300.00'];
        $pay = $base + ['fuel_pump_id' => $ctx['pump']->id, 'payment_date' => now()->toDateString()];
        $receive = $base + ['party_id' => $ctx['party']->id, 'receipt_date' => now()->toDateString()];

        foreach (['pump-payments' => [$pay, 'payable_id'], 'party-receipts' => [$receive, 'receivable_id']] as $endpoint => [$body, $target]) {
            $send = fn (array $extra) => $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/'.$endpoint, array_replace($body, ['client_uuid' => (string) Str::uuid()], $extra));
            foreach (['-1.00', '0', 'abc', '1.234'] as $bad) {
                $send(['amount' => $bad])->assertUnprocessable();
                $send(['allocations' => [[$target => $payable->id, 'amount' => $bad]]])->assertUnprocessable();
            }
            // Mixed signs must not net out to a valid total.
            $send(['allocations' => [[$target => $payable->id, 'amount' => '400.00'], [$target => $payable->id, 'amount' => '-200.00']]])->assertUnprocessable();
        }
        $this->assertDatabaseCount('pump_payments', 0);
        $this->assertDatabaseCount('party_receipts', 0);
        $this->assertDatabaseCount('payment_allocations', 0);

        $paymentId = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/pump-payments', $pay + ['client_uuid' => (string) Str::uuid()])
            ->assertCreated()->json('data.pump_payment.id');
        $uri = "/api/v1/accounting/pump-payments/{$paymentId}/allocate";
        $body = ['payable_id' => $payable->id, 'amount' => '100.00', 'client_uuid' => (string) Str::uuid()];
        foreach (['-100.00', '0.00', 'abc'] as $bad) {
            $this->asOwnerJson($ctx, 'POST', $uri, array_replace($body, ['amount' => $bad]))->assertUnprocessable();
        }
        $journals = DB::table('journal_entries')->count();
        $this->asOwnerJson($ctx, 'POST', $uri, $body)->assertOk();
        $this->asOwnerJson($ctx, 'POST', $uri, $body)->assertOk()->assertJsonPath('data.pump_payment.allocated_amount', '100.00');
        $this->asOwnerJson($ctx, 'POST', $uri, array_replace($body, ['amount' => '50.00']))->assertConflict();
        $this->assertSame('400.00', Money::toApiString($payable->fresh()->outstanding_amount));
        $this->assertDatabaseCount('payment_allocations', 1);
        $this->assertDatabaseCount('journal_entries', $journals);
    }

    private function createCashAccount(array $ctx, string $name = 'Main Cash', string $type = 'cash'): PaymentAccount
    {
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $cashGl = Account::query()->where('company_id', $ctx['company']->id)->where('code', '1000')->firstOrFail();

        return PaymentAccount::query()->create([
            'company_id' => $ctx['company']->id,
            'name' => $name,
            'account_type' => $type,
            'gl_account_id' => $cashGl->id,
            'currency' => 'INR',
            'status' => 'active',
            'is_default' => true,
            'created_by' => $ctx['owner']->id,
        ]);
    }

    private function recognizeSingleLoad(array $ctx, string $freight): Receivable
    {
        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'party_id' => $ctx['party']->id,
            'freight_amount' => $freight,
            'planned_start_date' => now()->toDateString(),
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", ['odometer_start' => '1000.0'])->assertOk();

        $load = TripLoad::query()->where('trip_id', $tripId)->orderBy('id')->firstOrFail();
        if (! $load->freight_amount_is_set || Money::compare(Money::toApiString($load->freight_amount ?? '0'), $freight) !== 0) {
            $load->update([
                'party_id' => $ctx['party']->id,
                'freight_amount' => $freight,
                'freight_amount_is_set' => true,
            ]);
        }

        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);

        return app(FreightReceivableService::class)->recognizeLoad($load->fresh(), $ctx['owner']);
    }

    private function accountDebitBalance(int $companyId, string $code): string
    {
        [$debit, $credit] = $this->accountSums($companyId, $code);

        return Money::subtract($debit, $credit);
    }

    private function accountCreditBalance(int $companyId, string $code): string
    {
        [$debit, $credit] = $this->accountSums($companyId, $code);

        return Money::subtract($credit, $debit);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function accountSums(int $companyId, string $code): array
    {
        $accountId = Account::query()->where('company_id', $companyId)->where('code', $code)->value('id');
        $row = JournalEntryLine::query()
            ->where('company_id', $companyId)
            ->where('account_id', $accountId)
            ->selectRaw('COALESCE(SUM(debit),0) as d, COALESCE(SUM(credit),0) as c')
            ->first();

        return [
            Money::toApiString($row->d ?? '0'),
            Money::toApiString($row->c ?? '0'),
        ];
    }
}
