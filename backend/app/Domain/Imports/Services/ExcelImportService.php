<?php

namespace App\Domain\Imports\Services;

use App\Domain\Imports\Enums\ImportBatchStatus;
use App\Domain\Imports\Exceptions\ImportException;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportCell;
use App\Domain\Imports\Models\ImportIssue;
use App\Domain\Imports\Models\ImportMapping;
use App\Domain\Imports\Models\ImportPostingPlan;
use App\Domain\Imports\Models\ImportRow;
use App\Domain\Imports\Models\ImportSheet;
use App\Domain\Imports\Models\ImportWorkbook;
use App\Domain\Shared\Support\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Phase 4G Excel import — staging, validation, dry-run only.
 * Never posts financial journals from unvalidated Excel rows.
 */
final class ExcelImportService
{
    private const MAX_BYTES = 15_000_000;

    private const ALLOWED_MIME = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-excel',
        'application/octet-stream',
    ];

    /**
     * @return list<ImportBatch>
     */
    public function list(int $companyId): array
    {
        return ImportBatch::query()
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->all();
    }

    public function upload(
        int $companyId,
        UploadedFile $file,
        User $actor,
        ?string $sourceLabel = null,
        ?string $idempotencyKey = null,
    ): ImportBatch {
        $this->assertSafeUpload($file);
        $bytes = file_get_contents($file->getRealPath());
        if ($bytes === false) {
            throw new ImportException('Unable to read uploaded workbook.', 'import_read_failed', 422);
        }
        $sha = hash('sha256', $bytes);

        return DB::transaction(function () use ($companyId, $file, $actor, $sourceLabel, $idempotencyKey, $bytes, $sha) {
            if (is_string($idempotencyKey) && $idempotencyKey !== '') {
                $existing = ImportBatch::query()
                    ->where('company_id', $companyId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();
                if ($existing !== null) {
                    return $existing->load(['workbooks', 'sheets', 'issues']);
                }
            }

            $duplicateSha = ImportBatch::query()
                ->where('company_id', $companyId)
                ->where('content_sha256', $sha)
                ->exists();

            $batch = ImportBatch::query()->create([
                'company_id' => $companyId,
                'status' => ImportBatchStatus::Uploaded,
                'source_label' => $sourceLabel,
                'idempotency_key' => $idempotencyKey,
                'content_sha256' => $sha,
                'financial_posting_blocked' => true,
                'financial_posting_block_code' => 'import_financial_posting_blocked',
                'summary' => $duplicateSha ? ['duplicate_content_sha256' => true] : null,
                'requested_by' => $actor->id,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $safe = sprintf('batch_%s.xlsx', $batch->uuid);
            $relative = sprintf('company_%d/imports/%s/%s', $companyId, $batch->uuid, $safe);
            Storage::disk('local')->put($relative, $bytes);

            ImportWorkbook::query()->create([
                'company_id' => $companyId,
                'import_batch_id' => $batch->id,
                'original_filename' => $this->sanitizeFilename($file->getClientOriginalName()),
                'safe_filename' => $safe,
                'disk' => 'local',
                'storage_path' => $relative,
                'mime_type' => $file->getMimeType(),
                'byte_size' => strlen($bytes),
                'content_sha256' => $sha,
            ]);

            return $this->parse($batch->fresh(['workbooks']), $actor);
        });
    }

    public function parse(ImportBatch $batch, User $actor): ImportBatch
    {
        return DB::transaction(function () use ($batch, $actor) {
            $locked = ImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $workbook = ImportWorkbook::query()
                ->where('import_batch_id', $locked->id)
                ->orderBy('id')
                ->firstOrFail();
            $path = Storage::disk($workbook->disk)->path($workbook->storage_path);

            $locked->forceFill([
                'status' => ImportBatchStatus::Parsing,
                'updated_by' => $actor->id,
            ])->save();

            ImportSheet::query()->where('import_batch_id', $locked->id)->delete();
            ImportRow::query()->where('import_batch_id', $locked->id)->delete();
            ImportCell::query()->where('import_batch_id', $locked->id)->delete();
            ImportIssue::query()->where('import_batch_id', $locked->id)->delete();

            $spreadsheet = IOFactory::load($path);
            $sheetNames = [];
            $totalRows = 0;

            foreach ($spreadsheet->getAllSheets() as $index => $worksheet) {
                $title = (string) $worksheet->getTitle();
                $sheetNames[] = $title;
                $highestRow = (int) $worksheet->getHighestDataRow();
                $highestCol = Coordinate::columnIndexFromString($worksheet->getHighestDataColumn());

                $headers = [];
                for ($col = 1; $col <= min($highestCol, 40); $col++) {
                    $headers[] = $this->cellString($worksheet->getCell(Coordinate::stringFromColumnIndex($col).'1')->getCalculatedValue());
                }

                $profile = $this->detectProfile($title, $headers);
                $sheet = ImportSheet::query()->create([
                    'company_id' => $locked->company_id,
                    'import_batch_id' => $locked->id,
                    'import_workbook_id' => $workbook->id,
                    'sheet_index' => $index,
                    'sheet_name' => $title,
                    'detected_profile' => $profile,
                    'header_row' => 1,
                    'headers' => $headers,
                    'row_count' => max(0, $highestRow - 1),
                    'status' => 'parsed',
                ]);

                for ($rowNum = 2; $rowNum <= min($highestRow, 500); $rowNum++) {
                    $raw = [];
                    $pendingCells = [];
                    $blank = true;
                    for ($col = 1; $col <= min($highestCol, 40); $col++) {
                        $coord = Coordinate::stringFromColumnIndex($col).$rowNum;
                        $cell = $worksheet->getCell($coord);
                        $rawValue = $cell->getValue();
                        $cached = null;
                        $formula = null;
                        if (is_string($rawValue) && str_starts_with($rawValue, '=')) {
                            $formula = $rawValue;
                            try {
                                $cached = $this->cellString($cell->getCalculatedValue());
                            } catch (\Throwable) {
                                $cached = null;
                            }
                        }
                        $display = $this->cellString($rawValue);
                        if ($display !== '' || $formula !== null) {
                            $blank = false;
                        }
                        $headerKey = $headers[$col - 1] ?? null;
                        $key = is_string($headerKey) && $headerKey !== '' ? $headerKey : Coordinate::stringFromColumnIndex($col);
                        $raw[$key] = $cached ?? $display;

                        if ($formula !== null || ($display !== '' && $col <= 12)) {
                            $pendingCells[] = [
                                'column_letter' => Coordinate::stringFromColumnIndex($col),
                                'column_index' => $col,
                                'header_key' => is_string($headerKey) ? $headerKey : null,
                                'raw_value' => $display !== '' ? $display : null,
                                'formula' => $formula,
                                'cached_value' => $cached,
                                'formula_cached_mismatch' => false,
                                'is_blank' => $display === '' && $formula === null,
                                'is_zero' => $display === '0' || $display === '0.00',
                            ];
                        }
                    }

                    $fingerprint = hash('sha256', $locked->id.'|'.$sheet->id.'|'.$rowNum.'|'.json_encode($raw));
                    $row = ImportRow::query()->create([
                        'company_id' => $locked->company_id,
                        'import_batch_id' => $locked->id,
                        'import_sheet_id' => $sheet->id,
                        'row_number' => $rowNum,
                        'fingerprint' => $fingerprint,
                        'row_type' => $profile,
                        'status' => $blank ? 'blank' : 'raw',
                        'raw_values' => $raw,
                        'normalized_values' => $this->normalizeRow($raw, $profile),
                        'is_blank' => $blank,
                    ]);

                    foreach ($pendingCells as $cellData) {
                        ImportCell::query()->create([
                            'company_id' => $locked->company_id,
                            'import_batch_id' => $locked->id,
                            'import_row_id' => $row->id,
                            ...$cellData,
                        ]);
                    }

                    if (! $blank) {
                        $totalRows++;
                        $this->collectRowIssues($locked, $sheet, $row);
                    }
                }
            }

            $spreadsheet->disconnectWorksheets();

            $workbook->forceFill(['sheet_names' => $sheetNames])->save();
            $issueCount = ImportIssue::query()->where('import_batch_id', $locked->id)->count();

            $summary = array_merge($locked->summary ?? [], [
                'sheet_names' => $sheetNames,
                'profiles' => ImportSheet::query()->where('import_batch_id', $locked->id)->pluck('detected_profile', 'sheet_name'),
            ]);
            if (! empty($summary['duplicate_content_sha256'])) {
                ImportIssue::query()->create([
                    'company_id' => $locked->company_id,
                    'import_batch_id' => $locked->id,
                    'severity' => 'warning',
                    'code' => 'duplicate_workbook_content',
                    'message' => 'Identical workbook content already imported for this company (SHA-256 match). Review revised vs duplicate file.',
                ]);
                $issueCount++;
            }

            $locked->forceFill([
                'status' => ImportBatchStatus::Parsed,
                'sheet_count' => count($sheetNames),
                'row_count' => $totalRows,
                'issue_count' => $issueCount,
                'parsed_at' => now(),
                'updated_by' => $actor->id,
                'summary' => $summary,
            ])->save();

            return $locked->fresh(['workbooks', 'sheets', 'issues']);
        });
    }

    public function validate(ImportBatch $batch, User $actor): ImportBatch
    {
        return DB::transaction(function () use ($batch, $actor) {
            $locked = ImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'status' => ImportBatchStatus::Validating,
                'updated_by' => $actor->id,
            ])->save();

            ImportIssue::query()
                ->where('import_batch_id', $locked->id)
                ->where('code', 'vehicle_identity_unmapped')
                ->delete();

            $unresolvedVehicles = ImportRow::query()
                ->where('import_batch_id', $locked->id)
                ->where('is_blank', false)
                ->get()
                ->filter(function (ImportRow $row): bool {
                    $vals = $row->normalized_values ?? [];

                    return isset($vals['vehicle_registration']) && $vals['vehicle_registration'] !== '';
                });

            foreach ($unresolvedVehicles as $row) {
                $reg = (string) ($row->normalized_values['vehicle_registration'] ?? '');
                $map = ImportMapping::query()
                    ->where('import_batch_id', $locked->id)
                    ->where('entity_type', 'vehicle')
                    ->where('external_key', $this->normalizeRegistration($reg))
                    ->first();
                if ($map === null || $map->entity_id === null) {
                    ImportIssue::query()->create([
                        'company_id' => $locked->company_id,
                        'import_batch_id' => $locked->id,
                        'import_row_id' => $row->id,
                        'import_sheet_id' => $row->import_sheet_id,
                        'code' => 'vehicle_identity_unmapped',
                        'severity' => 'blocker',
                        'message' => "Vehicle identity '{$reg}' requires explicit mapping (ADR-030).",
                        'meta' => ['registration' => $reg],
                    ]);
                }
            }

            ImportIssue::query()->firstOrCreate(
                [
                    'company_id' => $locked->company_id,
                    'import_batch_id' => $locked->id,
                    'code' => 'financial_journal_posting_blocked',
                ],
                [
                    'severity' => 'info',
                    'message' => 'Import never posts financial journals without separate CA approval workflow.',
                ],
            );

            $issueCount = ImportIssue::query()->where('import_batch_id', $locked->id)->count();
            $locked->forceFill([
                'status' => ImportBatchStatus::Validated,
                'issue_count' => $issueCount,
                'validated_at' => now(),
                'updated_by' => $actor->id,
            ])->save();

            return $locked->fresh(['issues', 'mappings', 'sheets']);
        });
    }

    public function preview(ImportBatch $batch, User $actor): ImportBatch
    {
        return DB::transaction(function () use ($batch, $actor) {
            $locked = ImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [
                ImportBatchStatus::Validated,
                ImportBatchStatus::Previewed,
                ImportBatchStatus::Approved,
            ], true)) {
                $this->validate($locked, $actor);
                $locked = ImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            }

            $nonBlank = ImportRow::query()
                ->where('import_batch_id', $locked->id)
                ->where('is_blank', false)
                ->count();
            $blockers = ImportIssue::query()
                ->where('import_batch_id', $locked->id)
                ->where('severity', 'blocker')
                ->count();

            $plan = [
                'mode' => 'dry_run',
                'creates_journals' => false,
                'journal_posting_blocked' => true,
                'journal_posting_block_code' => 'import_financial_posting_blocked',
                'proposed_actions' => [
                    ['type' => 'stage_only', 'count' => $nonBlank],
                    ['type' => 'require_vehicle_mappings', 'blocker_count' => $blockers],
                ],
                'notes' => [
                    'No journals will be created from this import batch.',
                    'Customer production workbooks require explicit human approval before any apply.',
                    'Blank vs zero distinctions are preserved in staging cells/rows.',
                ],
            ];

            ImportPostingPlan::query()->create([
                'company_id' => $locked->company_id,
                'import_batch_id' => $locked->id,
                'status' => 'draft',
                'plan_payload' => $plan,
                'creates_journals' => false,
                'journal_posting_blocked' => true,
                'journal_posting_block_code' => 'import_financial_posting_blocked',
                'created_by' => $actor->id,
            ]);

            $locked->forceFill([
                'status' => ImportBatchStatus::Previewed,
                'previewed_at' => now(),
                'summary' => array_merge($locked->summary ?? [], ['preview' => $plan]),
                'updated_by' => $actor->id,
            ])->save();

            return $locked->fresh(['issues', 'mappings', 'postingPlan']);
        });
    }

    /**
     * @param  array{entity_type: string, external_key: string, entity_id?: int|null, external_display?: string|null, do_not_merge?: bool}  $data
     */
    public function upsertMapping(ImportBatch $batch, array $data, User $actor): ImportMapping
    {
        $key = $data['entity_type'] === 'vehicle'
            ? $this->normalizeRegistration($data['external_key'])
            : trim($data['external_key']);

        return ImportMapping::query()->updateOrCreate(
            [
                'company_id' => $batch->company_id,
                'import_batch_id' => $batch->id,
                'entity_type' => $data['entity_type'],
                'external_key' => $key,
            ],
            [
                'external_display' => $data['external_display'] ?? $data['external_key'],
                'entity_id' => $data['entity_id'] ?? null,
                'status' => ($data['entity_id'] ?? null) ? 'mapped' : 'unresolved',
                'do_not_merge' => (bool) ($data['do_not_merge'] ?? false),
                'mapped_by' => $actor->id,
            ],
        );
    }

    public function approve(ImportBatch $batch, User $actor): ImportBatch
    {
        return DB::transaction(function () use ($batch, $actor) {
            $locked = ImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ImportBatchStatus::Previewed && $locked->status !== ImportBatchStatus::Approved) {
                throw new ImportException('Preview the import batch before approval.', 'import_not_previewed', 422);
            }

            $blockers = ImportIssue::query()
                ->where('import_batch_id', $locked->id)
                ->where('severity', 'blocker')
                ->count();
            if ($blockers > 0) {
                throw new ImportException('Resolve blocker issues before approval.', 'import_has_blockers', 422);
            }

            $locked->forceFill([
                'status' => ImportBatchStatus::Approved,
                'approved_at' => now(),
                'approved_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            ImportPostingPlan::query()
                ->where('import_batch_id', $locked->id)
                ->latest('id')
                ->limit(1)
                ->update([
                    'status' => 'approved',
                    'approved_at' => now(),
                    'approved_by' => $actor->id,
                ]);

            return $locked->fresh(['postingPlan', 'issues']);
        });
    }

    /**
     * Controlled operational-only commit: records mapping outcomes / operational summary.
     * Never posts journals or opening balances.
     */
    public function commitOperational(ImportBatch $batch, User $actor): ImportBatch
    {
        return DB::transaction(function () use ($batch, $actor) {
            $locked = ImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === ImportBatchStatus::OperationalCommitted) {
                return $locked->fresh(['mappings', 'issues', 'postingPlan']);
            }
            if ($locked->status !== ImportBatchStatus::Approved) {
                throw new ImportException('Approve the import batch before operational commit.', 'import_not_approved', 422);
            }

            $blockers = ImportIssue::query()
                ->where('import_batch_id', $locked->id)
                ->where('severity', 'blocker')
                ->count();
            if ($blockers > 0) {
                throw new ImportException('Resolve blocker issues before operational commit.', 'import_has_blockers', 422);
            }

            $mappedVehicles = ImportMapping::query()
                ->where('import_batch_id', $locked->id)
                ->where('entity_type', 'vehicle')
                ->whereNotNull('entity_id')
                ->count();
            $rowCount = ImportRow::query()
                ->where('import_batch_id', $locked->id)
                ->where('is_blank', false)
                ->count();

            $summary = [
                'mode' => 'operational_only',
                'creates_journals' => false,
                'journal_posting_blocked' => true,
                'journal_posting_block_code' => 'import_financial_posting_blocked',
                'mapped_vehicles' => $mappedVehicles,
                'non_blank_rows' => $rowCount,
                'opening_balances_posted' => false,
                'notes' => [
                    'Operational commit does not create financial journals.',
                    'Historical opening balance posting remains blocked.',
                    'Customer production workbooks require separate human approval.',
                ],
            ];

            $locked->forceFill([
                'status' => ImportBatchStatus::OperationalCommitted,
                'operational_committed_at' => now(),
                'operational_committed_by' => $actor->id,
                'operational_commit_summary' => $summary,
                'financial_posting_blocked' => true,
                'financial_posting_block_code' => 'import_financial_posting_blocked',
                'summary' => array_merge($locked->summary ?? [], ['operational_commit' => $summary]),
                'updated_by' => $actor->id,
            ])->save();

            return $locked->fresh(['mappings', 'issues', 'postingPlan']);
        });
    }

    /**
     * Apply is intentionally blocked for financial journals in Phase 4G/4G.1.
     */
    public function attemptApply(ImportBatch $batch, User $actor): void
    {
        DB::transaction(function () use ($batch, $actor): void {
            $locked = ImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'status' => ImportBatchStatus::ApplyBlocked,
                'financial_posting_blocked' => true,
                'financial_posting_block_code' => 'import_financial_posting_blocked',
                'updated_by' => $actor->id,
            ])->save();
        });

        throw new ImportException(
            'Applying import to create financial journals is blocked. Staging and dry-run only in Phase 4G.',
            'import_financial_posting_blocked',
            422,
        );
    }

    private function assertSafeUpload(UploadedFile $file): void
    {
        if ($file->getSize() !== false && $file->getSize() > self::MAX_BYTES) {
            throw new ImportException('Workbook exceeds maximum size.', 'import_file_too_large', 422);
        }
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($ext, ['xlsx', 'xls'], true)) {
            throw new ImportException('Only .xlsx/.xls workbooks are accepted.', 'import_invalid_type', 422);
        }
        $mime = (string) $file->getMimeType();
        if ($mime !== '' && ! in_array($mime, self::ALLOWED_MIME, true)) {
            throw new ImportException('Unsupported workbook MIME type.', 'import_invalid_mime', 422);
        }
    }

    private function sanitizeFilename(string $name): string
    {
        $base = basename(str_replace(["\0", '/', '\\'], '', $name));
        $base = preg_replace('/[^A-Za-z0-9._\\- ()\\x{0A80}-\\x{0AFF}]/u', '_', $base) ?? 'workbook.xlsx';

        return Str::limit($base, 180, '');
    }

    /**
     * @param  list<string|null>  $headers
     */
    private function detectProfile(string $sheetName, array $headers): string
    {
        $title = mb_strtolower(trim($sheetName));
        $hay = $title.' '.mb_strtolower(implode(' ', array_map(fn ($h) => (string) $h, $headers)));

        // Workbook-specific monthly trip/P&L sheets (MON-YY / Gujarati month labels).
        if (preg_match('/^(jan|feb|mar|apr|may|june|july|aug|sep|oct|nov|dec)[a-z]*[-\s]?\d{2}/u', $title) === 1
            || preg_match('/^(january|february|march|april|may|june|july|august|september|october|november|december)/u', $title) === 1) {
            return 'monthly_vehicle_pl';
        }
        if (str_contains($hay, 'વાર્ષિક નફો') || str_contains($hay, 'annual profit')) {
            return 'annual_profit';
        }
        if (str_contains($hay, 'નફાની વહેચણી') || str_contains($hay, 'share percentage') || str_contains($hay, 'distribution')) {
            return 'profit_distribution';
        }
        if (str_contains($hay, 'મૂડી') || str_contains($hay, 'capital')) {
            return 'capital';
        }
        if (str_contains($hay, 'driver detail') || str_contains($hay, 'પગાર') || str_contains($hay, 'salary')) {
            return 'salary';
        }
        if (str_contains($hay, 'diesel') || str_contains($hay, 'ડીઝલ')) {
            return 'diesel';
        }
        if (str_contains($hay, 'emi') || str_contains($hay, 'loan')) {
            return 'loan';
        }
        if (str_contains($hay, 'fastag') || str_contains($hay, 'toll') || str_contains($hay, 'ટોલ') || str_contains($hay, 'ભાડું-ટોલ')) {
            return 'fastag_toll';
        }
        if (str_contains($hay, 'freight') || str_contains($hay, 'ભાડું') || str_contains($hay, 'trip')) {
            return 'trip_freight';
        }

        return 'generic';
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalizeRow(array $raw, string $profile): array
    {
        $out = [];
        foreach ($raw as $key => $value) {
            $k = mb_strtolower(trim((string) $key));
            $v = is_string($value) ? trim($value) : $value;
            if ($v === null || $v === '') {
                $out[$k] = null; // missing ≠ zero

                continue;
            }
            if (str_contains($k, 'vehicle') || str_contains($k, 'reg') || str_contains($k, 'gj')) {
                $out['vehicle_registration'] = (string) $v;
            }
            if (str_contains($k, 'freight') || str_contains($k, 'ભાડું')) {
                $out['freight_amount'] = $this->normalizeMoney((string) $v);
            }
            if (str_contains($k, 'date')) {
                $out['date'] = $this->normalizeDate((string) $v);
            }
            $out[$k] = $v;
        }
        $out['_profile'] = $profile;

        return $out;
    }

    private function normalizeMoney(string $value): ?string
    {
        $clean = preg_replace('/[^0-9.\\-]/', '', $value) ?? '';
        if ($clean === '' || $clean === '-' || $clean === '.') {
            return null;
        }
        try {
            return Money::toApiString($clean);
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeDate(string $value): ?string
    {
        if (is_numeric($value)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }
        // Quarantine known-bad patterns like 25-03-256
        if (preg_match('/^\d{1,2}-\d{1,2}-\d{2,4}$/', $value) === 1) {
            $parts = explode('-', $value);
            $year = (int) end($parts);
            if ($year < 1990 || $year > 2100) {
                return null;
            }
        }
        try {
            return CarbonImmutable::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeRegistration(string $value): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9]/i', '', $value) ?? '');
    }

    private function collectRowIssues(ImportBatch $batch, ImportSheet $sheet, ImportRow $row): void
    {
        $norm = is_array($row->normalized_values) ? $row->normalized_values : [];
        $raw = is_array($row->raw_values) ? $row->raw_values : [];
        foreach ($raw as $key => $value) {
            if (! is_string($value)) {
                continue;
            }
            if (preg_match('/^\d{1,2}-\d{1,2}-256$/', $value) === 1
                || preg_match('/^\d{1,2}-\d{1,2}-15$/', $value) === 1) {
                ImportIssue::query()->create([
                    'company_id' => $batch->company_id,
                    'import_batch_id' => $batch->id,
                    'import_sheet_id' => $sheet->id,
                    'import_row_id' => $row->id,
                    'severity' => 'warning',
                    'code' => 'invalid_date_quarantined',
                    'message' => "Invalid date '{$value}' quarantined.",
                    'meta' => ['column' => $key, 'value' => $value],
                ]);
            }
        }
        if (array_key_exists('freight_amount', $norm) && $norm['freight_amount'] === null
            && collect($raw)->contains(fn ($v) => $v === '0' || $v === 0)) {
            // zero retained as zero elsewhere; blank already null
        }
    }

    private function cellString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value) || is_int($value)) {
            return (string) $value;
        }

        return trim((string) $value);
    }
}
