<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Fastag\Models\FastagStatementImport;
use App\Domain\Fastag\Models\FastagStatementMappingProfile;
use App\Domain\Fastag\Services\FastagStatementImportService;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FastagStatementController extends Controller
{
    public function __construct(
        private readonly AccountingAccess $access,
        private readonly TenantContext $tenant,
        private readonly FastagStatementImportService $imports,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($deny = $this->denyImport($request)) {
            return $deny;
        }
        $rows = $this->imports->list((int) $this->tenant->companyId());

        return ApiResponse::success([
            'statement_imports' => array_map(fn (FastagStatementImport $i) => $this->payload($i), $rows),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($deny = $this->denyImport($request)) {
            return $deny;
        }
        $request->validate([
            'file' => ['required', 'file'],
            'fastag_account_id' => ['nullable', 'integer'],
            'fastag_connection_id' => ['nullable', 'integer'],
            'mapping_profile_id' => ['nullable', 'integer'],
            'idempotency_key' => ['nullable', 'string', 'max:191'],
        ]);
        try {
            $row = $this->imports->upload(
                (int) $this->tenant->companyId(),
                $request->file('file'),
                $request->user(),
                $request->only(['fastag_account_id', 'fastag_connection_id', 'mapping_profile_id', 'idempotency_key']),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['statement_import' => $this->payload($row)], status: 201);
    }

    public function show(Request $request, int $statementImport): JsonResponse
    {
        if ($deny = $this->denyImport($request)) {
            return $deny;
        }
        try {
            $row = $this->imports->show((int) $this->tenant->companyId(), $statementImport);
        } catch (\Throwable) {
            return ApiResponse::error('not_found', 'Statement import not found.', 404);
        }

        return ApiResponse::success(['statement_import' => $this->payload($row)]);
    }

    public function preview(Request $request, int $statementImport): JsonResponse
    {
        if ($deny = $this->denyImport($request)) {
            return $deny;
        }
        $data = $request->validate([
            'mapping_profile_id' => ['nullable', 'integer'],
            'column_map' => ['nullable', 'array'],
        ]);
        try {
            $row = $this->imports->show((int) $this->tenant->companyId(), $statementImport);
            $row = $this->imports->preview(
                $row,
                $request->user(),
                isset($data['mapping_profile_id']) ? (int) $data['mapping_profile_id'] : null,
                $data['column_map'] ?? [],
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['statement_import' => $this->payload($row)]);
    }

    public function validateImport(Request $request, int $statementImport): JsonResponse
    {
        if ($deny = $this->denyImport($request)) {
            return $deny;
        }
        try {
            $row = $this->imports->show((int) $this->tenant->companyId(), $statementImport);
            if ($row->mapping_profile_id === null) {
                $row = $this->imports->preview($row, $request->user());
            }
            $row = $request->boolean('dry_run')
                ? $this->imports->dryRun($row, $request->user())
                : $this->imports->validateAndStage($row, $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['statement_import' => $this->payload($row)]);
    }

    public function mappingProfiles(Request $request): JsonResponse
    {
        if ($deny = $this->denyImport($request)) {
            return $deny;
        }
        $companyId = (int) $this->tenant->companyId();
        $rows = FastagStatementMappingProfile::query()
            ->where(function ($q) use ($companyId) {
                $q->whereNull('company_id')->orWhere('company_id', $companyId);
            })
            ->where('is_active', true)
            ->orderBy('code')
            ->orderByDesc('version')
            ->get()
            ->map(fn (FastagStatementMappingProfile $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'version' => $p->version,
                'provider_hint' => $p->provider_hint,
                'is_system' => $p->is_system,
                'amount_mode' => $p->amount_mode,
                'locale_labels' => $p->locale_labels,
            ]);

        return ApiResponse::success(['mapping_profiles' => $rows]);
    }

    private function denyImport(Request $request): ?JsonResponse
    {
        if (! $this->access->canImportFastag($request->user())) {
            return ApiResponse::error('forbidden', 'FASTag import permission required.', 403);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(FastagStatementImport $i): array
    {
        return [
            'id' => $i->id,
            'uuid' => $i->uuid,
            'status' => $i->status,
            'file_format' => $i->file_format,
            'original_filename' => $i->original_filename,
            'content_sha256' => $i->content_sha256,
            'fastag_account_id' => $i->fastag_account_id,
            'mapping_profile_id' => $i->mapping_profile_id,
            'row_count' => $i->row_count,
            'staged_count' => $i->staged_count,
            'issue_count' => $i->issue_count,
            'duplicate_content' => $i->duplicate_content,
            'overlapping_range' => $i->overlapping_range,
            'financial_posting_blocked' => $i->financial_posting_blocked,
            'statement_from' => $this->asDate($i->statement_from),
            'statement_to' => $this->asDate($i->statement_to),
            'preview' => $i->preview,
            'issues' => $i->issues,
            'summary' => $i->summary,
        ];
    }

    private function asDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof CarbonInterface) {
            return $value->toDateString();
        }

        return substr((string) $value, 0, 10);
    }
}
