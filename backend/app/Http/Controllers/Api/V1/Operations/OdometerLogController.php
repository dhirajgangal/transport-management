<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Fleet\Enums\OdometerSource;
use App\Domain\Fleet\Models\DriverVehicleAssignment;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleOdometerLog;
use App\Domain\Fleet\Services\OdometerService;
use App\Domain\Fuel\Services\FuelMileageService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class OdometerLogController extends Controller
{
    public function __construct(
        private readonly OperationalAccess $access,
        private readonly OdometerService $odometerService,
        private readonly FuelMileageService $mileageService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->access->canReadTrips($request->user()) && ! $this->access->canManageDiesel($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Vehicle::query()->findOrFail($vehicle);
        if ($deny = $this->denyUnassignedDriver($request, $model)) {
            return $deny;
        }
        $logs = VehicleOdometerLog::query()
            ->where('vehicle_id', $model->id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (VehicleOdometerLog $log) => [
                'id' => $log->id,
                'reading' => (string) $log->reading,
                'previous_reading' => $log->previous_reading !== null ? (string) $log->previous_reading : null,
                'recorded_at' => DateValue::toIso8601($log->recorded_at),
                'source' => EnumValue::toString($log->source),
                'is_correction' => (bool) $log->is_correction,
                'correction_reason' => $log->correction_reason,
            ]);

        return ApiResponse::success(['odometer_logs' => $logs]);
    }

    public function store(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user()) && ! $this->access->can($request->user(), 'diesel.manage')) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'reading' => ['required', 'numeric', 'min:0'],
            'recorded_at' => ['nullable', 'date'],
            'is_correction' => ['nullable', 'boolean'],
            'correction_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $model = Vehicle::query()->findOrFail($vehicle);

        try {
            $log = $this->odometerService->record(
                $model,
                (string) $data['reading'],
                isset($data['recorded_at']) ? Carbon::parse($data['recorded_at']) : now(),
                OdometerSource::Manual,
                $request->user(),
                null,
                (bool) ($data['is_correction'] ?? false),
                $data['correction_reason'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        $this->auditLogger->log('odometer.recorded', $request->user(), $model->company_id, $log);

        return ApiResponse::success([
            'odometer_log' => [
                'id' => $log->id,
                'reading' => (string) $log->reading,
                'previous_reading' => $log->previous_reading !== null ? (string) $log->previous_reading : null,
                'recorded_at' => DateValue::toIso8601($log->recorded_at),
                'source' => EnumValue::toString($log->source),
                'is_correction' => (bool) $log->is_correction,
            ],
        ], status: 201);
    }

    /** A driver sees only the vehicle they are assigned to now. */
    private function denyUnassignedDriver(Request $request, Vehicle $vehicle): ?JsonResponse
    {
        if (! $this->access->isDriver($request->user())) {
            return null;
        }
        $assigned = DriverVehicleAssignment::query()->where('vehicle_id', $vehicle->id)
            ->where('driver_id', $this->access->driverProfileId($request->user()))->whereNull('assigned_to')->exists();

        return $assigned ? null : ApiResponse::error('forbidden', 'Not your vehicle.', 403);
    }

    public function fuelMileage(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->access->canManageDiesel($request->user()) && ! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        if ($this->access->isDriver($request->user()) && ! $this->access->can($request->user(), 'diesel.manage.own')) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Vehicle::query()->findOrFail($vehicle);
        if ($deny = $this->denyUnassignedDriver($request, $model)) {
            return $deny;
        }
        $toEntryId = $request->filled('to_entry_id') ? $request->integer('to_entry_id') : null;

        try {
            $result = $this->mileageService->betweenFullTanks($model, $toEntryId);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        return ApiResponse::success(['fuel_mileage' => $result]);
    }
}
