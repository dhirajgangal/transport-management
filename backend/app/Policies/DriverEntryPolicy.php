<?php

namespace App\Policies;

use App\Domain\Fleet\Models\DriverVehicleAssignment;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Models\Trip;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;

final class DriverEntryPolicy
{
    public function __construct(private readonly OperationalAccess $access) {}

    /** @param array<string, mixed> $data */
    public function authorizeDieselWrite(User $user, array $data, ?DieselEntry $entry = null): int
    {
        $driverId = $this->access->driverProfileId($user);
        $vehicleId = (int) ($data['vehicle_id'] ?? $entry?->vehicle_id);
        $tripId = $data['trip_id'] ?? $entry?->trip_id;
        $filledAt = Carbon::parse($data['filled_at'] ?? $entry->filled_at ?? now());
        if ($driverId === null || ! $this->access->can($user, 'diesel.manage.own')
            || (isset($data['driver_id']) && (int) $data['driver_id'] !== $driverId)
            || ($entry && ($entry->driver_id !== $driverId || $entry->vehicle_id !== $vehicleId))) {
            throw new AuthorizationException;
        }

        if ($entry && ! DieselEntry::visibleToDriver($driverId)->whereKey($entry->id)->exists()) {
            throw new AuthorizationException;
        }
        if ($tripId !== null && ! Trip::query()->whereKey($tripId)->where('driver_id', $driverId)
            ->where('vehicle_id', $vehicleId)->sharedLock()->first()) {
            throw new AuthorizationException;
        }

        // The same assignment must cover the original fill, the proposed fill, and now.
        $from = $filledAt->min(now());
        if ($entry?->filled_at instanceof CarbonInterface) {
            $from = $from->min($entry->filled_at);
        }
        $assignment = DriverVehicleAssignment::query()->where('vehicle_id', $vehicleId)
            ->where('driver_id', $driverId)->where('assigned_from', '<=', $from)
            ->whereNull('assigned_to')->sharedLock()->first();
        if (! $assignment || $filledAt->isFuture()) {
            throw new AuthorizationException;
        }

        return $driverId;
    }

    public function authorizeExpenseTrip(User $user, int $tripId): void
    {
        $driverId = $this->access->driverProfileId($user);
        $trip = Trip::query()->whereKey($tripId)->whereNotNull('driver_id')->where('driver_id', $driverId)->sharedLock()->first();
        if (! $trip || ! $this->access->can($user, 'expenses.manage.own')
            || ! DriverVehicleAssignment::query()->where('vehicle_id', $trip->vehicle_id)
                ->where('driver_id', $driverId)->whereNull('assigned_to')->where('assigned_from', '<=', now())->sharedLock()->first()) {
            throw new AuthorizationException;
        }
    }
}
