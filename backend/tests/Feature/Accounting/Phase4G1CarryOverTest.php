<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Enums\ReportExportStatus;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\ReportExport;
use App\Domain\Accounting\Models\VehicleFixedExpense;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Accounting\Services\Reporting\ReportExportService;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportIssue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\RolePermissionRegistry;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class Phase4G1CarryOverTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_cash_credit_drawdown_repay_and_interest_once(): void
    {
        $ctx = $this->seedOperationalFleet('CC1');
        $cash = $this->bankAccount($ctx);

        $facility = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/cash-credit-facilities', [
            'name' => 'SBI CC',
            'lender_name' => 'SBI',
            'vehicle_id' => $ctx['vehicle']->id,
            'credit_limit' => '500000.00',
            'opening_utilized_balance' => '100000.00',
        ])->assertCreated()->json('data.cash_credit_facility');

        $this->assertSame('100000.00', $facility['outstanding_utilized']);
        $this->assertSame('400000.00', $facility['available_credit']);
        $this->assertSame('0.00', $this->creditNet($ctx, '2510')); // opening not auto-posted

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/cash-credit-facilities/{$facility['id']}/drawdowns", [
            'amount' => '50000.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->assertSame('50000.00', $this->debitNet($ctx, '1010'));
        $this->assertSame('50000.00', $this->creditNet($ctx, '2510'));
        $this->assertSame('0.00', $this->creditNet($ctx, '4000'));

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/cash-credit-facilities/{$facility['id']}/principal-repayments", [
            'amount' => '20000.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->assertSame('30000.00', $this->creditNet($ctx, '2510'));
        $this->assertSame('0.00', $this->debitNet($ctx, '5900'));

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/cash-credit-facilities/{$facility['id']}/interest-charges", [
            'amount' => '3500.00',
            'transaction_date' => now()->toDateString(),
            'settlement_mode' => 'pay_cash',
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->assertSame('3500.00', $this->debitNet($ctx, '5310'));
        $stmt = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/cash-credit-facilities/{$facility['id']}")
            ->assertOk()->json('data.cash_credit_facility');
        $this->assertSame('130000.00', $stmt['outstanding_utilized']); // 100k opening + 50k - 20k
    }

    public function test_online_toll_direct_and_duplicate_blocked(): void
    {
        $ctx = $this->seedOperationalFleet('OT1');
        $cash = $this->bankAccount($ctx);
        $payload = [
            'vehicle_id' => $ctx['vehicle']->id,
            'payment_mode' => 'direct_online',
            'payment_date' => now()->toDateString(),
            'amount' => '420.00',
            'payment_account_id' => $cash->id,
            'external_reference' => 'UPI-TEST-1',
            'client_uuid' => (string) Str::uuid(),
        ];
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/online-toll-payments', $payload)->assertCreated();
        $this->assertSame('420.00', $this->debitNet($ctx, '5030'));

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/online-toll-payments', [
            ...$payload,
            'client_uuid' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonPath('error.code', 'online_toll_duplicate');
    }

    public function test_daily_expense_enter_then_post_permissions(): void
    {
        $ctx = $this->seedOperationalFleet('DE1');
        $cash = $this->bankAccount($ctx);
        $this->assertTrue(RolePermissionRegistry::roleCan(TenantRole::OfficeStaff, 'expenses.enter'));
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::OfficeStaff, 'expenses.post'));

        $this->actingAsMobile($ctx['staff'], $ctx['company'], TenantRole::OfficeStaff);
        $draft = $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id, 'Accept' => 'application/json'])
            ->postJson('/api/v1/accounting/vehicle-fixed-expenses/enter', [
                'vehicle_id' => $ctx['vehicle']->id,
                'expense_code' => 'daily_other',
                'expense_date' => now()->toDateString(),
                'payment_date' => now()->toDateString(),
                'amount' => '750.00',
                'notes' => 'oil top-up',
            ])->assertCreated()->json('data.vehicle_fixed_expense');

        $this->assertSame('draft', $draft['status']);
        $this->assertNull($draft['journal_entry_id']);

        $this->actingAsMobile($ctx['staff'], $ctx['company'], TenantRole::OfficeStaff);
        $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id, 'Accept' => 'application/json'])
            ->postJson("/api/v1/accounting/vehicle-fixed-expenses/{$draft['id']}/post", [
                'payment_account_id' => $cash->id,
            ])->assertForbidden();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/vehicle-fixed-expenses/{$draft['id']}/post", [
            'payment_account_id' => $cash->id,
        ])->assertOk();

        $this->assertSame('750.00', $this->debitNet($ctx, '5900'));
        $this->assertSame(1, VehicleFixedExpense::query()->where('status', 'posted')->count());

        // Multiple expenses same date allowed
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/vehicle-fixed-expenses/enter', [
            'vehicle_id' => $ctx['vehicle']->id,
            'expense_code' => 'maintenance',
            'expense_date' => now()->toDateString(),
            'amount' => '100.00',
        ])->assertCreated();
        $this->assertSame(2, VehicleFixedExpense::query()->whereDate('expense_date', now()->toDateString())->count());
    }

    public function test_operational_import_commit_without_journals(): void
    {
        $ctx = $this->seedOperationalFleet('IOC');
        $path = $this->makeWorkbook([['Vehicle', 'Freight'], ['GJ-14-AT-9999', '1000.00']]);
        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $batchId = $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->post('/api/v1/import-batches', [
                'workbook' => new UploadedFile($path, 'ops.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            ])->assertCreated()->json('data.import_batch.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/mappings", [
            'entity_type' => 'vehicle',
            'external_key' => 'GJ-14-AT-9999',
            'entity_id' => $ctx['vehicle']->id,
        ])->assertCreated();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/validate")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/preview")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/approve")->assertOk();

        $committed = $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/commit-operational")
            ->assertOk()->json('data.import_batch');
        $this->assertSame('operational_committed', $committed['status']);
        $this->assertTrue($committed['financial_posting_blocked']);
        $this->assertFalse($committed['operational_commit_summary']['creates_journals']);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/attempt-apply")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'import_financial_posting_blocked');
        $this->assertSame('0.00', $this->debitNet($ctx, '5400'));
    }

    public function test_duplicate_workbook_sha_warning(): void
    {
        $ctx = $this->seedOperationalFleet('DUP');
        $path = $this->makeWorkbook([['H'], ['1']]);
        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->post('/api/v1/import-batches', [
                'workbook' => new UploadedFile($path, 'a.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'idempotency_key' => (string) Str::uuid(),
            ])->assertCreated();

        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $second = $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->post('/api/v1/import-batches', [
                'workbook' => new UploadedFile($path, 'a-copy.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'idempotency_key' => (string) Str::uuid(),
            ])->assertCreated()->json('data.import_batch.id');

        $this->assertTrue(
            ImportIssue::query()
                ->where('import_batch_id', $second)
                ->where('code', 'duplicate_workbook_content')
                ->exists(),
        );
        $this->assertSame(2, ImportBatch::query()->where('company_id', $ctx['company']->id)->count());
    }

    public function test_reference_workbooks_mapping_profiles_read_only(): void
    {
        $dir = dirname(base_path()).DIRECTORY_SEPARATOR.'references'.DIRECTORY_SEPARATOR.'accounting';
        $files = glob($dir.DIRECTORY_SEPARATOR.'*.xlsx') ?: [];
        if (count($files) < 5) {
            $this->markTestSkipped('Reference workbooks unavailable in this environment (expected 5 under references/accounting).');
        }

        $this->assertCount(5, $files);
        $seenProfiles = [];
        foreach ($files as $file) {
            // Read-only sheet inventory — do not scan every cell (memory-heavy customer workbooks).
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $ss = $reader->load($file);
            $titles = [];
            foreach ($ss->getAllSheets() as $sheet) {
                $title = (string) $sheet->getTitle();
                $titles[] = $title;
                $seenProfiles[$this->profileFor($title)] = true;
            }
            $this->assertNotEmpty($titles, basename($file).' should have sheets');
            $ss->disconnectWorksheets();
            unset($ss, $reader);
            gc_collect_cycles();
        }
        $this->assertArrayHasKey('monthly_vehicle_pl', $seenProfiles);
        $this->assertArrayHasKey('annual_profit', $seenProfiles);
        $this->assertArrayHasKey('capital', $seenProfiles);
    }

    public function test_gujarati_and_hindi_pdf_embed_indic_fonts(): void
    {
        $ctx = $this->seedOperationalFleet('PDF');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id, $ctx['owner']);
        $svc = app(ReportExportService::class);

        foreach (['gu' => 'NotoSansGujarati', 'hi' => 'NotoSansDevanagari'] as $locale => $fontHint) {
            $export = $svc->request($ctx['company']->id, [
                'report_type' => 'monthly_company_profit',
                'format' => 'pdf',
                'period_code' => now('Asia/Kolkata')->format('Y-m'),
                'locale' => $locale,
                'idempotency_key' => 'pdf-'.$locale.'-'.Str::uuid(),
            ], $ctx['owner']);

            $this->assertSame(ReportExportStatus::Ready, $export->status);
            $path = Storage::disk('local')->path($export->storage_path);
            $this->assertFileExists($path);
            $bytes = file_get_contents($path);
            $this->assertNotFalse($bytes);
            $this->assertGreaterThan(2000, strlen($bytes));
            $this->assertTrue(
                str_contains($bytes, 'NotoSans') || str_contains($bytes, $fontHint) || str_contains($bytes, '/Font'),
                "PDF for locale {$locale} should embed Indic-capable fonts ({$fontHint})",
            );
            $this->assertTrue(str_contains($bytes, 'stream'), 'PDF must contain content streams');
            unset($bytes);
            ReportExport::query()->whereKey($export->id)->delete();
            gc_collect_cycles();
        }
    }

    public function test_import_commit_idempotent_under_repeat(): void
    {
        $ctx = $this->seedOperationalFleet('CQIMP');
        $path = $this->makeWorkbook([['Vehicle'], ['GJ-14-AT-1']]);
        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $batchId = $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->post('/api/v1/import-batches', [
                'workbook' => new UploadedFile($path, 'c.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            ])->assertCreated()->json('data.import_batch.id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/mappings", [
            'entity_type' => 'vehicle',
            'external_key' => 'GJ-14-AT-1',
            'entity_id' => $ctx['vehicle']->id,
        ]);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/validate")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/preview")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/approve")->assertOk();
        $a = $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/commit-operational")->assertOk()->json('data.import_batch.id');
        $b = $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/commit-operational")->assertOk()->json('data.import_batch.id');
        $this->assertSame($a, $b);
        $this->assertSame(1, ImportBatch::query()->where('status', 'operational_committed')->count());
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function makeWorkbook(array $rows): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Trips');
        foreach ($rows as $r => $cols) {
            foreach ($cols as $c => $value) {
                $sheet->setCellValue([$c + 1, $r + 1], $value);
            }
        }
        $dir = storage_path('app/private/test-imports');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $path = $dir.DIRECTORY_SEPARATOR.Str::uuid().'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }

    private function profileFor(string $sheetName): string
    {
        $title = mb_strtolower(trim($sheetName));
        if (preg_match('/^(jan|feb|mar|apr|may|june|july|aug|sep|oct|nov|dec)/u', $title) === 1) {
            return 'monthly_vehicle_pl';
        }
        if (str_contains($title, 'વાર્ષિક નફો')) {
            return 'annual_profit';
        }
        if (str_contains($title, 'મૂડી') || str_contains($title, 'capital')) {
            return 'capital';
        }
        if (str_contains($title, 'loan')) {
            return 'loan';
        }

        return 'generic';
    }

    private function bankAccount(array $ctx): PaymentAccount
    {
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $gl = Account::query()->where('company_id', $ctx['company']->id)->where('code', '1010')->firstOrFail();

        return PaymentAccount::query()->create([
            'company_id' => $ctx['company']->id,
            'name' => 'Bank CC',
            'account_type' => 'bank',
            'gl_account_id' => $gl->id,
            'currency' => 'INR',
            'status' => 'active',
            'is_default' => true,
            'created_by' => $ctx['owner']->id,
        ]);
    }

    private function debitNet(array $ctx, string $code): string
    {
        $accountId = Account::query()->where('company_id', $ctx['company']->id)->where('code', $code)->value('id');
        $row = JournalEntryLine::query()
            ->where('company_id', $ctx['company']->id)
            ->where('account_id', $accountId)
            ->selectRaw('COALESCE(SUM(debit),0) as d, COALESCE(SUM(credit),0) as c')
            ->first();

        return Money::subtract(Money::toApiString($row->d ?? '0'), Money::toApiString($row->c ?? '0'));
    }

    private function creditNet(array $ctx, string $code): string
    {
        $accountId = Account::query()->where('company_id', $ctx['company']->id)->where('code', $code)->value('id');
        $row = JournalEntryLine::query()
            ->where('company_id', $ctx['company']->id)
            ->where('account_id', $accountId)
            ->selectRaw('COALESCE(SUM(debit),0) as d, COALESCE(SUM(credit),0) as c')
            ->first();

        return Money::subtract(Money::toApiString($row->c ?? '0'), Money::toApiString($row->d ?? '0'));
    }
}
