<?php

namespace App\Http\Controllers\Api\V1\Masters;

use App\Domain\Fleet\Enums\PartnershipStatus;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleGroup;
use App\Domain\Fleet\Models\VehicleGroupMember;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MasterAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Api\V1\Masters\Concerns\PaginatesMasters;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class VehicleGroupController extends Controller
{
    use PaginatesMasters;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MasterAccess $masterAccess,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($this->masterAccess->isDriver($request->user()) || ! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $paginator = VehicleGroup::query()->orderBy('name')
            ->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'vehicle_groups' => $paginator->getCollection()->map(fn (VehicleGroup $g) => $this->serialize($g))->all(),
        ], $this->paginationMeta($paginator));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'code' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ]);

        $group = VehicleGroup::query()->create([
            ...$data,
            'company_id' => $this->tenantContext->companyId(),
            'status' => $data['status'] ?? MasterStatus::Active->value,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->auditLogger->log('vehicle_group.created', $request->user(), $group->company_id, $group);

        return ApiResponse::success(['vehicle_group' => $this->serialize($group)], status: 201);
    }

    public function show(Request $request, int $vehicleGroup): JsonResponse
    {
        if ($this->masterAccess->isDriver($request->user()) || ! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $group = VehicleGroup::query()->with('members.vehicle')->findOrFail($vehicleGroup);

        return ApiResponse::success(['vehicle_group' => $this->serialize($group, withMembers: true)]);
    }

    public function update(Request $request, int $vehicleGroup): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $group = VehicleGroup::query()->findOrFail($vehicleGroup);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'code' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ]);
        $group->fill([...$data, 'updated_by' => $request->user()->id])->save();
        $this->auditLogger->log('vehicle_group.updated', $request->user(), $group->company_id, $group);

        return ApiResponse::success(['vehicle_group' => $this->serialize($group->fresh())]);
    }

    public function archive(Request $request, int $vehicleGroup): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $group = VehicleGroup::query()->findOrFail($vehicleGroup);
        $group->forceFill(['status' => MasterStatus::Archived, 'updated_by' => $request->user()->id])->save();
        $group->delete();
        $this->auditLogger->log('vehicle_group.archived', $request->user(), $group->company_id, $group);

        return ApiResponse::success(['archived' => true]);
    }

    public function addMember(Request $request, int $vehicleGroup): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $group = VehicleGroup::query()->findOrFail($vehicleGroup);
        $vehicle = Vehicle::query()->findOrFail($data['vehicle_id']);

        if ((int) $vehicle->company_id !== (int) $group->company_id) {
            return ApiResponse::error('validation_error', 'Vehicle must belong to the same company.', 422);
        }

        try {
            $member = DB::transaction(function () use ($group, $vehicle, $data, $request) {
                $overlapping = VehicleGroupMember::query()
                    ->where('vehicle_group_id', $group->id)
                    ->where('vehicle_id', $vehicle->id)
                    ->where('status', PartnershipStatus::Active)
                    ->where(function ($q) use ($data): void {
                        $q->whereNull('effective_to')
                            ->orWhere('effective_to', '>=', $data['effective_from']);
                    })
                    ->lockForUpdate()
                    ->get();

                foreach ($overlapping as $row) {
                    $row->forceFill([
                        'status' => PartnershipStatus::Ended,
                        'effective_to' => Carbon::parse($data['effective_from'])->subDay()->toDateString(),
                    ])->save();
                }

                return VehicleGroupMember::query()->create([
                    'company_id' => $group->company_id,
                    'vehicle_group_id' => $group->id,
                    'vehicle_id' => $vehicle->id,
                    'effective_from' => $data['effective_from'],
                    'effective_to' => $data['effective_to'] ?? null,
                    'status' => PartnershipStatus::Active,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $request->user()->id,
                ]);
            });
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        $this->auditLogger->log('vehicle_group.member_added', $request->user(), $group->company_id, $member);

        return ApiResponse::success([
            'member' => $this->serializeMember($member->load('vehicle')),
        ], status: 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(VehicleGroup $group, bool $withMembers = false): array
    {
        $payload = [
            'id' => $group->id,
            'uuid' => $group->uuid,
            'name' => $group->name,
            'code' => $group->code,
            'status' => EnumValue::toString($group->status),
            'notes' => $group->notes,
            'created_at' => DateValue::toIso8601($group->created_at),
            'updated_at' => DateValue::toIso8601($group->updated_at),
        ];

        if ($withMembers) {
            $members = [];
            foreach ($group->members as $member) {
                if ($member instanceof VehicleGroupMember) {
                    $members[] = $this->serializeMember($member);
                }
            }
            $payload['members'] = $members;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMember(VehicleGroupMember $member): array
    {
        $vehicle = $member->vehicle;

        return [
            'id' => $member->id,
            'vehicle_group_id' => $member->vehicle_group_id,
            'vehicle_id' => $member->vehicle_id,
            'vehicle_registration' => $vehicle instanceof Vehicle ? $vehicle->registration_number : null,
            'effective_from' => DateValue::toDateString($member->effective_from),
            'effective_to' => DateValue::toDateString($member->effective_to),
            'status' => EnumValue::toString($member->status),
            'notes' => $member->notes,
        ];
    }
}
