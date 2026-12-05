<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Fuel\Models\FuelTankMovement;
use App\Domain\Fuel\Models\TripFuelReading;
use App\Domain\Fuel\Models\TripMileageSnapshot;
use App\Domain\Fuel\Models\VehicleMileageWarning;
use App\Domain\Fuel\Services\TripFuelMileageService;
use App\Domain\Fuel\Services\TripFuelReadingService;
use App\Domain\Fuel\Services\VehicleMileageConfigService;
use App\Domain\Fuel\Services\VehicleMileageReportService;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\Trip;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class TripMileageController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly OperationalAccess $access,
        private readonly TripFuelMileageService $mileage,
        private readonly TripFuelReadingService $readings,
        private readonly VehicleMileageConfigService $config,
        private readonly VehicleMileageReportService $reports,
    ) {}

    public function preview(Request $request, int $trip): JsonResponse
    {
        if ($deny = $this->denyRead($request, $trip)) {
            return $deny;
        }
        $data = $request->validate([
            'method' => ['nullable', 'string', 'in:tank_balance,full_tank_to_full_tank,purchased_fuel_estimate'],
        ]);
        $model = Trip::query()->where('company_id', (int) $this->tenant->companyId())->whereKey($trip)->firstOrFail();

        return ApiResponse::success([
            'mileage_preview' => $this->mileage->preview($model, $data),
        ]);
    }

    public function result(Request $request, int $trip): JsonResponse
    {
        if ($deny = $this->denyRead($request, $trip)) {
            return $deny;
        }
        $snap = $this->mileage->latestForTrip((int) $this->tenant->companyId(), $trip);
        if ($snap === null) {
            return ApiResponse::error('not_found', 'No mileage snapshot for trip.', 404);
        }

        return ApiResponse::success(['mileage_result' => $this->snapshotPayload($snap)]);
    }

    public function calculate(Request $request, int $trip): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }
        $data = $request->validate([
            'method' => ['nullable', 'string', 'in:tank_balance,full_tank_to_full_tank,purchased_fuel_estimate'],
            'force_new_version' => ['nullable', 'boolean'],
        ]);
        $model = Trip::query()->where('company_id', (int) $this->tenant->companyId())->whereKey($trip)->firstOrFail();
        try {
            $snap = $this->mileage->calculateAndStore($model, $request->user(), $data);
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['mileage_result' => $this->snapshotPayload($snap)], status: 201);
    }

    public function storeFuelReading(Request $request, int $trip): JsonResponse
    {
        if ($deny = $this->denyManageOrDriverOwn($request, $trip)) {
            return $deny;
        }
        $data = $request->validate([
            'opening_tank_litres' => ['nullable', 'numeric', 'min:0'],
            'closing_tank_litres' => ['nullable', 'numeric', 'min:0'],
            'requested_method' => ['nullable', 'string', 'in:tank_balance,full_tank_to_full_tank,purchased_fuel_estimate'],
            'opening_full_tank_diesel_entry_id' => ['nullable', 'integer'],
            'closing_full_tank_diesel_entry_id' => ['nullable', 'integer'],
            'opening_photo_attachment_id' => ['nullable', 'integer'],
            'closing_photo_attachment_id' => ['nullable', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
        ]);
        $model = Trip::query()->where('company_id', (int) $this->tenant->companyId())->whereKey($trip)->firstOrFail();
        try {
            $row = $this->readings->upsert($model, $data, $request->user());
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        return ApiResponse::success(['trip_fuel_reading' => $this->readingPayload($row)], status: 201);
    }

    public function showFuelReading(Request $request, int $trip): JsonResponse
    {
        if ($deny = $this->denyManageOrDriverOwn($request, $trip)) {
            return $deny;
        }
        Trip::query()->where('company_id', (int) $this->tenant->companyId())->whereKey($trip)->firstOrFail();
        $row = TripFuelReading::query()->where('company_id', (int) $this->tenant->companyId())->where('trip_id', $trip)->first();

        return ApiResponse::success(['trip_fuel_reading' => $row === null ? null : $this->readingPayload($row)]);
    }

    /** @return array<string, mixed> */
    private function readingPayload(TripFuelReading $row): array
    {
        return [
            'id' => $row->id,
            'trip_id' => $row->trip_id,
            'opening_tank_litres' => $row->opening_tank_known ? (string) $row->opening_tank_litres : null,
            'opening_tank_known' => $row->opening_tank_known,
            'closing_tank_litres' => $row->closing_tank_known ? (string) $row->closing_tank_litres : null,
            'closing_tank_known' => $row->closing_tank_known,
            'requested_method' => $row->requested_method,
            'opening_full_tank_diesel_entry_id' => $row->opening_full_tank_diesel_entry_id,
            'closing_full_tank_diesel_entry_id' => $row->closing_full_tank_diesel_entry_id,
            'opening_photo_attachment_id' => $row->opening_photo_attachment_id,
            'closing_photo_attachment_id' => $row->closing_photo_attachment_id,
        ];
    }

    public function indexTankMovements(Request $request): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }
        $data = $request->validate([
            'vehicle_id' => ['sometimes', 'integer'],
            'trip_id' => ['sometimes', 'integer'],
            'movement_type' => ['sometimes', 'string', 'in:transfer_in,transfer_out,drain,other'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = FuelTankMovement::query()->where('company_id', (int) $this->tenant->companyId())->orderByDesc('id');
        if (! empty($data['vehicle_id'])) {
            $query->where('vehicle_id', (int) $data['vehicle_id']);
        }
        if (! empty($data['trip_id'])) {
            $query->where('trip_id', (int) $data['trip_id']);
        }
        if (! empty($data['movement_type'])) {
            $query->where('movement_type', $data['movement_type']);
        }
        $page = $query->paginate((int) ($data['per_page'] ?? 25));
        $tripIds = collect($page->items())->pluck('trip_id')->filter()->unique()->values();
        $readings = TripFuelReading::query()->whereIn('trip_id', $tripIds)->get()->keyBy('trip_id');

        return ApiResponse::success([
            'fuel_tank_movements' => collect($page->items())->map(function (FuelTankMovement $row) use ($readings): array {
                $found = $row->trip_id ? $readings->get($row->trip_id) : null;
                $reading = $found instanceof TripFuelReading ? $found : null;
                $occurredAt = $row->getAttribute('occurred_at');

                return [
                    'id' => $row->id,
                    'vehicle_id' => $row->vehicle_id,
                    'trip_id' => $row->trip_id,
                    'movement_type' => $row->movement_type,
                    'litres' => (string) $row->litres,
                    'occurred_at' => $occurredAt instanceof \DateTimeInterface ? $occurredAt->format(\DateTimeInterface::ATOM) : null,
                    'notes' => $row->notes,
                    'client_uuid' => $row->client_uuid,
                    'opening_tank_litres' => $reading && $reading->opening_tank_known ? (string) $reading->opening_tank_litres : null,
                    'closing_tank_litres' => $reading && $reading->closing_tank_known ? (string) $reading->closing_tank_litres : null,
                    'opening_photo_attachment_id' => $reading?->opening_photo_attachment_id,
                    'closing_photo_attachment_id' => $reading?->closing_photo_attachment_id,
                ];
            })->all(),
        ], [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function storeTankMovement(Request $request): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'trip_id' => ['nullable', 'integer'],
            'movement_type' => ['required', 'string', 'in:transfer_in,transfer_out,drain,other'],
            'litres' => ['required', 'numeric', 'gt:0'],
            'occurred_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'client_uuid' => ['nullable', 'uuid'],
        ]);
        try {
            $row = $this->readings->recordMovement((int) $this->tenant->companyId(), $data, $request->user());
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        return ApiResponse::success([
            'fuel_tank_movement' => [
                'id' => $row->id,
                'movement_type' => $row->movement_type,
                'litres' => (string) $row->litres,
                'trip_id' => $row->trip_id,
            ],
        ], status: 201);
    }

    public function upsertVehicleConfig(Request $request, int $vehicle): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }
        $data = $request->validate([
            'preferred_method' => ['nullable', 'string', 'in:tank_balance,full_tank_to_full_tank,purchased_fuel_estimate'],
            'expected_km_per_litre' => ['nullable', 'numeric', 'gt:0'],
            'low_mileage_threshold_km_per_litre' => ['nullable', 'numeric', 'gt:0'],
            'tank_capacity_litres' => ['nullable', 'numeric', 'gt:0'],
            'warnings_enabled' => ['nullable', 'boolean'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date'],
        ]);
        try {
            $row = $this->config->upsert((int) $this->tenant->companyId(), $vehicle, $data, $request->user());
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        return ApiResponse::success(['vehicle_mileage_setting' => [
            'id' => $row->id,
            'vehicle_id' => $row->vehicle_id,
            'preferred_method' => $row->preferred_method,
            'expected_km_per_litre' => $row->expected_km_per_litre !== null ? (string) $row->expected_km_per_litre : null,
            'low_mileage_threshold_km_per_litre' => $row->low_mileage_threshold_km_per_litre !== null
                ? (string) $row->low_mileage_threshold_km_per_litre : null,
            'tank_capacity_litres' => $row->tank_capacity_litres !== null ? (string) $row->tank_capacity_litres : null,
            'warnings_enabled' => $row->warnings_enabled,
        ]], status: 201);
    }

    public function showVehicleConfig(Request $request, int $vehicle): JsonResponse
    {
        if ($deny = $this->denyReadVehicle($request)) {
            return $deny;
        }
        $row = $this->config->current((int) $this->tenant->companyId(), $vehicle);

        return ApiResponse::success([
            'vehicle_mileage_setting' => $row === null ? null : [
                'id' => $row->id,
                'preferred_method' => $row->preferred_method,
                'expected_km_per_litre' => $row->expected_km_per_litre !== null ? (string) $row->expected_km_per_litre : null,
                'low_mileage_threshold_km_per_litre' => $row->low_mileage_threshold_km_per_litre !== null
                    ? (string) $row->low_mileage_threshold_km_per_litre : null,
                'tank_capacity_litres' => $row->tank_capacity_litres !== null ? (string) $row->tank_capacity_litres : null,
                'warnings_enabled' => $row->warnings_enabled,
            ],
            'note' => 'Preferred method is optional per vehicle. No company-wide unapproved default is imposed.',
        ]);
    }

    public function fleetReport(Request $request): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $filters = $request->validate([
            'basis' => ['required', 'string', 'in:actual,estimated'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        try {
            $report = $this->reports->fleet((int) $this->tenant->companyId(), $filters['basis'], $filters);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        return ApiResponse::success(['fleet_mileage_report' => $report]);
    }

    public function vehicleReport(Request $request, int $vehicle): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'include_estimated' => ['nullable', 'boolean'],
        ]);

        return ApiResponse::success([
            'vehicle_mileage_report' => $this->reports->vehicleReport(
                (int) $this->tenant->companyId(),
                $vehicle,
                $filters,
            ),
        ]);
    }

    public function monthlyReport(Request $request, int $vehicle): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $data = $request->validate([
            'period_code' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        return ApiResponse::success([
            'monthly_mileage_report' => $this->reports->monthly(
                (int) $this->tenant->companyId(),
                $vehicle,
                $data['period_code'],
            ),
        ]);
    }

    public function yearlyReport(Request $request, int $vehicle): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        return ApiResponse::success([
            'yearly_mileage_report' => $this->reports->yearly(
                (int) $this->tenant->companyId(),
                $vehicle,
                (int) $data['year'],
            ),
        ]);
    }

    public function driverReport(Request $request, int $driver): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'driver_mileage_report' => $this->reports->driverReport(
                (int) $this->tenant->companyId(),
                $driver,
            ),
        ]);
    }

    public function warnings(Request $request, int $vehicle): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $rows = VehicleMileageWarning::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->where('vehicle_id', $vehicle)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (VehicleMileageWarning $w) => [
                'id' => $w->id,
                'trip_id' => $w->trip_id,
                'warning_type' => $w->warning_type,
                'observed_km_per_litre' => $w->observed_km_per_litre !== null ? (string) $w->observed_km_per_litre : null,
                'threshold_km_per_litre' => $w->threshold_km_per_litre !== null ? (string) $w->threshold_km_per_litre : null,
                'status' => $w->status,
                'from_verified_measurement' => $w->from_verified_measurement,
            ]);

        return ApiResponse::success(['mileage_warnings' => $rows]);
    }

    private function denyRead(Request $request, int $tripId): ?JsonResponse
    {
        $user = $request->user();
        if ($this->access->can($user, 'trips.read') || $this->access->can($user, 'trips.manage') || $this->access->can($user, 'reports.read')) {
            return null;
        }
        if ($this->access->can($user, 'trips.read.own') && $this->isOwnTrip($user, $tripId)) {
            return null;
        }

        return ApiResponse::error('forbidden', 'Permission required.', 403);
    }

    private function denyManage(Request $request): ?JsonResponse
    {
        if (! $this->access->can($request->user(), 'trips.manage') && ! $this->access->can($request->user(), 'diesel.manage')) {
            return ApiResponse::error('forbidden', 'Manage permission required.', 403);
        }

        return null;
    }

    private function denyManageOrDriverOwn(Request $request, int $tripId): ?JsonResponse
    {
        if ($this->denyManage($request) === null) {
            return null;
        }
        $user = $request->user();
        if (($this->access->can($user, 'trips.read.own') || $this->access->can($user, 'diesel.manage.own'))
            && $this->isOwnTrip($user, $tripId)) {
            return null;
        }

        return ApiResponse::error('forbidden', 'Permission required.', 403);
    }

    /** The trip must be assigned to the signed-in user's own active driver profile. */
    private function isOwnTrip(User $user, int $tripId): bool
    {
        $driverId = $this->access->driverProfileId($user);

        return $driverId !== null && Trip::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->where('driver_id', $driverId)
            ->whereKey($tripId)
            ->exists();
    }

    private function denyReadVehicle(Request $request): ?JsonResponse
    {
        if ($this->access->can($request->user(), 'trips.read')
            || $this->access->can($request->user(), 'trips.manage')
            || $this->access->can($request->user(), 'masters.vehicles.read')
            || $this->access->can($request->user(), 'reports.read')) {
            return null;
        }

        return ApiResponse::error('forbidden', 'Permission required.', 403);
    }

    private function denyReports(Request $request): ?JsonResponse
    {
        if ($this->access->can($request->user(), 'reports.read')
            || $this->access->can($request->user(), 'reports.profit.read')
            || $this->access->can($request->user(), 'trips.manage')
            || $this->access->can($request->user(), 'accounting.read')) {
            return null;
        }

        return ApiResponse::error('forbidden', 'Reports permission required.', 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotPayload(TripMileageSnapshot $s): array
    {
        return [
            'id' => $s->id,
            'trip_id' => $s->trip_id,
            'vehicle_id' => $s->vehicle_id,
            'calculation_version' => $s->calculation_version,
            'measurement_method' => $s->measurement_method,
            'calculation_status' => $s->calculation_status,
            'is_estimated' => $s->is_estimated,
            'distance_km' => $s->distance_km !== null ? (string) $s->distance_km : null,
            'odometer_start_km' => $s->odometer_start_km !== null ? (string) $s->odometer_start_km : null,
            'odometer_end_km' => $s->odometer_end_km !== null ? (string) $s->odometer_end_km : null,
            'gps_observed_distance_km' => $s->gps_observed_distance_km !== null ? (string) $s->gps_observed_distance_km : null,
            'fuel_purchased_litres' => $s->fuel_purchased_litres !== null ? (string) $s->fuel_purchased_litres : null,
            'fuel_purchased_amount' => $s->fuel_purchased_amount !== null ? (string) $s->fuel_purchased_amount : null,
            'fuel_consumed_litres' => $s->fuel_consumed_litres !== null ? (string) $s->fuel_consumed_litres : null,
            'fuel_consumed_known' => $s->fuel_consumed_known,
            'km_per_litre' => $s->km_per_litre !== null ? (string) $s->km_per_litre : null,
            'purchased_cost_per_km' => $s->purchased_cost_per_km !== null ? (string) $s->purchased_cost_per_km : null,
            'low_mileage_warning' => $s->low_mileage_warning,
            'creates_expense_journal' => $s->creates_expense_journal,
            'data_completeness' => $s->data_completeness,
            'source_refs' => $s->source_refs,
            'result' => $s->result,
            'calculated_at' => DateValue::toIso8601($s->calculated_at),
        ];
    }
}
