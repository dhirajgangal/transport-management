<?php

namespace App\Domain\Trips\Services;

use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ADR-029: only one in_progress parent trip per vehicle.
 */
final class TripOverlapGuard
{
    /**
     * Statuses that represent an active operational round trip.
     *
     * @return list<TripStatus>
     */
    public static function activeOperationalStatuses(): array
    {
        return [TripStatus::InProgress];
    }

    public function assertCanStart(Trip $trip): void
    {
        if ($trip->vehicle_id === null) {
            throw new DomainConflictException(
                'validation_error',
                __('trips.overlap.vehicle_required'),
                [],
                422,
            );
        }

        $companyId = (int) $trip->company_id;
        $vehicleId = (int) $trip->vehicle_id;

        // Lock vehicle row within the caller's transaction to serialize concurrent starts.
        DB::table('vehicles')
            ->where('company_id', $companyId)
            ->where('id', $vehicleId)
            ->lockForUpdate()
            ->first();

        $conflicting = Trip::query()
            ->where('company_id', $companyId)
            ->where('vehicle_id', $vehicleId)
            ->where('id', '!=', $trip->id)
            ->whereIn('status', array_map(
                static fn (TripStatus $status): string => $status->value,
                self::activeOperationalStatuses(),
            ))
            ->lockForUpdate()
            ->get(['id', 'trip_number', 'status', 'vehicle_id', 'started_at']);

        if ($conflicting->isNotEmpty()) {
            $existing = $conflicting->first();

            throw new DomainConflictException(
                'trip_overlap_conflict',
                __('trips.overlap.active_exists', [
                    'trip_number' => $existing->trip_number,
                ]),
                [
                    'vehicle_id' => $vehicleId,
                    'active_trip_id' => $existing->id,
                    'active_trip_number' => $existing->trip_number,
                    'active_status' => $existing->status instanceof TripStatus
                        ? $existing->status->value
                        : (string) $existing->status,
                ],
            );
        }
    }

    /**
     * Report existing policy violations without mutating them.
     *
     * @return list<array{company_id: int, vehicle_id: int, trip_ids: list<int>, trip_numbers: list<string>}>
     */
    public function findViolations(?int $companyId = null): array
    {
        $query = Trip::query()
            ->withoutGlobalScopes()
            ->whereIn('status', array_map(
                static fn (TripStatus $status): string => $status->value,
                self::activeOperationalStatuses(),
            ))
            ->whereNotNull('vehicle_id')
            ->orderBy('company_id')
            ->orderBy('vehicle_id')
            ->orderBy('id');

        if ($companyId !== null) {
            $query->where('company_id', $companyId);
        }

        /** @var Collection<int, Trip> $trips */
        $trips = $query->get(['id', 'company_id', 'vehicle_id', 'trip_number', 'status']);

        $violations = [];

        foreach ($trips->groupBy(fn (Trip $t) => $t->company_id.'|'.$t->vehicle_id) as $group) {
            if ($group->count() < 2) {
                continue;
            }

            $first = $group->first();
            $violations[] = [
                'company_id' => (int) $first->company_id,
                'vehicle_id' => (int) $first->vehicle_id,
                'trip_ids' => $group->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'trip_numbers' => $group->pluck('trip_number')->values()->all(),
            ];
        }

        return $violations;
    }
}
