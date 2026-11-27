<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Enums\AcquisitionCapitalizationStatus;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\VehicleAcquisition;
use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Models\DriverCompensationEntry;
use App\Domain\Fleet\Models\DriverCompensationRate;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Fleet\Services\DriverCompensationService;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Phase 4C — capital, partner current, vehicle acquisition (synthetic fixtures).
 */
class CapitalAcquisitionTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_capital_contribution_and_withdrawal_journals(): void
    {
        $ctx = $this->seedOperationalFleet('4CC');
        $cash = $this->createCashAccount($ctx);
        $partner = Partner::factory()->create(['company_id' => $ctx['company']->id, 'name' => 'Capital Partner']);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/partner-capital-accounts/ensure', [
            'partner_id' => $partner->id,
        ])->assertCreated();

        $contrib = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/capital-transactions', [
            'partner_id' => $partner->id,
            'transaction_type' => 'contribution',
            'transaction_date' => now()->toDateString(),
            'amount' => '500000.00',
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.capital_transaction');

        $this->assertSame('500000.00', $contrib['amount']);
        $this->assertNotNull($contrib['journal_entry_id']);
        $this->assertSame('500000.00', $this->accountCreditBalance($ctx['company']->id, '3100'));

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/capital-transactions', [
            'partner_id' => $partner->id,
            'transaction_type' => 'withdrawal',
            'transaction_date' => now()->toDateString(),
            'amount' => '50000.00',
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $accountId = $contrib['partner_capital_account_id'];
        $stmt = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/partner-capital-accounts/{$accountId}/statement")
            ->assertOk()
            ->json('data.capital_statement');

        $this->assertSame('450000.00', $stmt['balance']);
        $this->assertSame('450000.00', $this->accountCreditBalance($ctx['company']->id, '3100'));
    }

    public function test_vehicle_acquisition_not_auto_capitalized(): void
    {
        $ctx = $this->seedOperationalFleet('4CA');

        $acq = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/vehicle-acquisitions', [
            'vehicle_id' => $ctx['vehicle']->id,
            'acquisition_date' => now()->toDateString(),
            'investment_basis_amount' => '1547000.00',
            'purchase_price_amount' => '1500000.00',
            'other_costs_amount' => '47000.00',
            'source_reference' => 'workbook-basis-fixture',
            'notes' => 'મૂળ કિંમત fixture — not statutory asset cost',
        ])->assertCreated()->json('data.vehicle_acquisition');

        $this->assertSame('1547000.00', $acq['investment_basis_amount']);
        $this->assertSame('uncapitalized', $acq['capitalization_status']);
        $this->assertFalse($acq['is_auto_capitalized']);
        $this->assertNull($acq['capitalization_journal_entry_id']);

        // No vehicle asset (1500) movement from recording acquisition alone.
        $this->assertSame('0.00', $this->accountDebitBalance($ctx['company']->id, '1500'));

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/vehicle-acquisitions/{$acq['id']}/attempt-capitalize")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'capitalization_policy_blocked');

        $this->assertSame(
            AcquisitionCapitalizationStatus::Uncapitalized,
            VehicleAcquisition::query()->findOrFail($acq['id'])->capitalization_status,
        );
    }

    public function test_partner_current_distinct_from_capital(): void
    {
        $ctx = $this->seedOperationalFleet('4CP');
        $cash = $this->createCashAccount($ctx);
        $partner = Partner::factory()->create(['company_id' => $ctx['company']->id]);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/capital-transactions', [
            'partner_id' => $partner->id,
            'transaction_type' => 'contribution',
            'transaction_date' => now()->toDateString(),
            'amount' => '100000.00',
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/partner-current-transactions', [
            'partner_id' => $partner->id,
            'transaction_type' => 'credit',
            'transaction_date' => now()->toDateString(),
            'amount' => '25000.00',
            'client_uuid' => (string) Str::uuid(),
            'notes' => 'Distribution accrual placeholder — not 4D finalize',
        ])->assertCreated();

        $this->assertSame('100000.00', $this->accountCreditBalance($ctx['company']->id, '3100'));
        $this->assertSame('25000.00', $this->accountCreditBalance($ctx['company']->id, '2400'));

        $currentId = $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/partner-current-accounts?partner_id='.$partner->id)
            ->assertOk()
            ->json('data.partner_current_accounts.0.id');

        $stmt = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/partner-current-accounts/{$currentId}/statement")
            ->assertOk()
            ->json('data.current_statement');
        $this->assertSame('25000.00', $stmt['balance']);
    }

    public function test_driver_and_staff_capital_permissions(): void
    {
        $ctx = $this->seedOperationalFleet('4CS');
        $partner = Partner::factory()->create(['company_id' => $ctx['company']->id]);

        $this->asDriverJson($ctx, 'GET', '/api/v1/accounting/partner-capital-accounts')
            ->assertForbidden();
        $this->asDriverJson($ctx, 'GET', '/api/v1/accounting/vehicle-acquisitions')
            ->assertForbidden();

        $this->asStaffJson($ctx, 'GET', '/api/v1/accounting/partner-capital-accounts')
            ->assertOk();
        $this->asStaffJson($ctx, 'POST', '/api/v1/accounting/capital-transactions', [
            'partner_id' => $partner->id,
            'transaction_type' => 'opening',
            'transaction_date' => now()->toDateString(),
            'amount' => '1000.00',
        ])->assertForbidden();
    }

    public function test_cross_company_capital_denied(): void
    {
        $a = $this->seedOperationalFleet('4CXA');
        $b = $this->seedOperationalFleet('4CXB');
        $partnerB = Partner::factory()->create(['company_id' => $b['company']->id]);
        $cashA = $this->createCashAccount($a);

        $this->asOwnerJson($a, 'POST', '/api/v1/accounting/capital-transactions', [
            'partner_id' => $partnerB->id,
            'transaction_type' => 'contribution',
            'transaction_date' => now()->toDateString(),
            'amount' => '1000.00',
            'payment_account_id' => $cashA->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(404);
    }

    public function test_adr037_company_default_fix_preserves_custom_and_entry_snapshots(): void
    {
        $ctx = $this->seedOperationalFleet('ADR');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(DriverCompensationService::class)->seedCompanyDefaults($ctx['company']->id, $ctx['owner']);

        // Explicit customized daily-rate (not the incorrect 2400 default).
        $custom = DriverCompensationRate::query()->create([
            'company_id' => $ctx['company']->id,
            'driver_id' => $ctx['driver']->id,
            'compensation_type' => DriverCompensationType::DailyRateDriver,
            'daily_wage_amount' => '1600.00',
            'max_selectable_days' => null,
            'effective_from' => '2024-01-01',
            'status' => 'active',
            'is_company_default' => false,
            'created_by' => $ctx['owner']->id,
        ]);

        $entry = DriverCompensationEntry::query()->create([
            'company_id' => $ctx['company']->id,
            'trip_id' => $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
                'vehicle_id' => $ctx['vehicle']->id,
                'driver_id' => $ctx['driver']->id,
                'freight_amount' => '100.00',
            ])->json('data.trip.id'),
            'driver_id' => $ctx['driver']->id,
            'compensation_type_snapshot' => DriverCompensationType::DailyRateDriver->value,
            'days' => 2,
            'rate_snapshot' => '1600.00',
            'amount' => '3200.00',
            'configured_max_days_snapshot' => null,
            'rate_id' => $custom->id,
            'entry_date' => now()->toDateString(),
            'created_by' => $ctx['owner']->id,
        ]);

        // Re-seed / clarifications must not rewrite customized rates or entry snapshots.
        app(DriverCompensationService::class)->seedCompanyDefaults($ctx['company']->id, $ctx['owner']);

        $this->assertSame('1600.00', Money::toApiString($custom->fresh()->daily_wage_amount));
        $this->assertSame('1600.00', Money::toApiString($entry->fresh()->rate_snapshot));
        $this->assertSame('3200.00', Money::toApiString($entry->fresh()->amount));

        $companyDefault = DriverCompensationRate::query()
            ->where('company_id', $ctx['company']->id)
            ->whereNull('driver_id')
            ->where('compensation_type', DriverCompensationType::DailyRateDriver)
            ->where('is_company_default', true)
            ->firstOrFail();
        $this->assertSame('1400.00', Money::toApiString($companyDefault->daily_wage_amount));
    }

    private function createCashAccount(array $ctx): PaymentAccount
    {
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $cashGl = Account::query()->where('company_id', $ctx['company']->id)->where('code', '1000')->firstOrFail();

        return PaymentAccount::query()->create([
            'company_id' => $ctx['company']->id,
            'name' => 'Capital Cash',
            'account_type' => 'cash',
            'gl_account_id' => $cashGl->id,
            'currency' => 'INR',
            'status' => 'active',
            'is_default' => true,
            'created_by' => $ctx['owner']->id,
        ]);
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
