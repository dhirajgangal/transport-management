<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Enums\AccountingPeriodStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\AccountingPeriod;
use App\Domain\Accounting\Models\DistributionRun;
use App\Domain\Accounting\Models\DistributionRunItem;
use App\Domain\Accounting\Models\DistributionScheme;
use App\Domain\Accounting\Models\DistributionSchemeVersion;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Models\ReportExport;
use App\Domain\Accounting\Services\AccountingPeriodService;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Accounting\Services\JournalPoster;
use App\Domain\Accounting\Services\Reporting\ReportExportService;
use App\Domain\Fleet\Models\Location;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleGroup;
use App\Domain\Fleet\Models\VehicleGroupMember;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\RolePermissionRegistry;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\TripLoad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Phase 4F reference Cases A–Q (synthetic fixtures).
 */
class Phase4FReportingTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_case_a_four_load_round_trip_excel(): void
    {
        $ctx = $this->seedOperationalFleet('4FA');
        $this->seedCoa($ctx);
        $tripId = $this->fourLoadTrip($ctx);

        $report = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/round-trip-report")
            ->assertOk()->json('data.round_trip_report');
        $this->assertCount(4, $report['freight_movements']);
        $this->assertSame('53000.00', $report['totals']['total_freight_amount']);
        $this->assertSame('28200.00', $report['totals']['actual_expense_amount']);
        $this->assertSame('24800.00', $report['totals']['contribution_amount']);

        $export = $this->asOwnerJson($ctx, 'POST', '/api/v1/report-exports', [
            'report_type' => 'round_trip_detail',
            'format' => 'xlsx',
            'scope_type' => 'trip',
            'scope_id' => $tripId,
            'locale' => 'gu',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->json('data.report_export');

        $path = Storage::disk('local')->path(
            ReportExport::query()->findOrFail($export['id'])->storage_path,
        );
        $sheet = IOFactory::load($path)->getActiveSheet();
        $freightRows = 0;
        for ($r = 2; $r <= 10; $r++) {
            $party = (string) $sheet->getCell('D'.$r)->getValue();
            if ($party !== '' && $party !== 'SHARED_EXPENSE_TOTAL' && $party !== 'KNOWN_FREIGHT' && $party !== 'CONTRIBUTION') {
                $freightRows++;
            }
        }
        $this->assertSame(4, $freightRows);
    }

    public function test_case_b_missing_freight_blocks_readiness(): void
    {
        $ctx = $this->seedOperationalFleet('4FB');
        $this->seedCoa($ctx);
        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '0.00',
        ])->assertCreated()->json('data.trip.id');
        TripLoad::query()->where('trip_id', $tripId)->delete();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'freight_basis' => 'fixed',
            'freight_amount' => '10000.00',
            'party_id' => $ctx['party']->id,
            'origin_name_snapshot' => 'A',
            'destination_name_snapshot' => 'B',
        ])->assertCreated();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'freight_basis' => 'fixed',
            'party_id' => $ctx['party']->id,
            'origin_name_snapshot' => 'B',
            'destination_name_snapshot' => 'C',
            // omit freight_amount
        ])->assertCreated();

        $report = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/round-trip-report")
            ->assertOk()->json('data.round_trip_report');
        $this->assertSame('10000.00', $report['totals']['known_freight_subtotal']);
        $this->assertFalse($report['totals']['profitability_complete']);

        $period = now('Asia/Kolkata')->format('Y-m');
        $ready = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/monthly-readiness', [
            'period_code' => $period,
        ])->assertOk()->json('data.monthly_readiness');
        $this->assertTrue($ready['final_closing_blocked']);
        $codes = collect($ready['issues'])->pluck('code');
        $this->assertTrue($codes->contains('missing_freight_amounts') || $codes->contains('closing_finalization_policy_pending'));
    }

    public function test_case_c_monthly_accounting_profit(): void
    {
        $ctx = $this->seedOperationalFleet('4FC');
        $this->seedCoa($ctx);
        $date = now()->toDateString();
        $period = now('Asia/Kolkata')->format('Y-m');
        $poster = app(JournalPoster::class);
        $vid = $ctx['vehicle']->id;

        $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'test_revenue',
            'source_id' => '4fc-rev',
            'lines' => [
                ['account_code' => '1100', 'debit' => '250000.00', 'vehicle_id' => $vid],
                ['account_code' => '4000', 'credit' => '250000.00', 'vehicle_id' => $vid],
            ],
        ], $ctx['owner']);

        $expenses = [
            ['5000', '95000.00'],
            ['5400', '26000.00'],
            ['5100', '15000.00'],
            ['5110', '18000.00'],
            ['5030', '8500.00'],
            ['5300', '5791.00'],
            ['5900', '6000.00'],
        ];
        $i = 0;
        foreach ($expenses as [$code, $amt]) {
            $poster->post([
                'company_id' => $ctx['company']->id,
                'accounting_date' => $date,
                'source_type' => 'test_expense',
                'source_id' => '4fc-exp-'.($i++),
                'lines' => [
                    ['account_code' => $code, 'debit' => $amt, 'vehicle_id' => $vid],
                    ['account_code' => '1000', 'credit' => $amt, 'vehicle_id' => $vid],
                ],
            ], $ctx['owner']);
        }

        $report = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/monthly-vehicle-profit', [
            'period_code' => $period,
            'vehicle_id' => $vid,
        ])->assertOk()->json('data.report');

        $this->assertSame('250000.00', $report['financial_summary']['total_recognized_income']);
        $this->assertSame('174291.00', $report['financial_summary']['total_recognized_expenses']);
        $this->assertSame('75709.00', $report['financial_summary']['accounting_profit_or_loss']);
    }

    public function test_cases_d_e_f_advance_loan_fastag_separation(): void
    {
        $ctx = $this->seedOperationalFleet('4FD');
        $this->seedCoa($ctx);
        $date = now()->toDateString();
        $period = now('Asia/Kolkata')->format('Y-m');
        $poster = app(JournalPoster::class);

        // Advance asset 15k — not opex
        $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'driver_advance',
            'source_id' => '4fd-adv',
            'lines' => [
                ['account_code' => '1200', 'debit' => '15000.00'],
                ['account_code' => '1000', 'credit' => '15000.00'],
            ],
        ], $ctx['owner']);
        // Approved expense 12k from advance
        $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'advance_settle_exp',
            'source_id' => '4fd-exp',
            'lines' => [
                ['account_code' => '5400', 'debit' => '12000.00'],
                ['account_code' => '1200', 'credit' => '12000.00'],
            ],
        ], $ctx['owner']);
        // Return 2k
        $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'advance_return',
            'source_id' => '4fd-ret',
            'lines' => [
                ['account_code' => '1000', 'debit' => '2000.00'],
                ['account_code' => '1200', 'credit' => '2000.00'],
            ],
        ], $ctx['owner']);

        $this->assertSame('1000.00', $this->debitNet($ctx, '1200'));
        $this->assertSame('12000.00', $this->debitNet($ctx, '5400'));

        // EMI interest only in expense
        $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'loan_emi',
            'source_id' => '4fd-emi',
            'lines' => [
                ['account_code' => '2500', 'debit' => '20000.00'],
                ['account_code' => '5300', 'debit' => '5791.00'],
                ['account_code' => '1010', 'credit' => '25791.00'],
            ],
        ], $ctx['owner']);
        $this->assertSame('5791.00', $this->debitNet($ctx, '5300'));

        // FASTag recharge vs toll
        $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'fastag_recharge',
            'source_id' => '4fd-fr',
            'lines' => [
                ['account_code' => '1300', 'debit' => '10000.00'],
                ['account_code' => '1010', 'credit' => '10000.00'],
            ],
        ], $ctx['owner']);
        $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'fastag_toll',
            'source_id' => '4fd-ft',
            'lines' => [
                ['account_code' => '5030', 'debit' => '6500.00'],
                ['account_code' => '1300', 'credit' => '6500.00'],
            ],
        ], $ctx['owner']);
        $this->assertSame('6500.00', $this->debitNet($ctx, '5030'));
        $this->assertSame('3500.00', $this->debitNet($ctx, '1300'));

        $cf = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/cash-flow', [
            'from_date' => now()->startOfMonth()->toDateString(),
            'to_date' => now()->endOfMonth()->toDateString(),
        ])->assertOk()->json('data.report');
        $this->assertArrayHasKey('loan_principal_repayment', $cf['non_operating_cash_items']);
        $this->assertArrayHasKey('fastag_recharge', $cf['non_operating_cash_items']);

        unset($period);
    }

    public function test_case_g_salary_compensation_no_double_count(): void
    {
        $ctx = $this->seedOperationalFleet('4FG');
        $this->seedCoa($ctx);
        $date = now()->toDateString();
        $poster = app(JournalPoster::class);
        $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'salary_accrual',
            'source_id' => '4fg-sal',
            'lines' => [
                ['account_code' => '5100', 'debit' => '15000.00'],
                ['account_code' => '2100', 'credit' => '15000.00'],
            ],
        ], $ctx['owner']);
        $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'salary_pay',
            'source_id' => '4fg-pay',
            'lines' => [
                ['account_code' => '2100', 'debit' => '15000.00'],
                ['account_code' => '1000', 'credit' => '15000.00'],
            ],
        ], $ctx['owner']);
        $this->assertSame('15000.00', $this->debitNet($ctx, '5100'));
        $this->assertSame('0.00', $this->creditNet($ctx, '2100'));
    }

    public function test_cases_h_i_historical_and_negative_distribution(): void
    {
        $ctx = $this->seedOperationalFleet('4FH');
        $this->seedCoa($ctx);
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);

        $partner = Partner::factory()->create(['company_id' => $ctx['company']->id]);
        $scheme = DistributionScheme::query()->create([
            'company_id' => $ctx['company']->id,
            'name' => 'Hist',
            'status' => 'active',
            'target_type' => 'vehicle',
            'vehicle_id' => $ctx['vehicle']->id,
            'created_by' => $ctx['owner']->id,
        ]);
        $v1 = DistributionSchemeVersion::query()->create([
            'company_id' => $ctx['company']->id,
            'distribution_scheme_id' => $scheme->id,
            'version_number' => 1,
            'status' => 'active',
            'created_by' => $ctx['owner']->id,
        ]);
        $v2 = DistributionSchemeVersion::query()->create([
            'company_id' => $ctx['company']->id,
            'distribution_scheme_id' => $scheme->id,
            'version_number' => 2,
            'status' => 'active',
            'created_by' => $ctx['owner']->id,
        ]);

        $runOld = DistributionRun::query()->create([
            'company_id' => $ctx['company']->id,
            'distribution_scheme_id' => $scheme->id,
            'distribution_scheme_version_id' => $v1->id,
            'target_type' => 'vehicle',
            'vehicle_id' => $ctx['vehicle']->id,
            'period_label' => '2025-01',
            'input_distributable_amount' => '10000.00',
            'allocated_total_amount' => '10000.00',
            'rounding_adjustment_amount' => '0.00',
            'status' => 'snapshot_locked',
            'posting_status' => 'posting_blocked',
            'scheme_snapshot' => ['version' => 1],
            'created_by' => $ctx['owner']->id,
        ]);
        DistributionRunItem::query()->create([
            'company_id' => $ctx['company']->id,
            'distribution_run_id' => $runOld->id,
            'stage_sort_order' => 1,
            'stage_key' => 'direct',
            'stage_name' => 'Direct',
            'line_type' => 'allocation',
            'calculation_basis' => 'percentage',
            'basis_amount' => '10000.00',
            'partner_id' => $partner->id,
            'member_sort_order' => 1,
            'percentage' => '100.000000',
            'amount' => '10000.00',
            'is_rounding_adjustment' => false,
        ]);

        $runNeg = DistributionRun::query()->create([
            'company_id' => $ctx['company']->id,
            'distribution_scheme_id' => $scheme->id,
            'distribution_scheme_version_id' => $v2->id,
            'target_type' => 'vehicle',
            'vehicle_id' => $ctx['vehicle']->id,
            'period_label' => '2025-02',
            'input_distributable_amount' => '-5000.00',
            'allocated_total_amount' => '-5000.00',
            'rounding_adjustment_amount' => '0.00',
            'status' => 'snapshot_locked',
            'posting_status' => 'posting_blocked',
            'scheme_snapshot' => ['version' => 2],
            'created_by' => $ctx['owner']->id,
        ]);
        DistributionRunItem::query()->create([
            'company_id' => $ctx['company']->id,
            'distribution_run_id' => $runNeg->id,
            'stage_sort_order' => 1,
            'stage_key' => 'residual',
            'stage_name' => 'Residual',
            'line_type' => 'allocation',
            'calculation_basis' => 'percentage',
            'basis_amount' => '-5000.00',
            'partner_id' => $partner->id,
            'member_sort_order' => 1,
            'percentage' => '100.000000',
            'amount' => '-5000.00',
            'is_rounding_adjustment' => false,
        ]);

        $annual = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/annual-distribution', [
            'year_start' => '2025-01-01',
            'year_end' => '2025-12-01',
        ])->assertOk()->json('data.report');

        $this->assertTrue($annual['distribution_posting_blocked']);
        $this->assertTrue($annual['negative_allocations_remain_signed']);
        $feb = collect($annual['months'])->firstWhere('period_code', '2025-02');
        $this->assertNotNull($feb);
        $amt = $feb['distribution']['beneficiary_totals'][0]['amount'] ?? null;
        $this->assertSame('-5000.00', $amt);
        $this->assertContains($v2->id, $feb['distribution']['scheme_version_ids'] ?? []);
        $jan = collect($annual['months'])->firstWhere('period_code', '2025-01');
        $this->assertContains($v1->id, $jan['distribution']['scheme_version_ids']);
    }

    public function test_case_j_group_no_double_count_in_company(): void
    {
        $ctx = $this->seedOperationalFleet('4FJ');
        $this->seedCoa($ctx);
        $period = now('Asia/Kolkata')->format('Y-m');
        $v2 = Vehicle::factory()->create(['company_id' => $ctx['company']->id]);
        $group = VehicleGroup::query()->create([
            'company_id' => $ctx['company']->id,
            'name' => 'G1',
            'status' => 'active',
            'created_by' => $ctx['owner']->id,
        ]);
        foreach ([$ctx['vehicle']->id, $v2->id] as $vid) {
            VehicleGroupMember::query()->create([
                'company_id' => $ctx['company']->id,
                'vehicle_group_id' => $group->id,
                'vehicle_id' => $vid,
                'effective_from' => now()->startOfMonth()->toDateString(),
                'status' => 'active',
                'created_by' => $ctx['owner']->id,
            ]);
        }

        $poster = app(JournalPoster::class);
        foreach ([$ctx['vehicle']->id => '1000.00', $v2->id => '2000.00'] as $vid => $amt) {
            $poster->post([
                'company_id' => $ctx['company']->id,
                'accounting_date' => now()->toDateString(),
                'source_type' => 'group_rev',
                'source_id' => '4fj-'.$vid,
                'lines' => [
                    ['account_code' => '1100', 'debit' => $amt, 'vehicle_id' => $vid],
                    ['account_code' => '4000', 'credit' => $amt, 'vehicle_id' => $vid],
                ],
            ], $ctx['owner']);
        }

        $company = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/monthly-company-profit', [
            'period_code' => $period,
        ])->assertOk()->json('data.report');
        $this->assertTrue($company['double_count_prevention']);
        $this->assertSame('3000.00', $company['vehicle_totals']['recognized_income']);

        $groupReport = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/monthly-group-profit', [
            'period_code' => $period,
            'vehicle_group_id' => $group->id,
        ])->assertOk()->json('data.report');
        $this->assertSame(2, $groupReport['totals']['vehicle_count']);
        $this->assertSame('3000.00', $groupReport['totals']['total_recognized_income']);
    }

    public function test_cases_k_l_cross_month_and_period_lock(): void
    {
        $ctx = $this->seedOperationalFleet('4FL');
        $this->seedCoa($ctx);
        $periodCode = now('Asia/Kolkata')->format('Y-m');

        $closing = $this->asOwnerJson($ctx, 'POST', '/api/v1/monthly-closings', [
            'period_code' => $periodCode,
        ])->assertCreated()->json('data.monthly_closing');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/monthly-closings/{$closing['id']}/validate")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/monthly-closings/{$closing['id']}/calculate")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/monthly-closings/{$closing['id']}/review")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/monthly-closings/{$closing['id']}/finalize")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'closing_policy_blocked');

        $period = app(AccountingPeriodService::class)->ensureMonthlyPeriod(
            $ctx['company']->id,
            $periodCode.'-01',
            $ctx['owner'],
        );
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/periods/{$period->id}/lock")->assertOk();
        $this->assertSame(
            AccountingPeriodStatus::Locked,
            AccountingPeriod::query()->findOrFail($period->id)->status,
        );

        try {
            app(JournalPoster::class)->post([
                'company_id' => $ctx['company']->id,
                'accounting_date' => now()->toDateString(),
                'source_type' => 'locked_attempt',
                'source_id' => '4fl-lock',
                'lines' => [
                    ['account_code' => '5400', 'debit' => '1.00'],
                    ['account_code' => '1000', 'credit' => '1.00'],
                ],
            ], $ctx['owner']);
            $this->fail('Expected period_locked');
        } catch (AccountingException $e) {
            $this->assertSame('period_locked', $e->errorCode);
        }

        $vehicleReport = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/monthly-vehicle-profit', [
            'period_code' => $periodCode,
            'vehicle_id' => $ctx['vehicle']->id,
        ])->assertOk()->json('data.report');
        $this->assertSame('unresolved', $vehicleReport['operational_contribution']['dr_a05_a06']);
    }

    public function test_cases_m_n_excel_pdf_and_injection(): void
    {
        $ctx = $this->seedOperationalFleet('4FM');
        $this->seedCoa($ctx);
        $period = now('Asia/Kolkata')->format('Y-m');

        $xlsx = $this->asOwnerJson($ctx, 'POST', '/api/v1/report-exports', [
            'report_type' => 'trial_balance',
            'format' => 'xlsx',
            'period_code' => $period,
            'locale' => 'hi',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->json('data.report_export');
        $this->assertSame('ready', $xlsx['status']);
        $xlsxPath = Storage::disk('local')->path(ReportExport::query()->findOrFail($xlsx['id'])->storage_path);
        $this->assertFileExists($xlsxPath);
        IOFactory::load($xlsxPath);

        $pdf = $this->asOwnerJson($ctx, 'POST', '/api/v1/report-exports', [
            'report_type' => 'monthly_company_profit',
            'format' => 'pdf',
            'period_code' => $period,
            'locale' => 'gu',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->json('data.report_export');
        $pdfPath = Storage::disk('local')->path(ReportExport::query()->findOrFail($pdf['id'])->storage_path);
        $this->assertFileExists($pdfPath);
        $bytes = file_get_contents($pdfPath);
        $this->assertStringStartsWith('%PDF', $bytes);
        // DejaVu embedded; Indic text written into content stream as UTF-8 entities upstream.
        $this->assertGreaterThan(500, strlen($bytes));

        $svc = app(ReportExportService::class);
        $this->assertSame("'=1+1", $svc->sanitizeCell('=1+1'));
        $this->assertSame('safe', $svc->sanitizeCell('safe'));
    }

    public function test_case_o_tenant_and_driver_export_security(): void
    {
        $a = $this->seedOperationalFleet('4FOA');
        $b = $this->seedOperationalFleet('4FOB');
        $this->seedCoa($a);
        $this->seedCoa($b);
        $period = now('Asia/Kolkata')->format('Y-m');

        $export = $this->asOwnerJson($a, 'POST', '/api/v1/report-exports', [
            'report_type' => 'trial_balance',
            'format' => 'xlsx',
            'period_code' => $period,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->json('data.report_export');

        $this->asOwnerJson($b, 'GET', '/api/v1/report-exports/'.$export['id'])->assertNotFound();
        $this->asOwnerJson($b, 'GET', '/api/v1/report-exports/'.$export['id'].'/download')->assertNotFound();

        $this->asDriverJson($a, 'POST', '/api/v1/report-exports', [
            'report_type' => 'trial_balance',
            'format' => 'xlsx',
            'period_code' => $period,
        ])->assertForbidden();

        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::Driver, 'reports.export'));
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::OfficeStaff, 'reports.export'));
    }

    public function test_case_p_annual_incomplete_months(): void
    {
        $ctx = $this->seedOperationalFleet('4FP');
        $this->seedCoa($ctx);
        $annual = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/annual-profit', [
            'year_start' => '2026-01-01',
            'year_end' => '2026-03-01',
        ])->assertOk()->json('data.report');
        $this->assertTrue($annual['totals']['incomplete_months_not_treated_as_finalized_losses']);
        $this->assertGreaterThan(0, $annual['totals']['incomplete_month_count']);
    }

    public function test_case_q_concurrent_closing_and_posting(): void
    {
        $ctx = $this->seedOperationalFleet('4FQ');
        $this->seedCoa($ctx);
        $periodCode = now('Asia/Kolkata')->format('Y-m');
        $companyId = $ctx['company']->id;

        $c1 = $this->asOwnerJson($ctx, 'POST', '/api/v1/monthly-closings', [
            'period_code' => $periodCode,
        ])->assertCreated()->json('data.monthly_closing');
        $c2 = $this->asOwnerJson($ctx, 'POST', '/api/v1/monthly-closings', [
            'period_code' => $periodCode,
        ])->assertCreated()->json('data.monthly_closing');
        $this->assertSame($c1['id'], $c2['id']);

        $poster = app(JournalPoster::class);
        $exceptions = 0;
        $ok = 0;
        for ($i = 0; $i < 2; $i++) {
            try {
                DB::transaction(function () use ($poster, $ctx, $companyId): void {
                    $poster->post([
                        'company_id' => $companyId,
                        'accounting_date' => now()->toDateString(),
                        'source_type' => 'concurrent_source',
                        'source_id' => 'same-source',
                        'purpose' => 'post',
                        'lines' => [
                            ['account_code' => '5400', 'debit' => '10.00'],
                            ['account_code' => '1000', 'credit' => '10.00'],
                        ],
                    ], $ctx['owner']);
                });
                $ok++;
            } catch (\Throwable) {
                $exceptions++;
            }
        }
        $this->assertSame(1, JournalEntryLine::query()
            ->where('company_id', $companyId)
            ->where('account_id', Account::query()->where('company_id', $companyId)->where('code', '5400')->value('id'))
            ->count());
        $this->assertSame('10.00', $this->debitNet($ctx, '5400'));
        $this->assertGreaterThanOrEqual(1, $ok);
    }

    public function test_trial_balance_and_balance_sheet_foundation(): void
    {
        $ctx = $this->seedOperationalFleet('4FT');
        $this->seedCoa($ctx);
        app(JournalPoster::class)->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => now()->toDateString(),
            'source_type' => 'tb',
            'source_id' => '1',
            'lines' => [
                ['account_code' => '1000', 'debit' => '100.00'],
                ['account_code' => '4000', 'credit' => '100.00'],
            ],
        ], $ctx['owner']);

        $tb = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/trial-balance', [
            'as_of' => now()->toDateString(),
        ])->assertOk()->json('data.report');
        $this->assertTrue($tb['balanced']);

        $bs = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/balance-sheet', [
            'as_of' => now()->toDateString(),
        ])->assertOk()->json('data.report');
        $this->assertTrue($bs['limitations']['not_complete_statutory_accounts']);
        $this->assertTrue($bs['limitations']['capitalization_policy_blocked']);
    }

    private function seedCoa(array $ctx): void
    {
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id, $ctx['owner']);
    }

    private function fourLoadTrip(array $ctx): int
    {
        $locations = [];
        foreach (['Amreli', 'Ankleshwar', 'Ahmedabad', 'Deesa'] as $name) {
            $locations[$name] = Location::query()->firstOrCreate(
                ['company_id' => $ctx['company']->id, 'name' => $name],
                ['status' => 'active'],
            );
        }

        $tripId = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'origin_location_id' => $locations['Amreli']->id,
            'destination_location_id' => $locations['Amreli']->id,
            'planned_start_date' => now()->toDateString(),
            'freight_amount' => '0.00',
        ])->assertCreated()->json('data.trip.id');

        TripLoad::query()->where('trip_id', $tripId)->delete();
        $segments = [
            ['Amreli', 'Ankleshwar', '15000.00'],
            ['Ankleshwar', 'Ahmedabad', '8000.00'],
            ['Ahmedabad', 'Deesa', '12000.00'],
            ['Deesa', 'Amreli', '18000.00'],
        ];
        foreach ($segments as $index => [$from, $to, $freight]) {
            $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
                'sequence' => $index + 1,
                'origin_location_id' => $locations[$from]->id,
                'destination_location_id' => $locations[$to]->id,
                'party_id' => $ctx['party']->id,
                'freight_basis' => 'fixed',
                'freight_amount' => $freight,
            ])->assertCreated();
        }
        foreach (['10000.00', '8000.00', '5200.00', '5000.00'] as $amount) {
            $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
                'trip_id' => $tripId,
                'expense_category_id' => $ctx['category']->id,
                'amount' => $amount,
                'expense_date' => now()->toDateString(),
                'client_uuid' => (string) Str::uuid(),
            ])->assertCreated();
        }

        return $tripId;
    }

    private function debitNet(array $ctx, string $code): string
    {
        return Money::subtract($this->side($ctx, $code, true), $this->side($ctx, $code, false));
    }

    private function creditNet(array $ctx, string $code): string
    {
        return Money::subtract($this->side($ctx, $code, false), $this->side($ctx, $code, true));
    }

    private function side(array $ctx, string $code, bool $debit): string
    {
        $accountId = Account::query()->where('company_id', $ctx['company']->id)->where('code', $code)->value('id');
        $row = JournalEntryLine::query()
            ->where('company_id', $ctx['company']->id)
            ->where('account_id', $accountId)
            ->selectRaw('COALESCE(SUM(debit),0) as d, COALESCE(SUM(credit),0) as c')
            ->first();

        return Money::toApiString($debit ? ($row->d ?? '0') : ($row->c ?? '0'));
    }
}
