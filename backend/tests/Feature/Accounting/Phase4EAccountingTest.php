<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Models\LoanPayment;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\ReportExport;
use App\Domain\Accounting\Services\Reporting\ReportTableService;
use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Services\DriverCompensationService;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\TripExpense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Phase 4E reference cases A–N (synthetic fixtures).
 */
class Phase4EAccountingTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_case_a_loan_disbursement(): void
    {
        $ctx = $this->seedOperationalFleet('4EA');
        $cash = $this->bankAccount($ctx);
        $loanId = $this->createLoan($ctx, '1000000.00');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/vehicle-loans/{$loanId}/disburse", [
            'amount' => '1000000.00',
            'payment_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->assertSame('1000000.00', $this->debitNet($ctx, '1010'));
        $this->assertSame('1000000.00', $this->creditNet($ctx, '2500'));
        $this->assertSame('0.00', $this->creditNet($ctx, '4000'));
    }

    public function test_case_b_emi_principal_interest(): void
    {
        $ctx = $this->seedOperationalFleet('4EB');
        $cash = $this->bankAccount($ctx);
        $loanId = $this->createLoan($ctx, '1000000.00');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/vehicle-loans/{$loanId}/disburse", [
            'amount' => '1000000.00',
            'payment_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/vehicle-loans/{$loanId}/payments", [
            'amount' => '25791.00',
            'principal_amount' => '20000.00',
            'interest_amount' => '5791.00',
            'payment_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $loan = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/vehicle-loans/{$loanId}")
            ->assertOk()->json('data');
        $this->assertSame('980000.00', $loan['outstanding_principal']);
        $this->assertSame('5791.00', $this->debitNet($ctx, '5300'));
        $this->assertSame('0.00', Money::subtract($this->debitNet($ctx, '5900'), '0.00')); // principal not opex
    }

    public function test_case_c_missing_emi_breakdown_preserved(): void
    {
        $ctx = $this->seedOperationalFleet('4EC');
        $cash = $this->bankAccount($ctx);
        $loanId = $this->createLoan($ctx, '500000.00');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/vehicle-loans/{$loanId}/payments", [
            'amount' => '25791.00',
            'payment_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonPath('error.code', 'loan_breakdown_pending');

        $this->assertSame(1, LoanPayment::query()->where('breakdown_status', 'pending')->count());
        $this->assertSame('0.00', $this->debitNet($ctx, '5300'));
    }

    public function test_case_d_fastag_recharge_and_toll(): void
    {
        $ctx = $this->seedOperationalFleet('4ED');
        $cash = $this->bankAccount($ctx);
        $acct = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'vehicle_id' => $ctx['vehicle']->id,
            'provider_name' => 'NHAI',
            'name' => 'Tag-1',
            'opening_balance' => '2000.00',
        ])->assertCreated()->json('data.fastag_account');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct['id']}/recharges", [
            'amount' => '10000.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct['id']}/toll-transactions", [
            'amount' => '6500.00',
            'transaction_date' => now()->toDateString(),
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $stmt = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/fastag-accounts/{$acct['id']}/statement")
            ->assertOk()->json('data');
        $this->assertSame('5500.00', $stmt['balance']);
        $this->assertSame('6500.00', $this->debitNet($ctx, '5030'));
        // Opening not journalled; GL prepaid net = recharge 10000 − toll 6500.
        $this->assertSame('3500.00', $this->debitNet($ctx, '1300'));
    }

    public function test_case_e_salary_accrual_and_partial_payment(): void
    {
        $ctx = $this->seedOperationalFleet('4EE');
        $cash = $this->bankAccount($ctx);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/drivers/{$ctx['driver']->id}/salary-history", [
            'compensation_type' => 'salaried_driver',
            'monthly_salary_amount' => '15000.00',
            'effective_from' => '2026-01-01',
        ])->assertCreated();

        $record = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/driver-salary-records', [
            'driver_id' => $ctx['driver']->id,
            'period_label' => '2026-01',
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'gross_amount' => '15000.00',
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.driver_salary_record');

        $salaryExpenseAfterAccrual = $this->debitNet($ctx, '5100');
        $this->assertSame('15000.00', $salaryExpenseAfterAccrual);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/driver-salary-records/{$record['id']}/payments", [
            'amount' => '10000.00',
            'payment_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $salaryExpenseAfterPayment = $this->debitNet($ctx, '5100');
        $this->assertSame($salaryExpenseAfterAccrual, $salaryExpenseAfterPayment);
        $this->assertDatabaseHas('driver_salary_records', [
            'id' => $record['id'],
            'outstanding_amount' => '5000.00',
        ]);
    }

    public function test_salary_withdrawals_are_allocated_and_kept_apart_from_trip_advances(): void
    {
        $ctx = $this->seedOperationalFleet('4ESA');
        $cash = $this->bankAccount($ctx);
        $driver = $ctx['driver']->id;
        $post = function (string $uri, array $body, ?string $key = null) use ($ctx) {
            $key ??= (string) Str::uuid();
            $this->withHeader('Idempotency-Key', $key);

            return $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/{$uri}", $body + ['client_uuid' => $key]);
        };

        // Money drawn during the month, before the salary is accrued; a retry records it once.
        $key = (string) Str::uuid();
        $body = ['amount' => '3000.00', 'advance_date' => '2026-01-10', 'payment_account_id' => $cash->id];
        $advance = $post("drivers/{$driver}/salary-advances", $body, $key)->assertCreated()->json('data.driver_salary_advance.id');
        $this->assertSame($advance, $post("drivers/{$driver}/salary-advances", $body, $key)->assertCreated()->json('data.driver_salary_advance.id'));

        $record = $post('driver-salary-records', ['driver_id' => $driver, 'period_label' => '2026-01', 'period_start' => '2026-01-01', 'period_end' => '2026-01-31', 'gross_amount' => '15000.00'])
            ->assertCreated()->json('data.driver_salary_record');
        $this->assertSame('15000.00', $record['outstanding_amount']);
        $post("driver-salary-records/{$record['id']}/payments", ['amount' => '2000.00', 'payment_date' => '2026-01-20', 'payment_account_id' => $cash->id])->assertCreated();

        $allocate = ['salary_record_id' => $record['id'], 'amount' => '3000.00', 'allocation_date' => '2026-01-31'];
        $post("driver-salary-advances/{$advance}/allocate", ['amount' => '3000.01'] + $allocate)->assertStatus(422);
        $after = $post("driver-salary-advances/{$advance}/allocate", $allocate)->assertCreated()->json('data.driver_salary_record');
        $this->assertSame('10000.00', $after['outstanding_amount']);
        $this->assertSame('3000.00', $after['advance_allocated_amount']);
        $post("driver-salary-advances/{$advance}/allocate", ['amount' => '0.01'] + $allocate)->assertStatus(422);

        $this->assertSame('15000.00', $this->debitNet($ctx, '5100'));
        $this->assertSame('0.00', $this->debitNet($ctx, '1210'));
        $this->assertSame('0.00', $this->debitNet($ctx, '1200'));
        $this->assertSame('-10000.00', $this->debitNet($ctx, '2100'));

        $ledger = $this->asOwnerJson($ctx, 'GET', "/api/v1/drivers/{$driver}/compensation")->assertOk()->json('data.driver_pay.salary_ledger');
        $this->assertSame('10000.00', $ledger['salary_outstanding']);
        $this->assertSame('10000.00', $ledger['balance']);
        $this->assertSame('0.00', $ledger['advance_unallocated']);
        $this->assertSame(['advance', 'payment', 'salary'], array_column($ledger['lines'], 'type'));

        // The salary report agrees: set off counts as settled.
        $report = app(ReportTableService::class)->build($ctx['company']->id, 'driver_pay', ['from_date' => '2026-01-01', 'to_date' => '2026-01-31']);
        $this->assertSame('5000.00', $report['rows'][0]['paid']);

        $this->asDriverJson($ctx, 'POST', "/api/v1/accounting/drivers/{$driver}/salary-advances", $body)->assertForbidden();
        $this->asDriverJson($ctx, 'GET', "/api/v1/drivers/{$driver}/compensation")->assertForbidden();
    }

    public function test_cases_f_g_compensation_rates_and_no_seven_day_cap(): void
    {
        $ctx = $this->seedOperationalFleet('4EF');
        app(DriverCompensationService::class)->seedCompanyDefaults($ctx['company']->id, $ctx['owner']);
        $ctx['driver']->update(['compensation_type' => DriverCompensationType::SalariedDriver]);

        $tripId = $this->createTrip($ctx);
        $entry = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/compensation-entries", [
            'days' => 10,
            'compensation_type' => 'salaried_driver',
            'entry_date' => now()->toDateString(),
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data');
        $amount = $entry['compensation_entry']['amount']
            ?? $entry['driver_compensation_entry']['amount']
            ?? $entry['amount']
            ?? null;
        $this->assertSame('9000.00', Money::toApiString((string) $amount));

        $svc = app(DriverCompensationService::class);
        $calcF = $svc->calculate($ctx['driver']->fresh(), DriverCompensationType::SalariedDriver, 10, now()->toDateString());
        $this->assertSame('9000.00', $calcF['amount']);
        $calcLong = $svc->calculate($ctx['driver']->fresh(), DriverCompensationType::SalariedDriver, 15, now()->toDateString());
        $this->assertSame('13500.00', $calcLong['amount']);

        $daily = DriverCompensationType::DailyRateDriver;
        $ctx['driver']->update(['compensation_type' => $daily]);
        $calcG = $svc->calculate($ctx['driver']->fresh(), $daily, 15, now()->toDateString());
        $this->assertSame('21000.00', $calcG['amount']);
        $this->assertSame('1400.00', $calcG['rate']);
    }

    public function test_cases_h_i_j_advance_settlement_and_no_double_expense(): void
    {
        $ctx = $this->seedOperationalFleet('4EH');
        $cash = $this->bankAccount($ctx, '1000');
        $tripId = $this->createTrip($ctx);

        $adv = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/advances", [
            'amount' => '15000.00',
            'advance_date' => now()->toDateString(),
            'payment_mode' => 'cash',
        ])->assertCreated()->json('data');
        $advId = $adv['advance']['id'] ?? $adv['trip_advance']['id'] ?? $adv['id'] ?? null;
        $this->assertNotNull($advId);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trip-advances/{$advId}/post", [
            'payment_account_id' => $cash->id,
        ])->assertOk();
        $this->assertSame('15000.00', $this->debitNet($ctx, '1200'));
        $expenseBefore = $this->debitNet($ctx, '5400');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $tripId,
            'expense_category_id' => $ctx['category']->id,
            'amount' => '12000.00',
            'expense_date' => now()->toDateString(),
        ])->assertCreated();

        $settledH = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trips/{$tripId}/advance-settlements/post", [
            'settlement_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'record_return' => true,
            'return_amount' => '2000.00',
        ])->assertOk()->json('data.driver_advance_settlement');

        $this->assertSame('12000.00', Money::subtract($this->debitNet($ctx, '5400'), $expenseBefore));
        $this->assertSame('1000.00', $settledH['outstanding_amount']);
        $this->assertSame('12000.00', $settledH['utilized_amount']);
        $this->assertSame('2000.00', $settledH['returned_amount']);
        // Advance asset net = issued − utilized − returned
        $this->assertSame('1000.00', $this->debitNet($ctx, '1200'));

        // Case I — new trip reimbursement
        $trip2 = $this->createTrip($ctx);
        $adv2 = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip2}/advances", [
            'amount' => '10000.00',
            'advance_date' => now()->toDateString(),
            'payment_mode' => 'cash',
        ])->assertCreated()->json('data');
        $adv2Id = $adv2['advance']['id'] ?? $adv2['trip_advance']['id'] ?? $adv2['id'];
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trip-advances/{$adv2Id}/post", [
            'payment_account_id' => $cash->id,
        ])->assertOk();
        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $trip2,
            'expense_category_id' => $ctx['category']->id,
            'amount' => '12500.00',
            'expense_date' => now()->toDateString(),
        ])->assertCreated();
        $expBeforeI = $this->debitNet($ctx, '5400');
        $settlement = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trips/{$trip2}/advance-settlements/post", [
            'settlement_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
        ])->assertOk()->json('data.driver_advance_settlement');
        $this->assertSame('2500.00', $settlement['reimbursement_payable_amount']);
        $expenseDeltaAfterSettlement = Money::subtract($this->debitNet($ctx, '5400'), $expBeforeI);
        $this->assertSame('12500.00', $expenseDeltaAfterSettlement);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/driver-advance-settlements/{$settlement['id']}/reimbursement-payments", [
            'amount' => '2500.00',
            'payment_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();
        $expenseDeltaAfterReimbursement = Money::subtract($this->debitNet($ctx, '5400'), $expBeforeI);
        $this->assertSame($expenseDeltaAfterSettlement, $expenseDeltaAfterReimbursement);

        // Case J — already posted expense
        $trip3 = $this->createTrip($ctx);
        $adv3 = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip3}/advances", [
            'amount' => '5000.00',
            'advance_date' => now()->toDateString(),
            'payment_mode' => 'cash',
        ])->assertCreated()->json('data');
        $adv3Id = $adv3['advance']['id'] ?? $adv3['trip_advance']['id'] ?? $adv3['id'];
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trip-advances/{$adv3Id}/post", [
            'payment_account_id' => $cash->id,
        ])->assertOk();
        $exp = $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $trip3,
            'expense_category_id' => $ctx['category']->id,
            'amount' => '5000.00',
            'expense_date' => now()->toDateString(),
        ])->assertCreated()->json('data');
        $expId = $exp['trip_expense']['id'] ?? $exp['id'] ?? $exp['expense']['id'];
        TripExpense::query()->whereKey($expId)->update([
            'posting_status' => 'posted',
        ]);
        $expBeforeJ = $this->debitNet($ctx, '5400');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trips/{$trip3}/advance-settlements/post", [
            'settlement_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
        ])->assertOk();
        $this->assertSame($expBeforeJ, $this->debitNet($ctx, '5400'));
    }

    public function test_case_l_compensation_accrual_b_drv_03_and_readiness(): void
    {
        $ctx = $this->seedOperationalFleet('4EL');
        $cash = $this->bankAccount($ctx);
        app(DriverCompensationService::class)->seedCompanyDefaults($ctx['company']->id, $ctx['owner']);
        $ctx['driver']->update(['compensation_type' => DriverCompensationType::SalariedDriver]);
        $tripId = $this->createTrip($ctx);
        $created = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/compensation-entries", [
            'days' => 10,
            'compensation_type' => 'salaried_driver',
            'entry_date' => now()->toDateString(),
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data');
        $entryId = $created['compensation_entry']['id']
            ?? $created['driver_compensation_entry']['id']
            ?? $created['id']
            ?? null;
        $this->assertNotNull($entryId);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/driver-compensation-entries/{$entryId}/accrue")
            ->assertOk();
        $compExpenseAfterAccrual = $this->debitNet($ctx, '5110');
        $this->assertSame('9000.00', $compExpenseAfterAccrual);
        $this->assertSame('9000.00', $this->creditNet($ctx, '2110'));

        // Idempotent second accrue
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/driver-compensation-entries/{$entryId}/accrue")->assertOk();
        $this->assertSame($compExpenseAfterAccrual, $this->debitNet($ctx, '5110'));

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/driver-compensation-entries/{$entryId}/payments", [
            'payment_account_id' => $cash->id,
            'payment_date' => now()->toDateString(),
            'client_uuid' => (string) Str::uuid(),
        ])->assertOk();
        $this->assertSame(0, Money::compare($compExpenseAfterAccrual, $this->debitNet($ctx, '5110')));

        $ready = $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reports/financial-readiness')
            ->assertOk()->json('data.financial_readiness');
        $this->assertTrue($ready['distribution_posting_blocked']);
        $this->assertFalse($ready['ready_for_distribution_posting']);

        $this->asDriverJson($ctx, 'POST', '/api/v1/accounting/vehicle-loans', [
            'vehicle_id' => $ctx['vehicle']->id,
            'lender_name' => 'X',
            'start_date' => now()->toDateString(),
            'original_principal' => '1.00',
        ])->assertForbidden();
    }

    public function test_case_n_distribution_still_blocked(): void
    {
        $ctx = $this->seedOperationalFleet('4EN');
        // Ensure readiness endpoint exists and distribution attempt-post path untouched conceptually
        $ready = $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reports/financial-readiness')
            ->assertOk()->json('data.financial_readiness');
        $this->assertSame('distribution_posting_policy_blocked', $ready['blocking_code']);
    }

    private function createLoan(array $ctx, string $principal): int
    {
        return (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/vehicle-loans', [
            'vehicle_id' => $ctx['vehicle']->id,
            'lender_name' => 'HDFC Bank',
            'loan_reference' => 'LN-'.Str::random(6),
            'start_date' => now()->toDateString(),
            'original_principal' => $principal,
            'opening_outstanding_principal' => $principal,
            'emi_amount' => '25791.00',
        ])->assertCreated()->json('data.vehicle_loan.id');
    }

    private function createTrip(array $ctx): int
    {
        return (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '1000.00',
        ])->assertCreated()->json('data.trip.id');
    }

    public function test_salary_ledger_carries_balances_across_months_filters_and_exports(): void
    {
        $ctx = $this->seedOperationalFleet('4ESL');
        $bank = $this->bankAccount($ctx);
        $driver = $ctx['driver']->id;
        $post = function (string $uri, array $body) use ($ctx) {
            $key = (string) Str::uuid();
            $this->withHeader('Idempotency-Key', $key);

            return $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/{$uri}", $body + ['client_uuid' => $key]);
        };
        $accrue = fn (string $month, string $end) => $post('driver-salary-records', ['driver_id' => $driver, 'period_label' => $month, 'period_start' => "{$month}-01", 'period_end' => $end, 'gross_amount' => '15000.00'])
            ->assertCreated()->json('data.driver_salary_record.id');
        $pay = fn (int $record, string $amount, string $date) => $post("driver-salary-records/{$record}/payments", ['amount' => $amount, 'payment_date' => $date, 'payment_account_id' => $bank->id])->assertCreated();

        // Two withdrawals in January, then a part payment of that salary; one more of each in February.
        foreach ([['2000.00', '2026-01-05'], ['3000.00', '2026-01-15'], ['1000.00', '2026-02-10']] as [$amount, $date]) {
            $post("drivers/{$driver}/salary-advances", ['amount' => $amount, 'advance_date' => $date, 'payment_account_id' => $bank->id])->assertCreated();
        }
        $january = $accrue('2026-01', '2026-01-31');
        $pay($january, '4000.00', '2026-02-02');
        $february = $accrue('2026-02', '2026-02-28');
        $pay($february, '500.00', '2026-02-28');

        $ledger = fn (string $query = '') => $this->asOwnerJson($ctx, 'GET', "/api/v1/drivers/{$driver}/compensation{$query}")->assertOk()->json('data.driver_pay.salary_ledger');
        $all = $ledger();
        $this->assertSame('19500.00', $all['balance']);
        $this->assertSame('25500.00', $all['salary_outstanding']);
        $this->assertSame(['2026-01', '2026-02'], array_column($all['months'], 'month'));
        $this->assertSame(['0.00', '15000.00', '5000.00', '10000.00'], [$all['months'][0]['opening'], $all['months'][0]['earned'], $all['months'][0]['given'], $all['months'][0]['closing']]);
        $this->assertSame(['10000.00', '15000.00', '5500.00', '19500.00'], [$all['months'][1]['opening'], $all['months'][1]['earned'], $all['months'][1]['given'], $all['months'][1]['closing']]);

        $dated = $ledger('?from=2026-02-01&to=2026-02-28&type=withdrawal');
        $this->assertSame('10000.00', $dated['opening_balance']);
        $this->assertSame('19500.00', $dated['closing_balance']);
        $this->assertSame(['payment', 'advance', 'payment'], array_column($dated['lines'], 'type'));
        $this->asOwnerJson($ctx, 'GET', "/api/v1/drivers/{$driver}/compensation?type=trip")->assertStatus(422);

        $export = $this->asOwnerJson($ctx, 'POST', '/api/v1/report-exports', ['report_type' => 'driver_ledger', 'format' => 'xlsx', 'scope_id' => $driver, 'from_date' => '2026-02-01', 'to_date' => '2026-02-28'])
            ->assertCreated()->json('data.report_export');
        $row = ReportExport::withoutGlobalScopes()->findOrFail($export['id']);
        $sheet = IOFactory::load(Storage::disk('local')->path($row->storage_path))->getActiveSheet()->toArray(null, true, false);
        $this->assertSame('Carried forward', $sheet[1][1]);
        $this->assertEquals(10000, $sheet[1][4]);

        // Setting an advance against salary moves no money: outstanding falls, the balance does not.
        $advance = $this->asOwnerJson($ctx, 'GET', "/api/v1/drivers/{$driver}/compensation")->json('data.driver_pay.salary_advances');
        $first = collect($advance)->firstWhere('amount', '3000.00')['id'];
        $post("driver-salary-advances/{$first}/allocate", ['salary_record_id' => $february, 'amount' => '3000.00', 'allocation_date' => '2026-02-28'])->assertSuccessful();
        $after = $ledger();
        $this->assertSame('19500.00', $after['balance']);
        $this->assertSame('22500.00', $after['salary_outstanding']);
        $this->assertSame('3000.00', $after['advance_unallocated']);
        $this->asDriverJson($ctx, 'POST', '/api/v1/report-exports', ['report_type' => 'driver_ledger', 'format' => 'pdf', 'scope_id' => $driver])->assertForbidden();
    }

    private function bankAccount(array $ctx, string $gl = '1010'): PaymentAccount
    {
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $glAccount = Account::query()->where('company_id', $ctx['company']->id)->where('code', $gl)->firstOrFail();

        return PaymentAccount::query()->create([
            'company_id' => $ctx['company']->id,
            'name' => 'Bank '.$gl,
            'account_type' => $gl === '1000' ? 'cash' : 'bank',
            'gl_account_id' => $glAccount->id,
            'currency' => 'INR',
            'status' => 'active',
            'is_default' => true,
            'created_by' => $ctx['owner']->id,
        ]);
    }

    private function debitNet(array $ctx, string $code): string
    {
        return Money::subtract($this->debitSide($ctx, $code), $this->creditSide($ctx, $code));
    }

    private function creditNet(array $ctx, string $code): string
    {
        return Money::subtract($this->creditSide($ctx, $code), $this->debitSide($ctx, $code));
    }

    private function debitSide(array $ctx, string $code): string
    {
        return $this->sums($ctx, $code)[0];
    }

    private function creditSide(array $ctx, string $code): string
    {
        return $this->sums($ctx, $code)[1];
    }

    /** @return array{0: string, 1: string} */
    private function sums(array $ctx, string $code): array
    {
        $accountId = Account::query()->where('company_id', $ctx['company']->id)->where('code', $code)->value('id');
        $row = JournalEntryLine::query()
            ->where('company_id', $ctx['company']->id)
            ->where('account_id', $accountId)
            ->selectRaw('COALESCE(SUM(debit),0) as d, COALESCE(SUM(credit),0) as c')
            ->first();

        return [Money::toApiString($row->d ?? '0'), Money::toApiString($row->c ?? '0')];
    }
}
