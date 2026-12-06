<?php

namespace App\Policies;

use App\Domain\Fleet\Models\VehicleExpense;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/** Decides which operational records an uploaded file may be linked to. */
final class AttachmentTargetPolicy
{
    public const TYPES = [
        'trip' => Trip::class,
        'diesel_entry' => DieselEntry::class,
        'trip_expense' => TripExpense::class,
        'vehicle_expense' => VehicleExpense::class,
    ];

    public function __construct(
        private readonly OperationalAccess $access,
        private readonly DriverEntryPolicy $driverPolicy,
    ) {}

    /**
     * A record outside the active company is not found. Drivers may only link to records they may write.
     *
     * @param  key-of<self::TYPES>  $type
     */
    public function authorize(User $user, string $type, int $id): void
    {
        // Archived records stay linkable for the office; the driver checks below exclude them.
        $record = self::TYPES[$type]::query()->withoutGlobalScope(SoftDeletingScope::class)->findOrFail($id);

        if (! $this->access->isDriver($user)) {
            return;
        }

        $driverId = $this->access->driverProfileId($user);

        if ($record instanceof Trip && $driverId !== null && ! $record->trashed() && $record->driver_id === $driverId) {
            return;
        }
        if ($record instanceof DieselEntry && ! $record->trashed()) {
            $this->driverPolicy->authorizeDieselWrite($user, [], $record);

            return;
        }
        if ($record instanceof TripExpense && TripExpense::visibleToDriver($user, $driverId)->whereKey($record->id)->exists()) {
            $this->driverPolicy->authorizeExpenseTrip($user, $record->trip_id);

            return;
        }

        throw new AuthorizationException('This record is not yours to attach to.');
    }
}
