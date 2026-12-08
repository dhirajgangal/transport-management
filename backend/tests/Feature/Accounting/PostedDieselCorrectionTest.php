<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Enums\AccountingPeriodStatus;
use App\Domain\Accounting\Enums\JournalEntryStatus;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\AccountingPeriod;
use App\Domain\Accounting\Models\DieselEntryCorrection;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Models\Payable;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Services\AccountingPeriodService;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** Client UAT-001: a posted credit purchase of 94 L at Rs 94 corrected to 111 L, by reversal and new posting. */
class PostedDieselCorrectionTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    /** @return array{0: array<string, mixed>, 1: int, 2: int} context, trip id, diesel entry id */
    private function postedCredit(string $prefix, string $mode = 'credit', ?int $cashAccount = null): array
    {
        $ctx = $this->seedOperationalFleet($prefix);
        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id);
        $trip = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id, 'party_id' => $ctx['party']->id,
            'freight_amount' => '50000.00',
        ])->assertCreated()->json('data.trip.id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/start", ['odometer_start' => '1000.0'])->assertOk();
        $id = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', $this->body($ctx, $trip, ['payment_mode' => $mode]))
            ->assertCreated()->assertJsonPath('data.diesel_entry.amount', '8836.00')->json('data.diesel_entry.id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/complete", ['odometer_end' => '1400.0'])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/diesel-entries/{$id}/verify")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/diesel-entries/{$id}/post", array_filter(['payment_account_id' => $cashAccount]))->assertSuccessful();

        return [$ctx, $trip, $id];
    }

    /** @param  array<string, mixed>  $ctx */
    private function body(array $ctx, int $trip, array $extra = []): array
    {
        return array_merge([
            'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id, 'fuel_pump_id' => $ctx['pump']->id,
            'trip_id' => $trip, 'litres' => '94.000', 'rate_per_litre' => '94.00', 'rate_override_reason' => 'Bill rate',
            'odometer_reading' => '1100.0', 'payment_mode' => 'credit',
        ], $extra);
    }

    private function balance(int $companyId, string $code): string
    {
        $account = Account::query()->where('company_id', $companyId)->where('code', $code)->value('id');
        $row = JournalEntryLine::query()->where('company_id', $companyId)->where('account_id', $account)
            ->selectRaw('COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c')->first();

        return Money::subtract(Money::toApiString($row->d ?? '0'), Money::toApiString($row->c ?? '0'));
    }

    public function test_posted_credit_purchase_is_corrected_from_94_to_111_litres_everywhere_once(): void
    {
        [$ctx, $trip, $id] = $this->postedCredit('PDC');
        $company = $ctx['company']->id;
        $original = Payable::query()->where('diesel_entry_id', $id)->firstOrFail()->journal_entry_id;

        $fix = $this->body($ctx, $trip, ['litres' => '111.000', 'correction_reason' => 'Bill says 111 litres']);
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$id}", $fix)->assertOk()
            ->assertJsonPath('data.diesel_entry.amount', '10434.00')
            ->assertJsonPath('data.diesel_entry.posted', true);
        // Sent again (a retry or a second tap): nothing more is posted.
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$id}", $fix)->assertOk();

        $this->assertSame(1, DieselEntryCorrection::query()->where('diesel_entry_id', $id)->count());
        $this->assertSame(JournalEntryStatus::Reversed, JournalEntry::query()->findOrFail($original)->status);
        $this->assertSame('10434.00', $this->balance($company, '5000'));
        $this->assertSame('-10434.00', $this->balance($company, '2000'));

        $payable = Payable::query()->where('diesel_entry_id', $id)->sole();
        $this->assertSame('10434.00', Money::toApiString($payable->amount));
        $this->assertSame('10434.00', Money::toApiString($payable->outstanding_amount));
        $this->assertNotSame($original, $payable->journal_entry_id);

        $ledger = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/fuel-pumps/{$ctx['pump']->id}/ledger")->assertOk()->json('data');
        $this->assertStringContainsString('10434.00', json_encode($ledger));
        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$trip}/contribution-preview")
            ->assertOk()->assertJsonPath('data.contribution_preview.diesel_amount', '10434.00');
        $this->asOwnerJson($ctx, 'GET', "/api/v1/diesel-entries?trip_id={$trip}")->assertOk()->assertJsonCount(1, 'data.diesel_entries');

        // The original figures stay in the correction history.
        $correction = DieselEntryCorrection::query()->where('diesel_entry_id', $id)->sole();
        $this->assertSame('8836.00', $correction->before['amount']);
        $this->assertSame('10434.00', $correction->after['amount']);
        $this->assertSame(1, JournalEntry::query()->where('reverses_journal_entry_id', $original)->count());

        // Reversing the diesel journal alone would leave the pump bill behind.
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/journal-entries/{$payable->journal_entry_id}/reverse", ['reason' => 'x'])
            ->assertStatus(422)->assertJsonPath('error.code', 'use_diesel_correction');
    }

    public function test_staff_cannot_correct_and_a_reason_is_needed(): void
    {
        [$ctx, $trip, $id] = $this->postedCredit('PDS');
        $this->asStaffJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$id}", $this->body($ctx, $trip, ['litres' => '111.000', 'correction_reason' => 'x']))
            ->assertStatus(422)->assertJsonPath('error.code', 'diesel_posted');
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$id}", $this->body($ctx, $trip, ['litres' => '111.000']))
            ->assertStatus(422);
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$id}", $this->body($ctx, $trip, ['litres' => '111.000', 'payment_mode' => 'cash', 'correction_reason' => 'x']))
            ->assertStatus(422)->assertJsonPath('error.code', 'diesel_posted_mode');
        $this->assertSame('8836.00', $this->balance($ctx['company']->id, '5000'));
        $this->assertSame(0, DieselEntryCorrection::query()->count());
    }

    public function test_paid_bill_keeps_what_was_paid_and_cannot_go_below_it(): void
    {
        [$ctx, $trip, $id] = $this->postedCredit('PDP');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $cash = PaymentAccount::query()->create([
            'company_id' => $ctx['company']->id, 'name' => 'Cash', 'account_type' => 'cash', 'currency' => 'INR', 'status' => 'active',
            'gl_account_id' => Account::query()->where('company_id', $ctx['company']->id)->where('code', '1000')->value('id'),
            'is_default' => true, 'created_by' => $ctx['owner']->id,
        ]);
        $payable = Payable::query()->where('diesel_entry_id', $id)->sole();
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/pump-payments', [
            'fuel_pump_id' => $ctx['pump']->id, 'payment_account_id' => $cash->id, 'payment_date' => now()->toDateString(),
            'amount' => '5000.00', 'allocations' => [['payable_id' => $payable->id, 'amount' => '5000.00']],
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$id}", $this->body($ctx, $trip, ['litres' => '50.000', 'correction_reason' => 'x']))
            ->assertStatus(422)->assertJsonPath('error.code', 'diesel_correction_paid');
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$id}", $this->body($ctx, $trip, ['litres' => '111.000', 'correction_reason' => 'Bill']))
            ->assertOk()->assertJsonPath('data.diesel_entry.amount', '10434.00');

        $payable->refresh();
        $this->assertSame('5000.00', Money::toApiString($payable->allocated_amount));
        $this->assertSame('5434.00', Money::toApiString($payable->outstanding_amount));
        $this->assertSame('partial', $payable->status);
    }

    public function test_closed_month_refuses_the_correction_and_changes_nothing(): void
    {
        [$ctx, $trip, $id] = $this->postedCredit('PDL');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $period = app(AccountingPeriodService::class)->ensureMonthlyPeriod($ctx['company']->id, now()->toDateString());
        AccountingPeriod::query()->whereKey($period->id)->update(['status' => AccountingPeriodStatus::Locked->value]);

        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$id}", $this->body($ctx, $trip, ['litres' => '111.000', 'correction_reason' => 'x']))
            ->assertStatus(422)->assertJsonPath('error.code', 'period_locked');
        $this->asOwnerJson($ctx, 'GET', "/api/v1/diesel-entries/{$id}")->assertJsonPath('data.diesel_entry.amount', '8836.00');
        $this->assertSame(0, DieselEntryCorrection::query()->count());
        $this->assertSame('8836.00', Money::toApiString(Payable::query()->where('diesel_entry_id', $id)->sole()->amount));
    }

    public function test_cash_purchase_is_reposted_against_the_same_account(): void
    {
        $ctx0 = null;
        [$ctx, $trip, $id] = (function () use (&$ctx0): array {
            $ctx = $this->seedOperationalFleet('PDK');
            app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id);
            app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
            $cash = PaymentAccount::query()->create([
                'company_id' => $ctx['company']->id, 'name' => 'Cash', 'account_type' => 'cash', 'currency' => 'INR', 'status' => 'active',
                'gl_account_id' => Account::query()->where('company_id', $ctx['company']->id)->where('code', '1000')->value('id'),
                'is_default' => true, 'created_by' => $ctx['owner']->id,
            ]);
            $ctx0 = $cash;
            $trip = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
                'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id, 'party_id' => $ctx['party']->id,
            ])->assertCreated()->json('data.trip.id');
            $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/start", ['odometer_start' => '1000.0'])->assertOk();
            $id = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', $this->body($ctx, $trip, ['payment_mode' => 'cash']))
                ->assertCreated()->json('data.diesel_entry.id');
            $this->asOwnerJson($ctx, 'POST', "/api/v1/diesel-entries/{$id}/verify")->assertOk();
            $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/diesel-entries/{$id}/post", ['payment_account_id' => $cash->id])->assertSuccessful();

            return [$ctx, $trip, $id];
        })();

        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$id}", $this->body($ctx, $trip, ['litres' => '111.000', 'payment_mode' => 'cash', 'correction_reason' => 'Bill']))
            ->assertOk();
        $this->assertSame('10434.00', $this->balance($ctx['company']->id, '5000'));
        $this->assertSame('-10434.00', $this->balance($ctx['company']->id, '1000'));
        $payable = Payable::query()->where('diesel_entry_id', $id)->sole();
        $this->assertSame('0.00', Money::toApiString($payable->outstanding_amount));
        $this->assertSame($ctx0->id, JournalEntryLine::query()->where('journal_entry_id', $payable->journal_entry_id)->whereNotNull('payment_account_id')->value('payment_account_id'));
    }
}
