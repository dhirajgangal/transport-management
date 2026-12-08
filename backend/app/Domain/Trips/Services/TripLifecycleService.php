<?php

namespace App\Domain\Trips\Services;

use App\Domain\Fleet\Enums\DriverEmploymentStatus;
use App\Domain\Fleet\Enums\OdometerSource;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\DriverVehicleAssignment;
use App\Domain\Fleet\Models\Location;
use App\Domain\Fleet\Models\Material;
use App\Domain\Fleet\Models\Route;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Services\OdometerService;
use App\Domain\Fuel\Services\TripFuelMileageService;
use App\Domain\Fuel\Services\TripFuelReadingService;
use App\Domain\Gps\Services\GpsSessionService;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Exceptions\CodedInvalidArgumentException;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripLoad;
use App\Domain\Trips\Models\TripStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Trip CRUD helpers + authorized lifecycle transitions (ADR-019).
 * Active operational overlap hard-blocked per ADR-029 (`in_progress` only).
 */
final class TripLifecycleService
{
    public function __construct(
        private readonly TripNumberGenerator $tripNumbers,
        private readonly OdometerService $odometerService,
        private readonly TripOverlapGuard $overlapGuard,
        private readonly TripLoadService $loadService,
        private readonly TripFuelReadingService $fuelReadings,
        private readonly TripFuelMileageService $tripMileage,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor, int $companyId): Trip
    {
        $this->assertChoicesExist($data);

        return DB::transaction(function () use ($data, $actor, $companyId) {
            $trip = Trip::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $data['client_uuid'] ?? null,
                'trip_number' => $this->tripNumbers->next($companyId),
                'status' => TripStatus::Draft,
                'branch_id' => $data['branch_id'] ?? null,
                'party_id' => $data['party_id'] ?? null,
                'route_id' => $data['route_id'] ?? null,
                'material_id' => $data['material_id'] ?? null,
                'origin_location_id' => $data['origin_location_id'] ?? null,
                'destination_location_id' => $data['destination_location_id'] ?? null,
                'planned_start_date' => $data['planned_start_date'] ?? null,
                'planned_end_date' => $data['planned_end_date'] ?? null,
                'material_quantity' => $data['material_quantity'] ?? null,
                'material_unit' => $data['material_unit'] ?? null,
                'payment_method' => $data['payment_method'] ?? null,
                'loading_details' => $data['loading_details'] ?? null,
                'unloading_details' => $data['unloading_details'] ?? null,
                'freight_amount' => isset($data['freight_amount'])
                    ? Money::normalize((string) $data['freight_amount'])
                    : '0.00',
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->refreshSnapshots($trip);
            $this->recordHistory($trip, null, TripStatus::Draft, $actor, 'Trip created');

            $fresh = $trip->fresh();
            if ($fresh !== null && ((float) ($fresh->freight_amount ?? 0) > 0 || $fresh->party_id !== null)) {
                $this->loadService->backfillLegacyLoad($fresh, $actor);
            }

            if (! empty($data['vehicle_id']) && ! empty($data['driver_id'])) {
                return $this->assign(
                    $trip->fresh(),
                    (int) $data['vehicle_id'],
                    (int) $data['driver_id'],
                    $actor,
                );
            }

            return $trip->fresh(['loads', 'stops']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Trip $trip, array $data, User $actor): Trip
    {
        if ($trip->status->isTerminal()) {
            throw new InvalidArgumentException('Terminal trips cannot be updated.');
        }

        $needsReason = in_array($trip->status, [
            TripStatus::InProgress,
            TripStatus::Completed,
        ], true) || $trip->status === TripStatus::Verified;

        if ($needsReason && empty($data['correction_reason'])) {
            throw new InvalidArgumentException('Correction reason is required for this trip status.');
        }

        $this->assertChoicesExist($data);

        return DB::transaction(function () use ($trip, $data, $actor) {
            $fields = [
                'branch_id', 'party_id', 'route_id', 'material_id',
                'origin_location_id', 'destination_location_id',
                'planned_start_date', 'planned_end_date', 'notes',
                'material_quantity', 'material_unit', 'payment_method',
                'loading_details', 'unloading_details',
            ];

            foreach ($fields as $field) {
                if (array_key_exists($field, $data)) {
                    $trip->{$field} = $data[$field];
                }
            }

            if (array_key_exists('freight_amount', $data)) {
                $trip->freight_amount = Money::normalize((string) $data['freight_amount']);
            }

            if (! empty($data['correction_reason'])) {
                $trip->last_correction_reason = $data['correction_reason'];
            }

            $this->correctOdometer($trip, $data, $actor);

            $trip->updated_by = $actor->id;
            $trip->save();
            $this->refreshSnapshots($trip);

            // Legacy clients updating trip freight keep a single compatibility load in sync.
            $loadCount = $trip->loads()->count();
            if (array_key_exists('freight_amount', $data) || array_key_exists('party_id', $data)) {
                if ($loadCount === 0) {
                    $this->loadService->backfillLegacyLoad($trip->fresh(), $actor);
                } elseif ($loadCount === 1) {
                    /** @var TripLoad|null $legacy */
                    $legacy = $trip->loads()->orderBy('sequence')->first();
                    if ($legacy instanceof TripLoad && ($legacy->is_legacy_single_load || $trip->legacy_freight_mode)) {
                        $this->loadService->update($legacy, array_filter([
                            'freight_basis' => 'fixed',
                            'freight_amount' => array_key_exists('freight_amount', $data)
                                ? Money::normalize((string) $data['freight_amount'])
                                : null,
                            'party_id' => array_key_exists('party_id', $data) ? $data['party_id'] : null,
                        ], static fn ($v) => $v !== null), $actor);
                    }
                }
            }

            return $trip->fresh(['loads', 'stops']);
        });
    }

    public function assign(Trip $trip, int $vehicleId, int $driverId, User $actor): Trip
    {
        return DB::transaction(function () use ($trip, $vehicleId, $driverId, $actor) {
            $trip = Trip::query()->whereKey($trip->id)->lockForUpdate()->firstOrFail();

            if (! in_array($trip->status, [TripStatus::Draft, TripStatus::Assigned], true)) {
                throw new InvalidArgumentException('Trip can only be assigned from draft or assigned status.');
            }

            $vehicle = Vehicle::query()->findOrFail($vehicleId);
            $driver = Driver::query()->findOrFail($driverId);

            if ($vehicle->status !== MasterStatus::Active) {
                throw new CodedInvalidArgumentException('vehicle_inactive', 'Vehicle must be active.', 'vehicle_id');
            }

            if ($driver->employment_status !== DriverEmploymentStatus::Active) {
                throw new CodedInvalidArgumentException('driver_inactive', 'Driver must be active.', 'driver_id');
            }

            $openAssignment = DriverVehicleAssignment::query()
                ->where('vehicle_id', $vehicle->id)
                ->where('driver_id', $driver->id)
                ->whereNull('assigned_to')
                ->exists();

            if (! $openAssignment) {
                // One of them already linked elsewhere is a different thing to fix from neither being linked.
                $linkedElsewhere = DriverVehicleAssignment::query()
                    ->whereNull('assigned_to')
                    ->where(fn ($link) => $link->where('vehicle_id', $vehicle->id)->orWhere('driver_id', $driver->id))
                    ->exists();

                throw $linkedElsewhere
                    ? new CodedInvalidArgumentException('assignment_conflict', 'This vehicle or driver is linked to someone else. Link this driver to this vehicle first.', 'driver_id')
                    : new CodedInvalidArgumentException('driver_not_linked', 'This driver is not linked to this vehicle. Link them first.', 'driver_id');
            }

            // Overlap is enforced on start (ADR-029), not on assign — multiple assigned drafts allowed.

            $from = $trip->status;
            $trip->fill([
                'vehicle_id' => $vehicle->id,
                'driver_id' => $driver->id,
                'status' => TripStatus::Assigned,
                'assigned_at' => $trip->assigned_at ?? now(),
                'updated_by' => $actor->id,
            ]);
            $trip->save();
            $this->refreshSnapshots($trip);

            if ($from !== TripStatus::Assigned) {
                $this->recordHistory($trip, $from, TripStatus::Assigned, $actor, 'Vehicle/driver assigned');
            }

            return $trip->fresh(['vehicle', 'driver', 'party']);
        });
    }

    public function start(Trip $trip, User $actor, ?string $odometerStart = null, ?string $reason = null): Trip
    {
        return $this->transition($trip, TripStatus::InProgress, $actor, $reason, function (Trip $locked) use ($odometerStart, $actor) {
            if ($locked->vehicle_id === null || $locked->driver_id === null) {
                throw new InvalidArgumentException('Trip must have vehicle and driver before start.');
            }

            $this->overlapGuard->assertCanStart($locked);

            $odometer = $odometerStart ?? (string) Vehicle::query()->findOrFail($locked->vehicle_id)->current_odometer;
            $locked->odometer_start = number_format((float) $odometer, 1, '.', '');
            $locked->started_at = now();

            $this->odometerService->record(
                Vehicle::query()->findOrFail($locked->vehicle_id),
                $locked->odometer_start,
                now(),
                OdometerSource::TripStart,
                $actor,
                $locked,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $fuelEvidence  Optional tank readings / method — missing evidence does not block completion.
     */
    public function complete(
        Trip $trip,
        User $actor,
        ?string $odometerEnd = null,
        ?string $reason = null,
        array $fuelEvidence = [],
    ): Trip {
        return $this->transition($trip, TripStatus::Completed, $actor, $reason, function (Trip $locked) use ($odometerEnd, $actor, $fuelEvidence) {
            if ($odometerEnd === null) {
                throw new InvalidArgumentException('End odometer is required to complete a trip.');
            }

            $odometer = Money::normalizeQuantity((string) $odometerEnd, 1);
            if ($locked->odometer_start !== null
                && bccomp($odometer, Money::normalizeQuantity((string) $locked->odometer_start, 1), 1) < 0) {
                throw new InvalidArgumentException('End odometer cannot be less than start odometer.');
            }

            $locked->odometer_end = $odometer;
            if ($locked->odometer_start !== null) {
                $locked->actual_distance = bcsub(
                    $odometer,
                    Money::normalizeQuantity((string) $locked->odometer_start, 1),
                    1,
                );
            }
            $locked->completed_at = now();

            $this->odometerService->record(
                Vehicle::query()->findOrFail($locked->vehicle_id),
                $odometer,
                now(),
                OdometerSource::TripEnd,
                $actor,
                $locked,
            );

            // Persist odometer fields before mileage calc (nested services re-query the trip).
            $locked->save();

            // Optional fuel evidence — never mandatory; never fabricate mileage; never block completion.
            if ($fuelEvidence !== []) {
                try {
                    $this->fuelReadings->upsert($locked, $fuelEvidence, $actor);
                    $method = $fuelEvidence['requested_method'] ?? $fuelEvidence['method'] ?? null;
                    $this->tripMileage->calculateAndStore($locked->fresh(), $actor, [
                        'method' => $method,
                        'force_new_version' => true,
                    ]);
                } catch (\Throwable) {
                    // Incomplete/optional mileage evidence must not roll back trip completion.
                }
            }
        });
    }

    public function verify(Trip $trip, User $actor, ?string $reason = null): Trip
    {
        return $this->transition($trip, TripStatus::Verified, $actor, $reason, function (Trip $locked) use ($actor) {
            $locked->verified_at = now();
            $locked->verified_by = $actor->id;
        });
    }

    public function cancel(Trip $trip, User $actor, string $reason): Trip
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Cancel reason is required.');
        }

        if ($trip->status === TripStatus::Verified) {
            throw new InvalidArgumentException('Verified trips cannot be cancelled.');
        }

        if ($trip->status === TripStatus::Cancelled) {
            return $trip;
        }

        return $this->transition($trip, TripStatus::Cancelled, $actor, $reason, function (Trip $locked) use ($actor, $reason) {
            $locked->cancelled_at = now();
            $locked->cancelled_by = $actor->id;
            $locked->cancel_reason = $reason;
            // Diesel/expenses remain; soft-cancel only.
        });
    }

    /**
     * @param  callable(Trip): void|null  $mutator
     */
    private function transition(
        Trip $trip,
        TripStatus $to,
        User $actor,
        ?string $reason,
        ?callable $mutator = null,
    ): Trip {
        return DB::transaction(function () use ($trip, $to, $actor, $reason, $mutator) {
            $locked = Trip::query()->whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! $from->canTransitionTo($to)) {
                throw new InvalidArgumentException(
                    sprintf('Invalid trip transition from %s to %s.', $from->value, $to->value),
                );
            }

            if ($mutator !== null) {
                $mutator($locked);
            }

            $locked->status = $to;
            $locked->updated_by = $actor->id;
            $locked->save();

            $this->recordHistory($locked, $from, $to, $actor, $reason);

            if (in_array($to, [TripStatus::Completed, TripStatus::Cancelled, TripStatus::Verified], true)) {
                app(GpsSessionService::class)->stopForTrip(
                    (int) $locked->company_id,
                    (int) $locked->id,
                    match ($to) {
                        TripStatus::Cancelled => 'trip_cancelled',
                        TripStatus::Verified => 'trip_verified',
                        default => 'trip_completed',
                    },
                );
            }

            return $locked->fresh(['vehicle', 'driver', 'party', 'route']);
        });
    }

    /**
     * A meter reading typed wrongly at start or finish can be corrected until the trip is verified.
     * The vehicle's odometer history keeps both the old and the corrected reading.
     *
     * @param  array<string, mixed>  $data
     */
    private function correctOdometer(Trip $trip, array $data, User $actor): void
    {
        $changes = [];
        foreach (['odometer_start', 'odometer_end'] as $field) {
            if (! isset($data[$field])) {
                continue;
            }
            $reading = number_format((float) $data[$field], 1, '.', '');
            if ($trip->{$field} !== null && $reading === number_format((float) $trip->{$field}, 1, '.', '')) {
                continue;
            }
            if ($trip->{$field} === null) {
                throw new InvalidArgumentException('There is no recorded odometer reading to correct yet.');
            }
            $trip->{$field} = $reading;
            $changes[$field] = $reading;
        }
        if ($changes === []) {
            return;
        }
        if ($trip->odometer_end !== null && (float) $trip->odometer_end < (float) $trip->odometer_start) {
            throw new InvalidArgumentException('End odometer cannot be less than start odometer.');
        }
        $vehicle = Vehicle::query()->findOrFail($trip->vehicle_id);
        foreach ($changes as $field => $reading) {
            $at = ($field === 'odometer_start' ? $trip->started_at : $trip->completed_at) ?? now();
            $this->odometerService->record($vehicle, $reading, $at, OdometerSource::Correction, $actor, $trip, true, (string) $data['correction_reason']);
        }
    }

    /**
     * Every chosen master must belong to this company and still exist; the refusal names its field.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertChoicesExist(array $data): void
    {
        $choices = [
            'vehicle_id' => Vehicle::class, 'driver_id' => Driver::class, 'party_id' => Party::class,
            'material_id' => Material::class, 'route_id' => Route::class,
            'origin_location_id' => Location::class, 'destination_location_id' => Location::class,
        ];
        foreach ($choices as $field => $model) {
            if (! empty($data[$field]) && ! $model::query()->whereKey((int) $data[$field])->exists()) {
                throw new CodedInvalidArgumentException('choice_missing', 'The selected record is no longer available. Choose again.', $field);
            }
        }
    }

    public function refreshSnapshots(Trip $trip): void
    {
        if ($trip->vehicle_id) {
            $vehicle = Vehicle::query()->find($trip->vehicle_id);
            $trip->vehicle_registration_snapshot = $vehicle?->registration_number;
        }

        if ($trip->driver_id) {
            $driver = Driver::query()->find($trip->driver_id);
            $trip->driver_name_snapshot = $driver?->name;
        }

        if ($trip->party_id) {
            $party = Party::query()->find($trip->party_id);
            $trip->party_name_snapshot = $party?->name;
        }

        if ($trip->route_id) {
            $route = Route::query()->with(['origin', 'destination'])->find($trip->route_id);
            $trip->route_name_snapshot = $route?->name;
            if ($route) {
                $trip->origin_name_snapshot = $route->origin?->name;
                $trip->destination_name_snapshot = $route->destination?->name;
                if ($trip->origin_location_id === null) {
                    $trip->origin_location_id = $route->origin_location_id;
                }
                if ($trip->destination_location_id === null) {
                    $trip->destination_location_id = $route->destination_location_id;
                }
            }
        }

        if ($trip->material_id) {
            $material = Material::query()->find($trip->material_id);
            $trip->material_name_snapshot = $material?->name;
        }

        if ($trip->origin_location_id && $trip->origin_name_snapshot === null) {
            $trip->origin_name_snapshot = Location::query()->find($trip->origin_location_id)?->name;
        }

        if ($trip->destination_location_id && $trip->destination_name_snapshot === null) {
            $trip->destination_name_snapshot = Location::query()->find($trip->destination_location_id)?->name;
        }

        $trip->save();
    }

    private function recordHistory(
        Trip $trip,
        ?TripStatus $from,
        TripStatus $to,
        User $actor,
        ?string $reason,
    ): void {
        TripStatusHistory::query()->create([
            'company_id' => $trip->company_id,
            'trip_id' => $trip->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'reason' => $reason,
            'changed_by' => $actor->id,
            'created_at' => now(),
        ]);
    }
}
