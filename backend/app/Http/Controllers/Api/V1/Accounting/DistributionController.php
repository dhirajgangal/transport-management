<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\DistributionRun;
use App\Domain\Accounting\Models\DistributionScheme;
use App\Domain\Accounting\Models\DistributionSchemeVersion;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\DistributionRunService;
use App\Domain\Accounting\Services\DistributionSchemeService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DistributionController extends Controller
{
    public function __construct(
        private readonly AccountingAccess $accountingAccess,
        private readonly TenantContext $tenantContext,
        private readonly DistributionSchemeService $schemes,
        private readonly DistributionRunService $runs,
    ) {}

    public function indexSchemes(Request $request): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }

        $query = DistributionScheme::query()->with(['versions' => fn ($q) => $q->orderByDesc('version_number')])->orderBy('id');

        return ApiResponse::success([
            'distribution_schemes' => $query->limit(200)->get()->map(fn (DistributionScheme $s) => $this->serializeScheme($s)),
        ]);
    }

    public function storeScheme(Request $request): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'target_type' => ['required', 'in:vehicle,vehicle_group'],
            'vehicle_id' => ['nullable', 'integer'],
            'vehicle_group_id' => ['nullable', 'integer'],
        ]);

        try {
            $scheme = $this->schemes->createScheme([
                ...$data,
                'company_id' => (int) $this->tenantContext->companyId(),
            ], $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['distribution_scheme' => $this->serializeScheme($scheme->load('versions'))], status: 201);
    }

    public function showScheme(Request $request, int $distributionScheme): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }

        $scheme = DistributionScheme::query()
            ->with(['versions.stages.members'])
            ->whereKey($distributionScheme)
            ->firstOrFail();

        return ApiResponse::success(['distribution_scheme' => $this->serializeScheme($scheme, detailed: true)]);
    }

    public function replaceVersionStages(Request $request, int $distributionSchemeVersion): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }

        $data = $request->validate([
            'stages' => ['required', 'array', 'min:1'],
            'stages.*.sort_order' => ['required', 'integer', 'min:1'],
            'stages.*.name' => ['required', 'string', 'max:120'],
            'stages.*.stage_key' => ['required', 'string', 'max:64'],
            'stages.*.calculation_basis' => ['required', 'in:original_result,remaining_result'],
            'stages.*.allocation_method' => ['required', 'in:percentage,equal_split'],
            'stages.*.line_type' => ['nullable', 'string', 'max:32'],
            'stages.*.members' => ['required', 'array', 'min:1'],
            'stages.*.members.*.partner_id' => ['required', 'integer'],
            'stages.*.members.*.sort_order' => ['required', 'integer', 'min:1'],
            'stages.*.members.*.percentage' => ['nullable', 'string'],
        ]);

        try {
            $version = $this->schemes->replaceDraftStages(
                (int) $this->tenantContext->companyId(),
                $distributionSchemeVersion,
                $data['stages'],
                $request->user(),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['distribution_scheme_version' => $this->serializeVersion($version)]);
    }

    public function validateVersion(Request $request, int $distributionSchemeVersion): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }

        $version = DistributionSchemeVersion::query()
            ->with(['stages.members', 'scheme'])
            ->whereKey($distributionSchemeVersion)
            ->firstOrFail();

        return ApiResponse::success([
            'validation' => $this->schemes->validateVersion($version),
        ]);
    }

    public function activateVersion(Request $request, int $distributionSchemeVersion): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }

        $data = $request->validate([
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        try {
            $version = $this->schemes->activateVersion(
                (int) $this->tenantContext->companyId(),
                $distributionSchemeVersion,
                $data['effective_from'],
                $data['effective_to'] ?? null,
                $request->user(),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['distribution_scheme_version' => $this->serializeVersion($version)]);
    }

    public function newDraftVersion(Request $request, int $distributionScheme): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }

        try {
            $version = $this->schemes->createNewDraftVersion(
                (int) $this->tenantContext->companyId(),
                $distributionScheme,
                $request->user(),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['distribution_scheme_version' => $this->serializeVersion($version)], status: 201);
    }

    public function indexRuns(Request $request): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }

        $query = DistributionRun::query()->with('items')->orderByDesc('id');
        if ($request->filled('vehicle_id')) {
            $query->where('vehicle_id', $request->integer('vehicle_id'));
        }
        if ($request->filled('distribution_scheme_id')) {
            $query->where('distribution_scheme_id', $request->integer('distribution_scheme_id'));
        }

        return ApiResponse::success([
            'distribution_runs' => $query->limit(100)->get()->map(fn (DistributionRun $r) => $this->serializeRun($r)),
        ]);
    }

    public function calculateRun(Request $request): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }

        $data = $request->validate([
            'distribution_scheme_version_id' => ['required', 'integer'],
            'input_distributable_amount' => ['required', 'string'],
            'accounting_period_id' => ['nullable', 'integer'],
            'period_label' => ['nullable', 'string', 'max:64'],
            'result_date' => ['nullable', 'date'],
            'client_uuid' => ['nullable', 'uuid'],
            'lock_snapshot' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            Money::normalize($data['input_distributable_amount']);
            $run = $this->runs->calculate([
                ...$data,
                'company_id' => (int) $this->tenantContext->companyId(),
            ], $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['distribution_run' => $this->serializeRun($run)], status: 201);
    }

    public function showRun(Request $request, int $distributionRun): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }

        $run = DistributionRun::query()->with('items')->whereKey($distributionRun)->firstOrFail();

        return ApiResponse::success(['distribution_run' => $this->serializeRun($run)]);
    }

    public function lockRun(Request $request, int $distributionRun): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }

        try {
            $run = $this->runs->lockSnapshot(
                (int) $this->tenantContext->companyId(),
                $distributionRun,
                $request->user(),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['distribution_run' => $this->serializeRun($run)]);
    }

    public function attemptPost(Request $request, int $distributionRun): JsonResponse
    {
        if (! $this->accountingAccess->canFinalizeDistribution($request->user())) {
            return ApiResponse::error('forbidden', 'Distribution finalize required.', 403);
        }

        try {
            $this->runs->attemptPost(
                (int) $this->tenantContext->companyId(),
                $distributionRun,
                $request->user(),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::error(
            'distribution_posting_policy_blocked',
            'Distribution journal posting is blocked pending accounting decisions.',
            422,
        );
    }

    private function denyRead(Request $request): ?JsonResponse
    {
        if (! $this->accountingAccess->canReadDistribution($request->user())) {
            return ApiResponse::error('forbidden', 'Distribution read required.', 403);
        }

        return null;
    }

    private function denyManage(Request $request): ?JsonResponse
    {
        if (! $this->accountingAccess->canManageDistribution($request->user())) {
            return ApiResponse::error('forbidden', 'Distribution manage required.', 403);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeScheme(DistributionScheme $scheme, bool $detailed = false): array
    {
        $payload = [
            'id' => $scheme->id,
            'uuid' => $scheme->uuid,
            'name' => $scheme->name,
            'description' => $scheme->description,
            'target_type' => $scheme->target_type->value,
            'vehicle_id' => $scheme->vehicle_id,
            'vehicle_group_id' => $scheme->vehicle_group_id,
            'status' => $scheme->status->value,
        ];

        if ($scheme->relationLoaded('versions')) {
            $payload['versions'] = $scheme->versions->map(
                fn (DistributionSchemeVersion $v) => $this->serializeVersion($v, $detailed),
            )->values()->all();
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeVersion(DistributionSchemeVersion $version, bool $detailed = true): array
    {
        $payload = [
            'id' => $version->id,
            'uuid' => $version->uuid,
            'distribution_scheme_id' => $version->distribution_scheme_id,
            'version_number' => $version->version_number,
            'status' => $version->status->value,
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
            'activated_at' => $version->activated_at?->toIso8601String(),
        ];

        if ($detailed && $version->relationLoaded('stages')) {
            $payload['stages'] = $version->stages->map(fn ($stage) => [
                'id' => $stage->id,
                'sort_order' => $stage->sort_order,
                'name' => $stage->name,
                'stage_key' => $stage->stage_key,
                'calculation_basis' => $stage->calculation_basis->value,
                'allocation_method' => $stage->allocation_method->value,
                'line_type' => $stage->line_type,
                'members' => $stage->relationLoaded('members')
                    ? $stage->members->map(fn ($m) => [
                        'id' => $m->id,
                        'partner_id' => $m->partner_id,
                        'sort_order' => $m->sort_order,
                        'percentage' => $m->percentage !== null ? bcadd((string) $m->percentage, '0', 6) : null,
                    ])->values()->all()
                    : [],
            ])->values()->all();
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRun(DistributionRun $run): array
    {
        return [
            'id' => $run->id,
            'uuid' => $run->uuid,
            'client_uuid' => $run->client_uuid,
            'distribution_scheme_id' => $run->distribution_scheme_id,
            'distribution_scheme_version_id' => $run->distribution_scheme_version_id,
            'target_type' => $run->target_type->value,
            'vehicle_id' => $run->vehicle_id,
            'vehicle_group_id' => $run->vehicle_group_id,
            'period_label' => $run->period_label,
            'result_date' => $run->result_date?->toDateString(),
            'input_distributable_amount' => Money::toApiString((string) $run->input_distributable_amount),
            'allocated_total_amount' => Money::toApiString((string) $run->allocated_total_amount),
            'rounding_adjustment_amount' => Money::toApiString((string) $run->rounding_adjustment_amount),
            'status' => $run->status->value,
            'posting_status' => $run->posting_status->value,
            'beneficiary_totals' => $run->beneficiary_totals,
            'readiness' => $run->readiness,
            'scheme_snapshot' => $run->scheme_snapshot,
            'calculated_at' => $run->calculated_at?->toIso8601String(),
            'snapshot_locked_at' => $run->snapshot_locked_at?->toIso8601String(),
            'items' => $run->relationLoaded('items')
                ? $run->items->map(fn ($item) => [
                    'id' => $item->id,
                    'stage_sort_order' => $item->stage_sort_order,
                    'stage_key' => $item->stage_key,
                    'stage_name' => $item->stage_name,
                    'line_type' => $item->line_type,
                    'calculation_basis' => $item->calculation_basis,
                    'basis_amount' => Money::toApiString((string) $item->basis_amount),
                    'partner_id' => $item->partner_id,
                    'member_sort_order' => $item->member_sort_order,
                    'percentage' => $item->percentage !== null ? bcadd((string) $item->percentage, '0', 6) : null,
                    'amount' => Money::toApiString((string) $item->amount),
                    'is_rounding_adjustment' => $item->is_rounding_adjustment,
                ])->values()->all()
                : [],
        ];
    }
}
