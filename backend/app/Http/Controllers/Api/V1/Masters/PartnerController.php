<?php

namespace App\Http\Controllers\Api\V1\Masters;

use App\Domain\Fleet\Enums\PartnershipStatus;
use App\Domain\Fleet\Enums\PartnerType;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehiclePartner;
use App\Domain\Fleet\Services\VehiclePartnershipService;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MasterAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Api\V1\Masters\Concerns\ArchivesMasters;
use App\Http\Controllers\Api\V1\Masters\Concerns\PaginatesMasters;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class PartnerController extends Controller
{
    use ArchivesMasters;
    use PaginatesMasters;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MasterAccess $masterAccess,
        private readonly AuditLogger $auditLogger,
        private readonly VehiclePartnershipService $partnershipService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($this->masterAccess->isDriver($request->user()) || ! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to list partners.', 403);
        }

        $query = Partner::query();
        if ($search = $request->string('search')->toString()) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('mobile', 'like', '%'.$search.'%');
            });
        }
        if ($refused = $this->applyStatusFilter($request, $query)) {
            return $refused;
        }

        $paginator = $query->orderBy('name')->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'partners' => $paginator->getCollection()->map(fn (Partner $p) => $this->serializePartner($p))->all(),
        ], $this->paginationMeta($paginator));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $this->validatePartner($request);
        $partner = Partner::query()->create([
            ...$data,
            'company_id' => $this->tenantContext->companyId(),
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->auditLogger->log('partner.created', $request->user(), $partner->company_id, $partner);

        return ApiResponse::success(['partner' => $this->serializePartner($partner)], status: 201);
    }

    public function show(Request $request, int $partner): JsonResponse
    {
        if ($this->masterAccess->isDriver($request->user()) || ! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Partner::query()->withTrashed($this->masterAccess->canManage($request->user()))->findOrFail($partner);

        return ApiResponse::success(['partner' => $this->serializePartner($model)]);
    }

    public function update(Request $request, int $partner): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Partner::query()->findOrFail($partner);
        $data = $this->validatePartner($request, partial: true);
        $model->fill([...$data, 'updated_by' => $request->user()->id])->save();
        $this->auditLogger->log('partner.updated', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['partner' => $this->serializePartner($model->fresh())]);
    }

    public function restore(Request $request, int $partner): JsonResponse
    {
        return $this->restoreArchived($request, Partner::class, $partner, 'name', 'partner.restored');
    }

    public function archive(Request $request, int $partner): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Partner::query()->findOrFail($partner);
        $model->forceFill(['status' => MasterStatus::Archived])->save();
        $model->delete();
        $this->auditLogger->log('partner.archived', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['archived' => true]);
    }

    public function configureVehiclePartnership(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'status' => ['required', Rule::enum(PartnershipStatus::class)],
            'notes' => ['nullable', 'string', 'max:500'],
            'shares' => ['required', 'array', 'min:1'],
            'shares.*.partner_id' => ['required', 'integer'],
            'shares.*.share_percent' => ['required', 'numeric', 'gt:0', 'lte:100'],
            'shares.*.share_type' => ['nullable', 'in:profit,ownership'],
        ]);

        $vehicleModel = Vehicle::query()->findOrFail($vehicle);

        $status = $data['status'] instanceof PartnershipStatus
            ? $data['status']
            : PartnershipStatus::from((string) $data['status']);

        try {
            $rows = $this->partnershipService->configure(
                $vehicleModel,
                $data['shares'],
                $data['effective_from'],
                $data['effective_to'] ?? null,
                $status,
                $request->user(),
                $data['notes'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('partnership_invalid', $e->getMessage(), 422);
        }

        $this->auditLogger->log('vehicle.partnership_configured', $request->user(), $vehicleModel->company_id, $vehicleModel, [
            'count' => count($rows),
            'status' => $data['status'],
        ]);

        return ApiResponse::success([
            'vehicle_partners' => collect($rows)->map(fn (VehiclePartner $row) => $this->serializeShare($row))->all(),
        ], status: 201);
    }

    public function vehiclePartnershipHistory(Request $request, int $vehicle): JsonResponse
    {
        if ($this->masterAccess->isDriver($request->user()) || ! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $vehicleModel = Vehicle::query()->findOrFail($vehicle);
        $history = VehiclePartner::query()
            ->with('partner:id,name,mobile')
            ->where('vehicle_id', $vehicleModel->id)
            ->orderByDesc('effective_from')
            ->orderBy('id')
            ->get()
            ->map(fn (VehiclePartner $row) => $this->serializeShare($row));

        return ApiResponse::success(['vehicle_partners' => $history]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePartner(Partner $partner): array
    {
        return [
            'id' => $partner->id,
            'uuid' => $partner->uuid,
            'name' => $partner->name,
            'partner_type' => EnumValue::toString($partner->partner_type ?? PartnerType::Individual),
            'mobile' => $partner->mobile,
            'email' => $partner->email,
            'address' => $partner->address,
            'joined_on' => DateValue::toDateString($partner->joined_on),
            'notes' => $partner->notes,
            'status' => EnumValue::toString($partner->status),
            'created_at' => DateValue::toIso8601($partner->created_at),
            'updated_at' => DateValue::toIso8601($partner->updated_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeShare(VehiclePartner $row): array
    {
        return [
            'id' => $row->id,
            'vehicle_id' => $row->vehicle_id,
            'partner_id' => $row->partner_id,
            'partner' => $row->relationLoaded('partner') && $row->partner ? [
                'id' => $row->partner->id,
                'name' => $row->partner->name,
                'mobile' => $row->partner->mobile,
            ] : null,
            'share_percent' => Money::toApiString($row->share_percent),
            'share_type' => EnumValue::toString($row->share_type),
            'effective_from' => DateValue::toDateString($row->effective_from),
            'effective_to' => DateValue::toDateString($row->effective_to),
            'status' => EnumValue::toString($row->status),
            'notes' => $row->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePartner(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:160'],
            'partner_type' => ['sometimes', Rule::enum(PartnerType::class)],
            'mobile' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string', 'max:500'],
            'joined_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ]);
    }
}
