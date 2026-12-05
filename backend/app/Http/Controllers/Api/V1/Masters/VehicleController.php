<?php

namespace App\Http\Controllers\Api\V1\Masters;

use App\Domain\Fleet\Enums\VehicleOwnershipType;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\DriverVehicleAssignment;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Services\DriverAssignmentService;
use App\Domain\Fleet\Support\RegistrationNumberNormalizer;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MasterAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Api\V1\Masters\Concerns\PaginatesMasters;
use App\Http\Controllers\Controller;
use App\Http\Resources\Masters\VehicleResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class VehicleController extends Controller
{
    use PaginatesMasters;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MasterAccess $masterAccess,
        private readonly AuditLogger $auditLogger,
        private readonly DriverAssignmentService $assignmentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to list vehicles.', 403);
        }

        $query = Vehicle::query()->with(['vehicleType', 'currentAssignment.driver']);

        if ($this->masterAccess->isDriver($request->user())) {
            $driverIds = Driver::query()->where('user_id', $request->user()->id)->pluck('id');
            $vehicleIds = DriverVehicleAssignment::query()
                ->whereIn('driver_id', $driverIds)
                ->whereNull('assigned_to')
                ->pluck('vehicle_id');
            $query->whereIn('id', $vehicleIds);
        }

        if ($search = $request->string('search')->toString()) {
            $normalized = RegistrationNumberNormalizer::normalize($search);
            $query->where(function ($q) use ($search, $normalized): void {
                $q->where('registration_number', 'like', '%'.$search.'%')
                    ->orWhere('registration_number_normalized', 'like', '%'.$normalized.'%')
                    ->orWhere('brand', 'like', '%'.$search.'%')
                    ->orWhere('model', 'like', '%'.$search.'%');
            });
        }

        // Archived vehicles are soft-deleted, so they are listed only when asked for, and never to a driver.
        $archived = $request->string('status')->toString() === MasterStatus::Archived->value;
        if ($archived) {
            if (! $this->masterAccess->canManage($request->user())) {
                return ApiResponse::error('forbidden', 'Not allowed to list archived vehicles.', 403);
            }
            $query->onlyTrashed();
        }

        if ($request->filled('vehicle_type_id')) {
            $query->where('vehicle_type_id', $request->integer('vehicle_type_id'));
        }
        if ($request->filled('ownership_type')) {
            $query->where('ownership_type', $request->string('ownership_type')->toString());
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        $paginator = $query->orderBy('registration_number')->paginate(
            min(100, max(1, $request->integer('per_page', 20))),
        );

        return ApiResponse::success([
            'vehicles' => VehicleResource::collection($paginator->items())->resolve(),
        ], $this->paginationMeta($paginator));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to create vehicles.', 403);
        }

        $companyId = $this->tenantContext->companyId();
        $data = $this->validatedVehiclePayload($request, $companyId);

        $vehicle = DB::transaction(function () use ($data, $request, $companyId) {
            $vehicle = Vehicle::query()->create([
                // These steer the request; they are not columns on the vehicle.
                ...collect($data)->except(['assign_driver_id', 'odometer_correction', 'odometer_correction_reason'])->all(),
                'company_id' => $companyId,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
                'current_odometer' => $data['opening_odometer'] ?? 0,
            ]);

            if (! empty($data['assign_driver_id'])) {
                $driver = Driver::query()->findOrFail($data['assign_driver_id']);
                $this->assignmentService->assign($vehicle, $driver, $request->user());
            }

            $this->auditLogger->log('vehicle.created', $request->user(), $companyId, $vehicle);

            return $vehicle->load(['vehicleType', 'currentAssignment.driver']);
        });

        return ApiResponse::success([
            'vehicle' => (new VehicleResource($vehicle))->resolve(),
        ], status: 201);
    }

    public function show(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to view vehicles.', 403);
        }

        $model = Vehicle::query()->withTrashed(! $this->masterAccess->isDriver($request->user()))
            ->with(['vehicleType', 'currentAssignment.driver', 'documents' => fn ($q) => $q->where('is_current', true)])
            ->findOrFail($vehicle);

        if ($this->masterAccess->isDriver($request->user()) && ! $this->driverCanAccessVehicle($request, $model)) {
            return ApiResponse::error('forbidden', 'Vehicle not assigned to you.', 403);
        }

        return ApiResponse::success([
            'vehicle' => (new VehicleResource($model))->resolve(),
        ]);
    }

    public function update(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to update vehicles.', 403);
        }

        $model = Vehicle::query()->findOrFail($vehicle);
        $companyId = $this->tenantContext->companyId();
        $data = $this->validatedVehiclePayload($request, $companyId, $model->id, partial: true);

        // Manual current_odometer overwrite requires authorized correction flag.
        if (array_key_exists('current_odometer', $data)) {
            if (! $request->boolean('odometer_correction')) {
                unset($data['current_odometer']);
            } elseif (! $request->filled('odometer_correction_reason')) {
                return ApiResponse::error('validation_error', 'Odometer correction reason is required.', 422);
            }
        }

        $model = DB::transaction(function () use ($model, $data, $request, $companyId) {
            $fill = collect($data)->except([
                'assign_driver_id',
                'odometer_correction',
                'odometer_correction_reason',
            ])->all();

            $model->fill([
                ...$fill,
                'updated_by' => $request->user()->id,
            ])->save();

            $this->auditLogger->log('vehicle.updated', $request->user(), $companyId, $model, [
                'odometer_correction' => $request->boolean('odometer_correction'),
                'odometer_correction_reason' => $request->input('odometer_correction_reason'),
            ]);

            return $model->fresh(['vehicleType', 'currentAssignment.driver']);
        });

        return ApiResponse::success([
            'vehicle' => (new VehicleResource($model))->resolve(),
        ]);
    }

    public function archive(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to archive vehicles.', 403);
        }

        $model = Vehicle::query()->findOrFail($vehicle);
        $model->forceFill(['status' => MasterStatus::Archived])->save();
        $model->delete();

        $this->auditLogger->log('vehicle.archived', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['archived' => true]);
    }

    public function restore(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to restore vehicles.', 403);
        }

        $model = Vehicle::onlyTrashed()->findOrFail($vehicle);
        DB::transaction(function () use ($model): void {
            // Restoring must not silently put a driver back who may have moved on since.
            DriverVehicleAssignment::query()->where('vehicle_id', $model->id)->whereNull('assigned_to')
                ->update(['assigned_to' => now()]);
            $model->restore();
            $model->forceFill(['status' => MasterStatus::Active])->save();
        });

        $this->auditLogger->log('vehicle.restored', $request->user(), $model->company_id, $model);

        return ApiResponse::success([
            'vehicle' => (new VehicleResource($model->load(['vehicleType', 'currentAssignment.driver'])))->resolve(),
        ]);
    }

    public function assignDriver(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to assign drivers.', 403);
        }

        $data = $request->validate([
            'driver_id' => ['required', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $model = Vehicle::query()->findOrFail($vehicle);
        $driver = Driver::query()->findOrFail($data['driver_id']);

        try {
            $assignment = $this->assignmentService->assign(
                $model,
                $driver,
                $request->user(),
                notes: $data['notes'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('assignment_conflict', $e->getMessage(), 422);
        }

        $this->auditLogger->log('vehicle.driver_assigned', $request->user(), $model->company_id, $assignment);

        return ApiResponse::success([
            'assignment' => [
                'id' => $assignment->id,
                'vehicle_id' => $assignment->vehicle_id,
                'driver_id' => $assignment->driver_id,
                'assigned_from' => DateValue::toIso8601($assignment->assigned_from),
                'assigned_to' => DateValue::toIso8601($assignment->assigned_to),
            ],
        ], status: 201);
    }

    public function unassignDriver(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to unassign drivers.', 403);
        }

        $model = Vehicle::query()->findOrFail($vehicle);
        $assignment = $this->assignmentService->unassign($model, $request->user());

        if ($assignment) {
            $this->auditLogger->log('vehicle.driver_unassigned', $request->user(), $model->company_id, $assignment);
        }

        return ApiResponse::success(['unassigned' => $assignment !== null]);
    }

    public function assignmentHistory(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Vehicle::query()->findOrFail($vehicle);

        if ($this->masterAccess->isDriver($request->user()) && ! $this->driverCanAccessVehicle($request, $model)) {
            return ApiResponse::error('forbidden', 'Vehicle not assigned to you.', 403);
        }

        $history = DriverVehicleAssignment::query()
            ->with('driver:id,name,mobile')
            ->where('vehicle_id', $model->id)
            ->orderByDesc('assigned_from')
            ->get()
            ->map(fn (DriverVehicleAssignment $row) => [
                'id' => $row->id,
                'driver' => $row->driver ? [
                    'id' => $row->driver->id,
                    'name' => $row->driver->name,
                    'mobile' => $row->driver->mobile,
                ] : null,
                'assigned_from' => DateValue::toIso8601($row->assigned_from),
                'assigned_to' => DateValue::toIso8601($row->assigned_to),
                'is_primary' => $row->is_primary,
                'notes' => $row->notes,
            ]);

        return ApiResponse::success(['assignments' => $history]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedVehiclePayload(Request $request, ?int $companyId, ?int $ignoreId = null, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'registration_number' => [
                $required,
                'string',
                'max:32',
                function (string $attribute, mixed $value, \Closure $fail) use ($companyId, $ignoreId): void {
                    $normalized = RegistrationNumberNormalizer::normalize((string) $value);
                    $exists = Vehicle::withTrashed()
                        ->where('company_id', $companyId)
                        ->where('registration_number_normalized', $normalized)
                        ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                        ->exists();
                    if ($exists) {
                        $fail('Vehicle registration number already exists for this company.');
                    }
                },
            ],
            'vehicle_type_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
            'manufacturing_year' => ['nullable', 'integer', 'min:1950', 'max:2100'],
            'ownership_type' => [$required, Rule::enum(VehicleOwnershipType::class)],
            'loading_capacity' => ['nullable', 'numeric', 'min:0'],
            'capacity_unit' => ['nullable', 'string', 'max:16'],
            'fuel_type' => ['nullable', 'string', 'max:32'],
            'opening_odometer' => [$partial ? 'sometimes' : 'nullable', 'numeric', 'min:0'],
            'current_odometer' => ['sometimes', 'numeric', 'min:0'],
            'rented_owner_name' => ['nullable', 'string', 'max:160'],
            'rented_owner_mobile' => ['nullable', 'string', 'max:20'],
            'rented_owner_address' => ['nullable', 'string', 'max:500'],
            'insurance_policy_number' => ['nullable', 'string', 'max:64'],
            'insurance_provider' => ['nullable', 'string', 'max:120'],
            'insurance_expires_on' => ['nullable', 'date'],
            'fitness_certificate_number' => ['nullable', 'string', 'max:64'],
            'fitness_expires_on' => ['nullable', 'date'],
            'permit_number' => ['nullable', 'string', 'max:64'],
            'permit_expires_on' => ['nullable', 'date'],
            'puc_number' => ['nullable', 'string', 'max:64'],
            'puc_expires_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
            'assign_driver_id' => ['sometimes', 'integer'],
            'odometer_correction' => ['sometimes', 'boolean'],
            'odometer_correction_reason' => ['nullable', 'string', 'max:500'],
        ]);
    }

    private function driverCanAccessVehicle(Request $request, Vehicle $vehicle): bool
    {
        $driverIds = Driver::query()->where('user_id', $request->user()->id)->pluck('id');

        return DriverVehicleAssignment::query()
            ->where('vehicle_id', $vehicle->id)
            ->whereIn('driver_id', $driverIds)
            ->whereNull('assigned_to')
            ->exists();
    }
}
