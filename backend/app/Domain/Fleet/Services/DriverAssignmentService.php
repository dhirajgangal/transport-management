<?php

namespace App\Domain\Fleet\Services;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\DriverVehicleAssignment;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Gps\Services\GpsSessionService;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class DriverAssignmentService
{
    /**
     * Assign driver to vehicle. Closes overlapping open primary assignments.
     * Rule: one open primary assignment per vehicle; one open primary per driver.
     */
    public function assign(
        Vehicle $vehicle,
        Driver $driver,
        ?User $actor = null,
        ?CarbonInterface $from = null,
        bool $isPrimary = true,
        ?string $notes = null,
    ): DriverVehicleAssignment {
        if ($vehicle->company_id !== $driver->company_id) {
            throw new InvalidArgumentException('Vehicle and driver must belong to the same company.');
        }

        $from ??= now();

        return DB::transaction(function () use ($vehicle, $driver, $actor, $from, $isPrimary, $notes) {
            $gps = app(GpsSessionService::class);
            if ($isPrimary) {
                DriverVehicleAssignment::query()
                    ->where('vehicle_id', $vehicle->id)
                    ->whereNull('assigned_to')
                    ->where('is_primary', true)
                    ->lockForUpdate()
                    ->get()
                    ->each(function (DriverVehicleAssignment $open) use ($from, $gps, $vehicle): void {
                        $gps->stopForDriverVehicle(
                            (int) $vehicle->company_id,
                            (int) $open->driver_id,
                            (int) $open->vehicle_id,
                            'assignment_changed',
                        );
                        $open->forceFill(['assigned_to' => $from])->save();
                    });

                DriverVehicleAssignment::query()
                    ->where('driver_id', $driver->id)
                    ->whereNull('assigned_to')
                    ->where('is_primary', true)
                    ->lockForUpdate()
                    ->get()
                    ->each(function (DriverVehicleAssignment $open) use ($from, $gps, $driver): void {
                        $gps->stopForDriverVehicle(
                            (int) $driver->company_id,
                            (int) $open->driver_id,
                            (int) $open->vehicle_id,
                            'assignment_changed',
                        );
                        $open->forceFill(['assigned_to' => $from])->save();
                    });
            }

            return DriverVehicleAssignment::query()->create([
                'company_id' => $vehicle->company_id,
                'vehicle_id' => $vehicle->id,
                'driver_id' => $driver->id,
                'assigned_from' => $from,
                'assigned_to' => null,
                'is_primary' => $isPrimary,
                'notes' => $notes,
                'created_by' => $actor?->id,
            ]);
        });
    }

    public function unassign(Vehicle $vehicle, ?User $actor = null, ?CarbonInterface $at = null): ?DriverVehicleAssignment
    {
        $at ??= now();

        return DB::transaction(function () use ($vehicle, $at) {
            $open = DriverVehicleAssignment::query()
                ->where('vehicle_id', $vehicle->id)
                ->whereNull('assigned_to')
                ->where('is_primary', true)
                ->lockForUpdate()
                ->first();

            if ($open === null) {
                return null;
            }

            app(GpsSessionService::class)->stopForDriverVehicle(
                (int) $vehicle->company_id,
                (int) $open->driver_id,
                (int) $open->vehicle_id,
                'assignment_unassigned',
            );

            $open->forceFill(['assigned_to' => $at])->save();

            return $open->fresh();
        });
    }
}
