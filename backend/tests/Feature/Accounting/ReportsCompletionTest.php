<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\ReportExport;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Accounting\Services\Reporting\ReportTableService;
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

class ReportsCompletionTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_reports_match_their_exports_and_accounts_terms_and_balance_checks_keep_history(): void
    {
        app(FeatureCatalogService::class)->seedDefaults();
        $ctx = $this->seedOperationalFleet('RPTS');
        $company = $ctx['company']->id;
        app(TenantContext::class)->set($company, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($company);
        $gl = Account::query()->where('company_id', $company)->where('code', '1010')->firstOrFail()->id;

        $account = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/payment-accounts', ['name' => 'Report bank', 'account_type' => 'bank', 'gl_account_id' => $gl])
            ->assertCreated()->json('data.payment_account.id');
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/payment-accounts', ['name' => 'Report bank', 'account_type' => 'bank', 'gl_account_id' => $gl])->assertStatus(422);
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/accounting/payment-accounts/{$account}", ['name' => 'Renamed bank', 'status' => 'archived'])
            ->assertOk()->assertJsonPath('data.payment_account.status', 'archived');
        $this->asDriverJson($ctx, 'PATCH', "/api/v1/accounting/payment-accounts/{$account}", ['status' => 'active'])->assertForbidden();

        $wallet = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', ['name' => 'W', 'vehicle_id' => $ctx['vehicle']->id])->assertCreated()->json('data.fastag_account.id');
        $recharge = fn () => $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$wallet}/recharges", [
            'amount' => '500.00', 'payment_account_id' => $account, 'transaction_date' => '2026-11-02', 'client_uuid' => (string) Str::uuid(),
        ]);
        $recharge()->assertStatus(422)->assertJsonPath('error.code', 'payment_account_archived');
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/accounting/payment-accounts/{$account}", ['status' => 'active'])->assertOk();
        $recharge()->assertCreated();

        $journals = DB::table('journal_entries')->count();
        $key = (string) Str::uuid();
        foreach ([1, 2] as $ignored) {
            $this->withHeader('Idempotency-Key', $key);
            $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$wallet}/balance-checks", [
                'as_of_date' => '2026-11-30', 'provider_balance' => '450.00', 'evidence_reference' => 'Provider app screenshot',
            ])->assertCreated()->assertJsonPath('data.balance_check.book_balance', '500.00')->assertJsonPath('data.balance_check.difference', '-50.00');
        }
        $this->assertSame(1, DB::table('fastag_balance_checks')->count());
        $this->assertSame($journals, DB::table('journal_entries')->count());

        foreach (ReportTableService::TYPES as $type) {
            $this->asOwnerJson($ctx, 'GET', "/api/v1/reports/tables/{$type}?from_date=2026-11-01&to_date=2026-11-30")->assertOk();
            foreach (['xlsx', 'pdf'] as $format) {
                $this->asOwnerJson($ctx, 'POST', '/api/v1/report-exports', [
                    'report_type' => "table_{$type}", 'format' => $format, 'locale' => 'gu', 'from_date' => '2026-11-01', 'to_date' => '2026-11-30',
                ])->assertCreated();
            }
        }
        $this->asDriverJson($ctx, 'GET', '/api/v1/reports/tables/profit_loss')->assertForbidden();

        $flow = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/tables/cash_flow?from_date=2026-11-01&to_date=2026-11-30')->json('data.report');
        $this->assertSame('500.00', $flow['rows'][0]['money_out']);
        $pl = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/tables/profit_loss?from_date=2026-11-01&to_date=2026-11-30')->json('data.report');
        // A recharge is not an expense.
        $this->assertSame('0.00', collect($pl['summary'])->firstWhere('key', 'expense')['value']);

        $id = $this->asOwnerJson($ctx, 'POST', '/api/v1/report-exports', ['report_type' => 'table_cash_flow', 'format' => 'xlsx', 'from_date' => '2026-11-01', 'to_date' => '2026-11-30'])
            ->assertCreated()->json('data.report_export.id');
        app(TenantContext::class)->set($company, null, TenantRole::Owner->value);
        $sheet = IOFactory::load(Storage::disk('local')->path(ReportExport::query()->findOrFail($id)->storage_path))->getActiveSheet()->toArray();
        $this->assertSame(['Date', 'Reference', 'Details', 'Money in', 'Money out'], array_slice($sheet[0], 0, 5));
        $this->assertSame('2026-11-02', $sheet[1][0]);
        $this->assertSame('500.00', $sheet[1][4]);
    }
}
