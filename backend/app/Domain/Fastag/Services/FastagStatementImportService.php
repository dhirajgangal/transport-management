<?php

namespace App\Domain\Fastag\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\FastagAccount;
use App\Domain\Fastag\Enums\FastagReconciliationStatus;
use App\Domain\Fastag\Models\FastagStagedTransaction;
use App\Domain\Fastag\Models\FastagStatementImport;
use App\Domain\Fastag\Models\FastagStatementMappingProfile;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Secure FASTag statement import (XLSX/CSV) — stages only; never auto-journals.
 */
final class FastagStatementImportService
{
    private const MAX_BYTES = 8_000_000;

    private const MAX_ROWS = 20_000;

    public function __construct(
        private readonly FastagTransactionNormalizer $normalizer,
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
        private readonly FastagVehicleMatchService $vehicleMatch,
    ) {}

    /**
     * @return list<FastagStatementImport>
     */
    public function list(int $companyId): array
    {
        return FastagStatementImport::query()
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->all();
    }

    public function show(int $companyId, int $id): FastagStatementImport
    {
        return FastagStatementImport::query()
            ->where('company_id', $companyId)
            ->whereKey($id)
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function upload(int $companyId, UploadedFile $file, User $actor, array $options = []): FastagStatementImport
    {
        $this->entitlements->assertFeature($companyId, 'fastag.statement_import');
        $this->assertSafeUpload($file);
        $bytes = file_get_contents($file->getRealPath());
        if ($bytes === false) {
            throw new AccountingException('Unable to read statement file.', 'fastag_statement_read_failed', 422);
        }
        if ($this->looksLikeFormulaInjection($bytes)) {
            throw new AccountingException('Workbook contains unsafe formula patterns.', 'fastag_statement_unsafe_formula', 422);
        }
        $sha = hash('sha256', $bytes);
        $ext = strtolower($file->getClientOriginalExtension() ?: '');
        $format = in_array($ext, ['csv', 'txt'], true) ? 'csv' : 'xlsx';
        if (! in_array($ext, ['csv', 'txt', 'xlsx', 'xls'], true)) {
            throw new AccountingException('Only XLSX/CSV statements are supported.', 'fastag_statement_format_unsupported', 422);
        }

        return DB::transaction(function () use ($companyId, $file, $actor, $options, $bytes, $sha, $format) {
            $idem = $options['idempotency_key'] ?? null;
            if (is_string($idem) && $idem !== '') {
                $existing = FastagStatementImport::query()
                    ->where('company_id', $companyId)
                    ->where('idempotency_key', $idem)
                    ->lockForUpdate()
                    ->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            $accountId = isset($options['fastag_account_id']) ? (int) $options['fastag_account_id'] : null;
            if ($accountId !== null) {
                if (FastagAccount::query()->where('company_id', $companyId)->whereKey($accountId)->firstOrFail()->status === 'closed') {
                    throw new AccountingException('This FASTag wallet is closed.', 'fastag_account_closed', 422);
                }
            }

            $duplicate = FastagStatementImport::query()
                ->where('company_id', $companyId)
                ->where('content_sha256', $sha)
                ->exists();

            $import = FastagStatementImport::query()->create([
                'company_id' => $companyId,
                'fastag_account_id' => $accountId,
                'fastag_connection_id' => $options['fastag_connection_id'] ?? null,
                'mapping_profile_id' => $options['mapping_profile_id'] ?? null,
                'status' => 'uploaded',
                'original_filename' => $this->sanitizeFilename($file->getClientOriginalName()),
                'safe_filename' => 'statement_'.Str::uuid().'.'.$format,
                'disk' => 'local',
                'storage_path' => '',
                'mime_type' => $file->getMimeType(),
                'byte_size' => strlen($bytes),
                'content_sha256' => $sha,
                'file_format' => $format,
                'idempotency_key' => $idem,
                'duplicate_content' => $duplicate,
                'financial_posting_blocked' => true,
                'requested_by' => $actor->id,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
                'summary' => $duplicate ? ['duplicate_content_sha256' => true] : null,
            ]);

            $relative = sprintf('company_%d/fastag_statements/%s/%s', $companyId, $import->uuid, $import->safe_filename);
            Storage::disk('local')->put($relative, $bytes);
            $import->update(['storage_path' => $relative]);

            $this->audit->log('fastag.statement.uploaded', $actor, $companyId, $import, [
                'sha256' => $sha,
                'format' => $format,
                'duplicate_content' => $duplicate,
            ]);

            return $this->inspect($import->fresh(), $actor);
        });
    }

    public function inspect(FastagStatementImport $import, User $actor): FastagStatementImport
    {
        $path = Storage::disk($import->disk)->path($import->storage_path);
        $headers = [];
        $sample = [];
        try {
            $matrix = $this->readMatrix($path, $import->file_format, 25);
            $headers = $matrix[0] ?? [];
            $sample = array_slice($matrix, 1, 5);
        } catch (\Throwable $e) {
            $import->update([
                'status' => 'failed',
                'issues' => [['code' => 'fastag_statement_parse_failed', 'message' => $e->getMessage()]],
                'issue_count' => 1,
                'updated_by' => $actor->id,
            ]);

            return $import->fresh();
        }

        $import->update([
            'status' => 'inspected',
            'preview' => ['headers' => $headers, 'sample_rows' => $sample],
            'updated_by' => $actor->id,
        ]);

        return $import->fresh();
    }

    /**
     * @param  array<string, mixed>  $columnMapOverride
     */
    public function preview(FastagStatementImport $import, User $actor, ?int $profileId = null, array $columnMapOverride = []): FastagStatementImport
    {
        if ($import->status === 'staged') {
            throw new AccountingException('This statement is already staged.', 'fastag_statement_already_staged', 422);
        }
        $profile = $this->resolveProfile($import->company_id, $profileId ?? $import->mapping_profile_id);
        $custom = $columnMapOverride !== [] ? $columnMapOverride : ($import->preview['column_map'] ?? []);
        $map = $custom !== [] ? $custom : ($profile->column_map ?? []);
        $path = Storage::disk($import->disk)->path($import->storage_path);
        $matrix = $this->readMatrix($path, $import->file_format, self::MAX_ROWS + 1);
        $headers = array_map(fn ($h) => trim((string) $h), $matrix[0] ?? []);
        $resolved = $this->resolveHeaderIndexes($headers, $map);

        $previewRows = [];
        foreach (array_slice($matrix, 1, 10) as $i => $cells) {
            $assoc = $this->rowToAssoc($cells, $resolved);
            $previewRows[] = [
                'row' => $i + 2,
                'mapped' => $assoc,
                'normalized' => $this->normalizer->normalizeRow($assoc, $profile->timezone ?? 'Asia/Kolkata'),
            ];
        }

        $import->update([
            'mapping_profile_id' => $profile->id,
            'status' => 'mapped',
            'preview' => array_merge($import->preview ?? [], [
                'headers' => $headers,
                'resolved_indexes' => $resolved,
                'column_map' => $custom,
                'mapped_sample' => $previewRows,
            ]),
            'updated_by' => $actor->id,
        ]);

        return $import->fresh();
    }

    /** Counts and row problems exactly as staging would find them, keeping nothing. */
    public function dryRun(FastagStatementImport $import, User $actor): FastagStatementImport
    {
        DB::beginTransaction();
        try {
            $result = $this->validateAndStage($import, $actor);
        } finally {
            DB::rollBack();
        }
        $result->setAttribute('status', 'validated');

        return $result;
    }

    public function validateAndStage(FastagStatementImport $import, User $actor): FastagStatementImport
    {
        $alreadyImported = $import->status !== 'staged' && FastagStatementImport::query()
            ->where('company_id', $import->company_id)
            ->where('content_sha256', $import->content_sha256)
            ->where('id', '!=', $import->id)
            ->where('status', 'staged')
            ->exists();
        if ($alreadyImported) {
            throw new AccountingException(
                'Duplicate statement content fingerprint. Retry after review or use a different file.',
                'fastag_statement_duplicate_file',
                422
            );
        }

        $profile = $this->resolveProfile($import->company_id, $import->mapping_profile_id);
        $path = Storage::disk($import->disk)->path($import->storage_path);
        $matrix = $this->readMatrix($path, $import->file_format, self::MAX_ROWS + 1);
        if (count($matrix) > self::MAX_ROWS + 1) {
            throw new AccountingException('Statement exceeds row limit.', 'fastag_statement_too_large', 422);
        }

        $headers = array_map(fn ($h) => trim((string) $h), $matrix[0] ?? []);
        $custom = $import->preview['column_map'] ?? [];
        $resolved = $this->resolveHeaderIndexes($headers, $custom !== [] ? $custom : ($profile->column_map ?? []));
        if (! isset($resolved['transaction_at']) || ! (isset($resolved['amount']) || isset($resolved['debit']) || isset($resolved['credit']))) {
            throw new AccountingException('Map the date and amount columns first.', 'fastag_statement_mapping_incomplete', 422);
        }
        $issues = [];
        $staged = 0;
        $minDate = null;
        $maxDate = null;

        return DB::transaction(function () use ($import, $actor, $profile, $matrix, $resolved, &$issues, &$staged, &$minDate, &$maxDate) {
            $locked = FastagStatementImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['staged'], true)) {
                return $locked;
            }

            foreach (array_slice($matrix, 1) as $i => $cells) {
                $rowNum = $i + 2;
                if ($this->rowEmpty($cells)) {
                    continue;
                }
                $assoc = $this->rowToAssoc($cells, $resolved);
                $norm = $this->normalizer->normalizeRow($assoc, $profile->timezone ?? 'Asia/Kolkata');
                if (($norm['amount'] ?? '0.00') === '0.00' && empty($norm['external_transaction_id'])) {
                    $issues[] = ['row' => $rowNum, 'code' => 'empty_or_zero', 'message' => 'Empty/zero row skipped.'];

                    continue;
                }

                if ($norm['transaction_at'] === null || ($norm['amount'] ?? '0.00') === '0.00') {
                    $issues[] = ['row' => $rowNum, 'code' => $norm['transaction_at'] === null ? 'missing_date' : 'empty_or_zero', 'message' => 'Row has no usable date or amount.'];

                    continue;
                }
                // Without a bank transaction id, the same wallet, time, amount and plaza in another file is the same row.
                if (empty($norm['external_transaction_id']) && $locked->fastag_account_id !== null && FastagStagedTransaction::query()
                    ->where('company_id', $locked->company_id)
                    ->where('fastag_account_id', $locked->fastag_account_id)
                    ->where('statement_import_id', '!=', $locked->id)
                    ->where('amount', $norm['amount'])
                    ->where('transaction_at', $norm['transaction_at'])
                    ->where('plaza_name', $norm['plaza_name'])
                    ->exists()) {
                    $issues[] = ['row' => $rowNum, 'code' => 'duplicate_row', 'message' => 'Already imported from an earlier statement.'];

                    continue;
                }

                $fp = hash('sha256', implode('|', [
                    $locked->company_id,
                    $locked->content_sha256,
                    (string) $rowNum,
                    (string) ($norm['external_transaction_id'] ?? ''),
                    (string) ($norm['amount'] ?? ''),
                    (string) ($norm['transaction_at'] ?? ''),
                ]));

                $vehicle = $this->vehicleMatch->matchRegistration(
                    (int) $locked->company_id,
                    $norm['vehicle_registration_normalized'] ?? null,
                    $locked->fastag_account_id,
                );

                $type = $norm['transaction_type'];
                if (($norm['debit_credit'] ?? null) === 'debit' && $type === 'unknown') {
                    $type = 'toll';
                }
                if (($norm['debit_credit'] ?? null) === 'credit' && $type === 'unknown') {
                    $type = 'recharge';
                }

                $extId = $norm['external_transaction_id'] ?? ('FILE-'.$locked->id.'-R'.$rowNum);
                $providerCode = 'statement';
                $accountRef = $locked->fastag_account_id !== null
                    ? 'acct:'.$locked->fastag_account_id
                    : 'import:'.$locked->id;

                try {
                    FastagStagedTransaction::query()->create([
                        'company_id' => $locked->company_id,
                        'statement_import_id' => $locked->id,
                        'fastag_connection_id' => $locked->fastag_connection_id,
                        'fastag_account_id' => $locked->fastag_account_id,
                        'channel' => 'statement_import',
                        'provider_code' => $providerCode,
                        'provider_account_ref' => $accountRef,
                        'external_transaction_id' => $extId,
                        'external_tag_id' => $norm['external_tag_id'],
                        'vehicle_registration_raw' => $norm['vehicle_registration_raw'],
                        'vehicle_registration_normalized' => $norm['vehicle_registration_normalized'],
                        'matched_vehicle_id' => $vehicle['vehicle_id'],
                        'vehicle_match_status' => $vehicle['status'],
                        'suggested_trip_id' => null,
                        'plaza_id' => $norm['plaza_id'],
                        'plaza_name' => $norm['plaza_name'],
                        'transaction_type' => $type,
                        'amount' => $norm['amount'],
                        'currency' => $norm['currency'],
                        'debit_credit' => $norm['debit_credit'],
                        'transaction_at' => $norm['transaction_at'],
                        'provider_posted_at' => $norm['provider_posted_at'],
                        'accounting_date' => substr((string) $norm['transaction_at'], 0, 10),
                        'original_reference' => $norm['original_reference'],
                        'provider_status' => $norm['provider_status'],
                        'source_evidence_ref' => 'statement://'.$locked->uuid.'/row/'.$rowNum,
                        'source_row' => $rowNum,
                        'worksheet_name' => $locked->file_format === 'csv' ? 'csv' : 'Sheet1',
                        'row_fingerprint' => $fp,
                        'raw_values' => $assoc,
                        'normalized' => $norm,
                        'validation_status' => 'valid',
                        'reconciliation_status' => FastagReconciliationStatus::Unmatched->value,
                        'journal_created' => false,
                    ]);
                    $staged++;
                    $d = substr((string) $norm['transaction_at'], 0, 10);
                    $minDate = $minDate === null || $d < $minDate ? $d : $minDate;
                    $maxDate = $maxDate === null || $d > $maxDate ? $d : $maxDate;
                } catch (\Throwable $e) {
                    $issues[] = [
                        'row' => $rowNum,
                        'code' => $e instanceof UniqueConstraintViolationException ? 'duplicate_row' : 'stage_failed',
                        'message' => $e instanceof UniqueConstraintViolationException ? 'Already imported.' : 'The row could not be staged.',
                    ];
                }
            }

            $overlap = false;
            if ($minDate !== null && $maxDate !== null && $locked->fastag_account_id !== null) {
                $overlap = FastagStatementImport::query()
                    ->where('company_id', $locked->company_id)
                    ->where('fastag_account_id', $locked->fastag_account_id)
                    ->where('id', '!=', $locked->id)
                    ->where('status', 'staged')
                    ->whereNotNull('statement_from')
                    ->whereNotNull('statement_to')
                    ->where('statement_from', '<=', $maxDate)
                    ->where('statement_to', '>=', $minDate)
                    ->exists();
            }

            $locked->update([
                'status' => 'staged',
                'row_count' => max(0, count($matrix) - 1),
                'staged_count' => $staged,
                'issue_count' => count($issues),
                'issues' => $issues,
                'statement_from' => $minDate,
                'statement_to' => $maxDate,
                'overlapping_range' => $overlap,
                'financial_posting_blocked' => true,
                'updated_by' => $actor->id,
                'summary' => [
                    'staged' => $staged,
                    'issues' => count($issues),
                    'overlapping_range' => $overlap,
                    'journals_created' => 0,
                ],
            ]);

            $this->audit->log('fastag.statement.staged', $actor, (int) $locked->company_id, $locked, [
                'staged' => $staged,
                'journals_created' => 0,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @return list<list<string|null>>
     */
    private function readMatrix(string $path, string $format, int $maxRows): array
    {
        if ($format === 'csv') {
            return $this->readCsv($path, $maxRows);
        }

        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $reader->setIncludeCharts(false);
        $spreadsheet = $reader->load($path);
        // Reject external workbook references by only reading cached values (readDataOnly).
        $sheet = $spreadsheet->getSheet(0);
        $rows = [];
        foreach ($sheet->toArray(null, true, true, false) as $row) {
            $rows[] = array_map(fn ($c) => $c === null ? null : (string) $c, $row);
            if (count($rows) >= $maxRows) {
                break;
            }
        }
        $spreadsheet->disconnectWorksheets();

        return $rows;
    }

    /**
     * @return list<list<string|null>>
     */
    private function readCsv(string $path, int $maxRows): array
    {
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            throw new AccountingException('Unable to open CSV.', 'fastag_statement_csv_open_failed', 422);
        }
        $rows = [];
        while (($data = fgetcsv($fh)) !== false) {
            $rows[] = array_map(fn ($c) => $c === null ? null : (string) $c, $data);
            if (count($rows) >= $maxRows) {
                break;
            }
        }
        fclose($fh);

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $map
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    private function resolveHeaderIndexes(array $headers, array $map): array
    {
        $lower = [];
        foreach ($headers as $i => $h) {
            $lower[mb_strtolower(trim((string) $h))] = $i;
        }
        $out = [];
        foreach ($map as $field => $aliases) {
            $list = is_array($aliases) ? $aliases : [$aliases];
            foreach ($list as $alias) {
                $key = mb_strtolower(trim((string) $alias));
                if (isset($lower[$key])) {
                    $out[$field] = $lower[$key];
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<string|null>  $cells
     * @param  array<string, int>  $resolved
     * @return array<string, mixed>
     */
    private function rowToAssoc(array $cells, array $resolved): array
    {
        $assoc = [];
        foreach ($resolved as $field => $idx) {
            $assoc[$field] = $cells[$idx] ?? null;
        }

        return $assoc;
    }

    /**
     * @param  list<string|null>  $cells
     */
    private function rowEmpty(array $cells): bool
    {
        foreach ($cells as $c) {
            if ($c !== null && trim((string) $c) !== '') {
                return false;
            }
        }

        return true;
    }

    private function resolveProfile(int $companyId, ?int $profileId): FastagStatementMappingProfile
    {
        if ($profileId !== null) {
            $p = FastagStatementMappingProfile::query()
                ->where(function ($q) use ($companyId) {
                    $q->whereNull('company_id')->orWhere('company_id', $companyId);
                })
                ->whereKey($profileId)
                ->first();
            if ($p !== null) {
                return $p;
            }
        }

        return FastagStatementMappingProfile::query()
            ->whereNull('company_id')
            ->where('code', 'generic_v1')
            ->where('is_active', true)
            ->orderByDesc('version')
            ->firstOrFail();
    }

    private function assertSafeUpload(UploadedFile $file): void
    {
        if (! $file->isValid()) {
            throw new AccountingException('Invalid upload.', 'fastag_statement_invalid_upload', 422);
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw new AccountingException('Statement file too large.', 'fastag_statement_too_large', 422);
        }
    }

    private function looksLikeFormulaInjection(string $bytes): bool
    {
        // Lightweight guard: leading =+@- in CSV cells is handled at parse; reject DDE-like patterns.
        return (bool) preg_match('/(?:^|[\r\n,;"])\s*(?:=|@|\+|-).*?(?:CMD|POWER|IMPORTXML|WEBSERVICE)/i', $bytes);
    }

    private function sanitizeFilename(string $name): string
    {
        $base = basename(str_replace(["\0", '..'], '', $name));

        return substr($base, 0, 200) ?: 'statement.bin';
    }
}
