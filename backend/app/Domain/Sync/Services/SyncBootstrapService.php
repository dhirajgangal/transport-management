<?php

namespace App\Domain\Sync\Services;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Sync\Models\SyncChangeLog;
use App\Domain\Sync\Models\SyncDevice;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Models\User;

final class SyncBootstrapService
{
    public function __construct(
        private readonly OperationalAccess $ops,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function bootstrap(int $companyId, User $user, SyncDevice $device): array
    {
        $isDriver = $this->ops->isDriver($user);
        $cursor = (int) (SyncChangeLog::query()->where('company_id', $companyId)->max('id') ?? 0);

        $vehiclesQuery = Vehicle::query()->where('company_id', $companyId)->whereNull('deleted_at');
        $tripsQuery = Trip::query()->where('company_id', $companyId)
            ->whereIn('status', [
                TripStatus::Draft->value,
                TripStatus::Assigned->value,
                TripStatus::InProgress->value,
            ]);

        if ($isDriver) {
            $driver = Driver::query()->where('company_id', $companyId)->where('user_id', $user->id)->first();
            $driverId = $driver?->id;
            $vehiclesQuery->whereHas('assignments', function ($q) use ($driverId): void {
                $q->where('driver_id', $driverId)->whereNull('assigned_to');
            });
            $tripsQuery->where('driver_id', $driverId);
        }

        $vehicles = $vehiclesQuery->limit(200)->get(['id', 'uuid', 'registration_number', 'current_odometer']);
        $trips = $tripsQuery->limit(100)->get(['id', 'uuid', 'client_uuid', 'trip_number', 'status', 'vehicle_id', 'driver_id']);

        $categories = ExpenseCategory::query()
            ->where('company_id', $companyId)
            ->limit(100)
            ->get(['id', 'code', 'name', 'requires_custom_name', 'requires_description']);

        $pumps = FuelPump::query()
            ->where('company_id', $companyId)
            ->limit(50)
            ->get(['id', 'name', 'current_diesel_rate']);

        $device->forceFill(['last_pull_cursor' => $cursor])->save();

        return [
            'protocol_version' => SyncDeviceService::PROTOCOL_VERSION,
            'server_time' => now()->toIso8601String(),
            'cursor' => $cursor,
            'role' => $isDriver ? 'driver' : 'staff_or_owner',
            'subscription' => $this->entitlements->snapshot($companyId)->toArray(),
            'masters' => [
                // Needed to assign a trip offline; drivers never receive the driver list.
                'drivers' => $this->ops->canManageTrips($user)
                    ? Driver::query()->where('company_id', $companyId)->limit(200)->get(['id', 'name'])->toArray()
                    : [],
                'vehicles' => $vehicles->map(fn (Vehicle $v) => [
                    'id' => $v->id,
                    'uuid' => $v->uuid,
                    'registration_number' => $v->registration_number,
                    'current_odometer' => $v->current_odometer,
                ])->all(),
                'expense_categories' => $categories->toArray(),
                'fuel_pumps' => $isDriver
                    ? $pumps->map(fn (FuelPump $p) => ['id' => $p->id, 'name' => $p->name])->all()
                    : $pumps->toArray(),
            ],
            'trips' => array_map(static function (Trip $t) use ($isDriver): array {
                $row = [
                    'id' => $t->id,
                    'uuid' => $t->uuid,
                    'client_uuid' => $t->client_uuid,
                    'trip_number' => $t->trip_number,
                    'status' => EnumValue::toString($t->status) ?? 'unknown',
                    'vehicle_id' => $t->vehicle_id,
                    'driver_id' => $t->driver_id,
                ];
                // Never expose freight/profit to drivers in bootstrap.
                if (! $isDriver) {
                    $row['has_commercial'] = true;
                }

                return $row;
            }, $trips->all()),
            'financial_records_included' => false,
            'notes' => [
                'Offline calculations are provisional until server validation.',
                'Pending unsynchronized client operations must be retained across rebootstrap.',
            ],
        ];
    }
}
