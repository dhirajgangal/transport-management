<?php

namespace App\Domain\Sync\Enums;

/**
 * Explicit offline operation allowlist. No generic model writes.
 * Financial journals / settlements / closing / distribution are never allowed here.
 */
enum SyncOperationType: string
{
    case TripCreate = 'trip.create';
    case TripStart = 'trip.start';
    case TripComplete = 'trip.complete';
    case TripCancel = 'trip.cancel';
    case TripLoadCreate = 'trip_load.create';
    case DieselCreate = 'diesel.create';
    case TripExpenseCreate = 'trip_expense.create';
    case VehicleExpenseEnter = 'vehicle_expense.enter';
    case OdometerCreate = 'odometer.create';
    case TripAdvanceCreate = 'trip_advance.create';

    /**
     * @return list<string>
     */
    public static function allowlist(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }

    public function isAllowedOffline(): bool
    {
        return in_array($this->value, self::allowlist(), true);
    }
}
