<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\ReportExport;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Fleet\Models\Partner;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class PartnerReportsTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_partner_money_is_counted_once_percentages_stay_independent_and_exports_match(): void
    {
        app(FeatureCatalogService::class)->seedDefaults();
        $ctx = $this->seedOperationalFleet('PREP');
        $company = $ctx['company']->id;
        app(TenantContext::class)->set($company, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($company);
        $bank = PaymentAccount::query()->create([
            'company_id' => $company, 'uuid' => (string) Str::uuid(), 'name' => 'B', 'account_type' => 'bank', 'status' => 'active',
            'gl_account_id' => Account::query()->where('company_id', $company)->where('code', '1010')->firstOrFail()->id,
        ])->id;
        $one = Partner::query()->create(['company_id' => $company, 'name' => 'Synthetic One', 'status' => 'active'])->id;
        $two = Partner::query()->create(['company_id' => $company, 'name' => 'Synthetic Two', 'status' => 'active'])->id;
        $vehicle = $ctx['vehicle']->id;

        // A repeated request records the money once.
        $key = (string) Str::uuid();
        foreach ([1, 2] as $ignored) {
            $this->withHeader('Idempotency-Key', $key);
            $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/capital-transactions', [
                'partner_id' => $one, 'vehicle_id' => $vehicle, 'transaction_type' => 'contribution',
                'transaction_date' => '2026-11-02', 'amount' => '1000.00', 'payment_account_id' => $bank, 'client_uuid' => $key,
            ])->assertCreated();
        }
        $this->flushHeaders();
        $this->assertSame(1, DB::table('capital_transactions')->count());

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/partner-current-transactions', [
            'partner_id' => $one, 'transaction_type' => 'opening', 'transaction_date' => '2026-11-01', 'amount' => '300.00',
        ])->assertCreated();
        foreach (['ownership' => ['50', '50'], 'profit' => ['70', '30']] as $type => [$a, $b]) {
            $this->asOwnerJson($ctx, 'POST', "/api/v1/vehicles/{$vehicle}/partnerships", ['effective_from' => '2026-11-01', 'status' => 'active', 'shares' => [
                ['partner_id' => $one, 'share_percent' => $a, 'share_type' => $type], ['partner_id' => $two, 'share_percent' => $b, 'share_type' => $type],
            ]])->assertCreated();
        }

        $table = fn (string $type) => $this->asOwnerJson($ctx, 'GET', "/api/v1/reports/tables/{$type}?to_date=2026-11-30")->assertOk()->json('data.report');
        $summary = fn (array $report, string $key) => collect($report['summary'])->firstWhere('key', $key)['value'];
        $this->assertSame('1000.00', $summary($table('partners'), 'capital_balance'));
        $this->assertSame('300.00', $summary($table('partners'), 'current_balance'));
        $mine = collect($table('investments')['rows'])->firstWhere('partner', 'Synthetic One');
        $this->assertSame(['50.00%', '70.00%', '1000.00'], [$mine['ownership'], $mine['profit_share'], $mine['capital_balance']]);

        $scheme = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/distribution-schemes', ['name' => 'S', 'target_type' => 'vehicle', 'vehicle_id' => $vehicle])->assertCreated()->json('data.distribution_scheme');
        $version = $scheme['versions'][0]['id'];
        $this->asOwnerJson($ctx, 'PUT', "/api/v1/accounting/distribution-scheme-versions/{$version}/stages", ['stages' => [
            ['sort_order' => 1, 'name' => 'Remuneration', 'stage_key' => 'remuneration', 'calculation_basis' => 'original_result', 'allocation_method' => 'percentage', 'members' => [['partner_id' => $one, 'sort_order' => 1, 'percentage' => '12']]],
            ['sort_order' => 2, 'name' => 'Shares', 'stage_key' => 'residual', 'calculation_basis' => 'remaining_result', 'allocation_method' => 'equal_split', 'members' => [['partner_id' => $one, 'sort_order' => 1], ['partner_id' => $two, 'sort_order' => 2]]],
        ]])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/distribution-scheme-versions/{$version}/activate", ['effective_from' => '2026-11-01'])->assertOk();
        $this->assertCount(3, $table('profit_sharing')['rows']);

        $journals = DB::table('journal_entries')->count();
        $run = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/distribution-runs/calculate', ['distribution_scheme_version_id' => $version, 'input_distributable_amount' => '1000.01', 'client_uuid' => (string) Str::uuid()])->assertCreated()->json('data.distribution_run');
        $this->assertSame('1000.01', $run['allocated_total_amount']);
        $this->assertSame($journals, DB::table('journal_entries')->count());

        // A cost with no vehicle is shown apart and the company is counted once.
        $vehicles = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/tables/vehicles?from_date=2026-11-01&to_date=2026-11-30')->json('data.report');
        $this->assertSame('0.00', $summary($vehicles, 'company_profit'));

        $export = function (string $type, int $scope) use ($ctx, $company): array {
            $id = $this->asOwnerJson($ctx, 'POST', '/api/v1/report-exports', ['report_type' => $type, 'format' => 'xlsx', 'scope_id' => $scope])->assertCreated()->json('data.report_export.id');
            app(TenantContext::class)->set($company, null, TenantRole::Owner->value);
            $this->asOwnerJson($ctx, 'POST', '/api/v1/report-exports', ['report_type' => $type, 'format' => 'pdf', 'locale' => 'hi', 'scope_id' => $scope])->assertCreated();
            app(TenantContext::class)->set($company, null, TenantRole::Owner->value);
            $path = Storage::disk('local')->path(ReportExport::query()->findOrFail($id)->storage_path);

            return array_merge(...IOFactory::load($path)->getActiveSheet()->toArray(null, true, false));
        };
        $this->assertContains(1000.01, $export('distribution_run', $run['id']));
        $current = DB::table('partner_current_accounts')->value('id');
        $this->assertContains(300.0, $export('partner_current_statement', $current));

        $this->asDriverJson($ctx, 'GET', '/api/v1/reports/tables/partners')->assertForbidden();
        $this->asDriverJson($ctx, 'POST', '/api/v1/report-exports', ['report_type' => 'distribution_run', 'format' => 'xlsx', 'scope_id' => $run['id']])->assertForbidden();
    }
}
