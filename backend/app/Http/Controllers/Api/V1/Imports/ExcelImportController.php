<?php

namespace App\Http\Controllers\Api\V1\Imports;

use App\Domain\Imports\Exceptions\ImportException;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportIssue;
use App\Domain\Imports\Models\ImportMapping;
use App\Domain\Imports\Models\ImportSheet;
use App\Domain\Imports\Services\ExcelImportService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExcelImportController extends Controller
{
    public function __construct(
        private readonly ExcelImportService $imports,
        private readonly TenantContext $tenant,
        private readonly OperationalAccess $ops,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($deny = $this->denyPreview($request)) {
            return $deny;
        }

        $rows = collect($this->imports->list((int) $this->tenant->companyId()))
            ->map(fn (ImportBatch $b) => $this->batchPayload($b));

        return ApiResponse::success(['import_batches' => $rows]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($deny = $this->denyPreview($request)) {
            return $deny;
        }

        $data = $request->validate([
            'workbook' => ['required', 'file', 'max:15360'],
            'source_label' => ['nullable', 'string', 'max:191'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $batch = $this->imports->upload(
                (int) $this->tenant->companyId(),
                $request->file('workbook'),
                $request->user(),
                $data['source_label'] ?? null,
                $data['idempotency_key'] ?? null,
            );
        } catch (ImportException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['import_batch' => $this->batchPayload($batch->load(['sheets', 'issues']))], status: 201);
    }

    public function show(Request $request, int $importBatch): JsonResponse
    {
        if ($deny = $this->denyPreview($request)) {
            return $deny;
        }

        $batch = $this->findBatch($importBatch)->load(['sheets', 'issues', 'mappings', 'workbooks', 'postingPlan']);

        return ApiResponse::success(['import_batch' => $this->batchPayload($batch, detailed: true)]);
    }

    public function validateBatch(Request $request, int $importBatch): JsonResponse
    {
        if ($deny = $this->denyPreview($request)) {
            return $deny;
        }

        try {
            $batch = $this->imports->validate($this->findBatch($importBatch), $request->user());
        } catch (ImportException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['import_batch' => $this->batchPayload($batch, detailed: true)]);
    }

    public function preview(Request $request, int $importBatch): JsonResponse
    {
        if ($deny = $this->denyPreview($request)) {
            return $deny;
        }

        try {
            $batch = $this->imports->preview($this->findBatch($importBatch), $request->user());
        } catch (ImportException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['import_batch' => $this->batchPayload($batch, detailed: true)]);
    }

    public function storeMapping(Request $request, int $importBatch): JsonResponse
    {
        if ($deny = $this->denyPreview($request)) {
            return $deny;
        }

        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:64'],
            'external_key' => ['required', 'string', 'max:191'],
            'external_display' => ['nullable', 'string', 'max:255'],
            'entity_id' => ['nullable', 'integer'],
            'do_not_merge' => ['nullable', 'boolean'],
        ]);

        $mapping = $this->imports->upsertMapping($this->findBatch($importBatch), $data, $request->user());

        return ApiResponse::success(['import_mapping' => $this->mappingPayload($mapping)], status: 201);
    }

    public function approve(Request $request, int $importBatch): JsonResponse
    {
        if ($deny = $this->denyApprove($request)) {
            return $deny;
        }

        try {
            $batch = $this->imports->approve($this->findBatch($importBatch), $request->user());
        } catch (ImportException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['import_batch' => $this->batchPayload($batch, detailed: true)]);
    }

    public function commitOperational(Request $request, int $importBatch): JsonResponse
    {
        if ($deny = $this->denyApprove($request)) {
            return $deny;
        }
        if (! $this->ops->can($request->user(), 'import.operational_commit')
            && ! $this->ops->can($request->user(), 'import.approve_post')
            && ! $this->ops->can($request->user(), 'accounting.manage')) {
            return ApiResponse::error('forbidden', 'Operational import commit permission required.', 403);
        }

        try {
            $batch = $this->imports->commitOperational($this->findBatch($importBatch), $request->user());
        } catch (ImportException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['import_batch' => $this->batchPayload($batch, detailed: true)]);
    }

    public function attemptApply(Request $request, int $importBatch): JsonResponse
    {
        if ($deny = $this->denyApprove($request)) {
            return $deny;
        }

        try {
            $this->imports->attemptApply($this->findBatch($importBatch), $request->user());
        } catch (ImportException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::error('import_financial_posting_blocked', 'Apply blocked.', 422);
    }

    private function findBatch(int $id): ImportBatch
    {
        return ImportBatch::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->whereKey($id)
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function batchPayload(ImportBatch $b, bool $detailed = false): array
    {
        $payload = [
            'id' => $b->id,
            'uuid' => $b->uuid,
            'status' => EnumValue::toString($b->status),
            'source_label' => $b->source_label,
            'content_sha256' => $b->content_sha256,
            'sheet_count' => $b->sheet_count,
            'row_count' => $b->row_count,
            'issue_count' => $b->issue_count,
            'financial_posting_blocked' => (bool) $b->financial_posting_blocked,
            'financial_posting_block_code' => $b->financial_posting_block_code,
            'parsed_at' => DateValue::toIso8601($b->parsed_at),
            'validated_at' => DateValue::toIso8601($b->validated_at),
            'previewed_at' => DateValue::toIso8601($b->previewed_at),
            'approved_at' => DateValue::toIso8601($b->approved_at),
            'operational_committed_at' => DateValue::toIso8601($b->operational_committed_at),
            'operational_commit_summary' => $b->operational_commit_summary,
            'summary' => $b->summary,
        ];

        if ($detailed) {
            $payload['sheets'] = $b->relationLoaded('sheets')
                ? $b->sheets->map(fn (ImportSheet $s) => [
                    'id' => $s->id,
                    'sheet_name' => $s->sheet_name,
                    'detected_profile' => $s->detected_profile,
                    'row_count' => $s->row_count,
                    'headers' => $s->headers,
                ])->all()
                : null;
            $payload['issues'] = $b->relationLoaded('issues')
                ? $b->issues->map(fn (ImportIssue $i) => [
                    'severity' => $i->severity,
                    'code' => $i->code,
                    'message' => $i->message,
                    'import_row_id' => $i->import_row_id,
                ])->all()
                : null;
            $payload['mappings'] = $b->relationLoaded('mappings')
                ? $b->mappings->map(fn (ImportMapping $m) => $this->mappingPayload($m))->all()
                : null;
            $payload['posting_plan'] = $b->relationLoaded('postingPlan') && $b->postingPlan
                ? [
                    'id' => $b->postingPlan->id,
                    'status' => $b->postingPlan->status,
                    'creates_journals' => (bool) $b->postingPlan->creates_journals,
                    'journal_posting_blocked' => (bool) $b->postingPlan->journal_posting_blocked,
                    'journal_posting_block_code' => $b->postingPlan->journal_posting_block_code,
                    'plan_payload' => $b->postingPlan->plan_payload,
                ]
                : null;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function mappingPayload(ImportMapping $m): array
    {
        return [
            'id' => $m->id,
            'entity_type' => $m->entity_type,
            'external_key' => $m->external_key,
            'external_display' => $m->external_display,
            'entity_id' => $m->entity_id,
            'status' => $m->status,
            'do_not_merge' => (bool) $m->do_not_merge,
        ];
    }

    private function denyPreview(Request $request): ?JsonResponse
    {
        if ($this->ops->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Drivers cannot import Excel workbooks.', 403);
        }
        if (! $this->ops->can($request->user(), 'import.preview')
            && ! $this->ops->can($request->user(), 'import.approve_post')
            && ! $this->ops->can($request->user(), 'accounting.manage')) {
            return ApiResponse::error('forbidden', 'Import preview permission required.', 403);
        }

        return null;
    }

    private function denyApprove(Request $request): ?JsonResponse
    {
        if ($this->ops->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Drivers cannot approve imports.', 403);
        }
        if (! $this->ops->can($request->user(), 'import.approve_post')
            && ! $this->ops->can($request->user(), 'accounting.manage')) {
            return ApiResponse::error('forbidden', 'Import approve permission required.', 403);
        }

        return null;
    }
}
