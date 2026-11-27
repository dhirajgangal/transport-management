<?php

namespace Tests\Feature\Imports;

use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportIssue;
use App\Domain\Imports\Models\ImportRow;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\RolePermissionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class Phase4GExcelImportTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_upload_parse_validate_preview_and_apply_blocked(): void
    {
        $ctx = $this->seedOperationalFleet('4G1');
        $path = $this->makeSyntheticWorkbook([
            ['Vehicle', 'Freight', 'Date'],
            ['GJ-14-AT-9999', '15000.00', '2026-11-01'],
            ['GJ-14-AT-9999', '', '25-03-256'],
            ['', '0.00', '2026-11-02'],
        ]);

        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $upload = $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->post('/api/v1/import-batches', [
                'workbook' => new UploadedFile($path, 'synthetic.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'source_label' => 'synthetic-fixture',
                'idempotency_key' => (string) Str::uuid(),
            ]);

        $upload->assertCreated();
        $batchId = $upload->json('data.import_batch.id');
        $this->assertNotNull($batchId);
        $this->assertSame('parsed', $upload->json('data.import_batch.status'));
        $this->assertTrue($upload->json('data.import_batch.financial_posting_blocked'));

        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/validate")
            ->assertOk();

        $issues = ImportIssue::query()->where('import_batch_id', $batchId)->get();
        $this->assertTrue($issues->contains(fn ($i) => $i->code === 'invalid_date_quarantined'));
        $this->assertTrue($issues->contains(fn ($i) => $i->code === 'vehicle_identity_unmapped'));

        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/mappings", [
            'entity_type' => 'vehicle',
            'external_key' => 'GJ-14-AT-9999',
            'entity_id' => $ctx['vehicle']->id,
            'do_not_merge' => true,
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/validate")->assertOk();
        $this->assertFalse(
            ImportIssue::query()
                ->where('import_batch_id', $batchId)
                ->where('code', 'vehicle_identity_unmapped')
                ->exists(),
        );

        $preview = $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/preview")
            ->assertOk()
            ->json('data.import_batch');
        $this->assertSame('previewed', $preview['status']);
        $this->assertTrue($preview['posting_plan']['journal_posting_blocked']);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/approve")
            ->assertOk()
            ->assertJsonPath('data.import_batch.status', 'approved');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/import-batches/{$batchId}/attempt-apply")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'import_financial_posting_blocked');

        $this->assertGreaterThan(0, ImportRow::query()->where('import_batch_id', $batchId)->count());
        $zeroRow = ImportRow::query()
            ->where('import_batch_id', $batchId)
            ->where('is_blank', false)
            ->get()
            ->first(fn (ImportRow $r) => ($r->raw_values['Freight'] ?? null) === '0'
                || ($r->raw_values['Freight'] ?? null) === '0.0'
                || ($r->raw_values['Freight'] ?? null) === '0.00');
        $this->assertNotNull($zeroRow);
    }

    public function test_driver_denied_and_staff_cannot_approve(): void
    {
        $ctx = $this->seedOperationalFleet('4G2');
        $path = $this->makeSyntheticWorkbook([
            ['A'],
            ['1'],
        ]);

        $this->actingAsMobile($ctx['driverUser'], $ctx['company'], TenantRole::Driver);
        $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->post('/api/v1/import-batches', [
                'workbook' => new UploadedFile($path, 'x.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            ])
            ->assertForbidden();

        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::Driver, 'import.preview'));
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::OfficeStaff, 'import.approve_post'));
        $this->assertTrue(RolePermissionRegistry::roleCan(TenantRole::OfficeStaff, 'import.preview'));
    }

    public function test_idempotent_upload(): void
    {
        $ctx = $this->seedOperationalFleet('4G3');
        $path = $this->makeSyntheticWorkbook([['H'], ['v']]);
        $key = (string) Str::uuid();

        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $a = $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->post('/api/v1/import-batches', [
                'workbook' => new UploadedFile($path, 'a.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'idempotency_key' => $key,
            ])->assertCreated()->json('data.import_batch.id');

        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $b = $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->post('/api/v1/import-batches', [
                'workbook' => new UploadedFile($path, 'a.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'idempotency_key' => $key,
            ])->assertCreated()->json('data.import_batch.id');

        $this->assertSame($a, $b);
        $this->assertSame(1, ImportBatch::query()->where('company_id', $ctx['company']->id)->count());
    }

    public function test_cross_tenant_batch_hidden(): void
    {
        $a = $this->seedOperationalFleet('4GA');
        $b = $this->seedOperationalFleet('4GB');
        $path = $this->makeSyntheticWorkbook([['H'], ['1']]);
        $this->actingAsMobile($a['owner'], $a['company'], TenantRole::Owner);
        $id = $this->withHeaders(['X-Company-Id' => (string) $a['company']->id])
            ->post('/api/v1/import-batches', [
                'workbook' => new UploadedFile($path, 't.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            ])->assertCreated()->json('data.import_batch.id');

        $this->asOwnerJson($b, 'GET', "/api/v1/import-batches/{$id}")->assertNotFound();
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function makeSyntheticWorkbook(array $rows): string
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
}
