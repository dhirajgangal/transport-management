<?php

namespace Tests\Feature\Accounting;

use App\Domain\Trips\Models\TripAdvance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\Support\TransferTestHelpers;
use Tests\TestCase;

class SettlementReversalAndLoanReplayTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;
    use TransferTestHelpers;

    public function test_partial_returns_journal_once_each_and_reversal_allows_a_clean_repost(): void
    {
        $ctx = $this->seedTransferFleet('SRL');
        $today = now()->toDateString();
        $cash = $ctx['cash']->id;
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id, 'planned_start_date' => $today,
        ])->assertCreated()->json('data.trip.id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/start", ['odometer_start' => '1000.0'])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/advances", ['amount' => '1000.00', 'advance_date' => $today, 'advance_kind' => 'initial', 'payment_mode' => 'cash'])->assertCreated();
        $advance = (int) TripAdvance::query()->where('trip_id', $trip)->value('id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trip-advances/{$advance}/post", ['payment_account_id' => $cash])->assertOk();
        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', ['trip_id' => $trip, 'expense_category_id' => $ctx['category']->id, 'amount' => '400.00', 'expense_date' => $today])->assertCreated();

        $return = fn (string $amount) => $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/advance-returns", ['amount' => $amount, 'event_date' => $today, 'payment_account_id' => $cash]);
        $post = fn () => $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trips/{$trip}/advance-settlements/post", ['settlement_date' => $today, 'payment_account_id' => $cash])->assertOk();
        $summary = fn () => $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$trip}/advance-settlement")->assertOk();
        $journals = fn (): int => DB::table('journal_entries')->count();

        $return('100.00')->assertOk();
        $return('100.00')->assertOk();
        $settlement = $post()->json('data.driver_advance_settlement.id');
        $this->assertSame(4, $journals()); // issue, utilization, two returns
        $post();
        $this->assertSame(4, $journals());

        $return('150.00')->assertOk();
        $this->assertSame(5, $journals());
        $return('300.00')->assertStatus(422);
        $summary()->assertJsonPath('data.advance_settlement.unused_advance_amount', '250.00');

        $reverse = "/api/v1/accounting/driver-advance-settlements/{$settlement}/reverse";
        $this->asDriverJson($ctx, 'POST', $reverse, ['reason' => 'x'])->assertForbidden();
        $this->asStaffJson($ctx, 'POST', $reverse, ['reason' => 'x'])->assertForbidden();
        $this->asOwnerJson($ctx, 'POST', $reverse, ['reason' => 'Wrong amount'])->assertOk();
        $this->assertSame(9, $journals()); // four reversals
        $this->asOwnerJson($ctx, 'POST', $reverse, ['reason' => 'again'])->assertStatus(422);

        $post();
        $this->assertSame(13, $journals());
        $summary()->assertJsonPath('data.advance_settlement.posting_status', 'posted')
            ->assertJsonPath('data.advance_settlement.returned_amount', '350.00');
        // Net effect on the advance asset: 1000 issued, 400 used, 350 returned.
        $net = DB::table('journal_entry_lines')->join('accounts', 'accounts.id', '=', 'journal_entry_lines.account_id')
            ->where('accounts.code', '1200')->selectRaw('SUM(COALESCE(debit,0)) - SUM(COALESCE(credit,0)) as net')->value('net');
        $this->assertSame('250.00', number_format((float) $net, 2, '.', ''));
    }

    public function test_loan_and_cash_credit_money_posts_once_and_pending_emi_is_classified(): void
    {
        $ctx = $this->seedTransferFleet('LCC');
        $today = now()->toDateString();
        $cash = $ctx['cash']->id;
        $loan = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/vehicle-loans', [
            'vehicle_id' => $ctx['vehicle']->id, 'lender_name' => 'QA Lender', 'start_date' => $today, 'original_principal' => '10000.00',
        ])->assertCreated()->json('data.vehicle_loan.id');
        $facility = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/cash-credit-facilities', ['name' => 'QA CC', 'lender_name' => 'QA', 'credit_limit' => '5000.00'])
            ->assertCreated()->json('data.cash_credit_facility.id');

        $twice = function (string $path, array $body) use ($ctx) {
            $key = (string) Str::uuid();
            $this->withHeader('Idempotency-Key', $key);
            $first = $this->asOwnerJson($ctx, 'POST', $path, $body + ['client_uuid' => $key]);
            $second = $this->asOwnerJson($ctx, 'POST', $path, $body + ['client_uuid' => $key]);
            $this->assertSame($first->status(), $second->status());
            $this->withoutHeader('Idempotency-Key');

            return $first;
        };

        $emi = ['amount' => '1100.00', 'payment_date' => $today, 'payment_account_id' => $cash];
        $twice("/api/v1/accounting/vehicle-loans/{$loan}/payments", $emi + ['principal_amount' => '1000.00', 'interest_amount' => '100.00'])->assertCreated();
        $twice("/api/v1/accounting/vehicle-loans/{$loan}/payments", $emi)->assertStatus(422)->assertJsonPath('error.code', 'loan_breakdown_pending');
        $this->assertDatabaseCount('loan_payments', 2);
        $pending = DB::table('loan_payments')->where('breakdown_status', 'pending')->value('id');
        $classify = "/api/v1/accounting/loan-payments/{$pending}/classify";
        $this->asOwnerJson($ctx, 'POST', $classify, ['principal_amount' => '900.00', 'interest_amount' => '100.00'])->assertStatus(422);
        $twice($classify, ['principal_amount' => '900.00', 'interest_amount' => '200.00'])->assertOk();
        $this->asOwnerJson($ctx, 'POST', $classify, ['principal_amount' => '900.00', 'interest_amount' => '200.00'])->assertStatus(422);
        $this->assertDatabaseCount('loan_payments', 2);
        $this->assertDatabaseHas('vehicle_loans', ['id' => $loan, 'outstanding_principal' => '8100.00']);

        $base = "/api/v1/accounting/cash-credit-facilities/{$facility}";
        $twice("$base/drawdowns", ['amount' => '2000.00', 'transaction_date' => $today, 'payment_account_id' => $cash])->assertSuccessful();
        $twice("$base/principal-repayments", ['amount' => '500.00', 'transaction_date' => $today, 'payment_account_id' => $cash])->assertSuccessful();
        $twice("$base/interest-charges", ['amount' => '75.00', 'transaction_date' => $today, 'settlement_mode' => 'pay_cash', 'payment_account_id' => $cash])->assertSuccessful();
        $this->assertDatabaseCount('cash_credit_transactions', 3);
        $this->assertDatabaseHas('cash_credit_facilities', ['id' => $facility, 'outstanding_utilized' => '1500.00']);

        // Only interest is an expense; principal moves between liability and bank.
        $expense = DB::table('journal_entry_lines')->join('accounts', 'accounts.id', '=', 'journal_entry_lines.account_id')
            ->where('accounts.code', 'like', '5%')->selectRaw('accounts.code, SUM(COALESCE(debit,0)) as total')->groupBy('accounts.code')->pluck('total', 'code');
        $this->assertEqualsCanonicalizing(['5300', '5310'], array_map('strval', $expense->keys()->all()));
        $this->assertSame('75.00', number_format((float) $expense['5310'], 2, '.', ''));
    }

    public function test_a_discarded_key_can_never_post_and_a_used_key_reports_it(): void
    {
        $ctx = $this->seedTransferFleet('SRC');
        $facility = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/cash-credit-facilities', ['name' => 'CC', 'lender_name' => 'Bank', 'credit_limit' => '1000.00'])->assertCreated()->json('data.cash_credit_facility.id');
        $path = "/api/v1/accounting/cash-credit-facilities/{$facility}/drawdowns";
        $body = ['amount' => '100.00', 'transaction_date' => now()->toDateString(), 'payment_account_id' => $ctx['cash']->id];
        $send = fn (string $key) => $this->withHeaders(['Idempotency-Key' => $key])->asOwnerJson($ctx, 'POST', $path, $body);
        $cancel = fn (string $key) => $this->asOwnerJson($ctx, 'POST', "/api/v1/submissions/{$key}/cancel")->assertOk();
        $count = fn (): int => DB::table('journal_entries')->count();
        $before = $count();

        $late = (string) Str::uuid();
        $cancel($late)->assertJsonPath('data.state', 'cancelled');
        $send($late)->assertStatus(409);
        $this->assertSame($before, $count());

        $used = (string) Str::uuid();
        $send($used)->assertSuccessful();
        $cancel($used)->assertJsonPath('data.state', 'posted');
        $this->assertSame($before + 1, $count());
    }

    public function test_a_driver_cannot_record_pay_or_read_another_vehicle(): void
    {
        $ctx = $this->seedTransferFleet('DAC');
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id, 'planned_start_date' => now()->toDateString(),
        ])->assertCreated()->json('data.trip.id');
        $this->asDriverJson($ctx, 'POST', "/api/v1/trips/{$trip}/compensation-entries", ['days' => 2])->assertForbidden();
        $other = $this->asOwnerJson($ctx, 'POST', '/api/v1/vehicles', ['registration_number' => 'GJ01DAC9999', 'ownership_type' => 'owned'])
            ->assertCreated()->json('data.vehicle.id');
        $this->asDriverJson($ctx, 'GET', "/api/v1/vehicles/{$other}/odometer-logs")->assertForbidden();
        $this->asDriverJson($ctx, 'GET', "/api/v1/vehicles/{$other}/fuel-mileage")->assertForbidden();
    }
}
