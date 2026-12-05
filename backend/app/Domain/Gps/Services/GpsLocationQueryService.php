<?php

namespace App\Domain\Gps\Services;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Gps\Enums\GpsSessionStatus;
use App\Domain\Gps\Exceptions\GpsException;
use App\Domain\Gps\Models\GpsLocationPoint;
use App\Domain\Gps\Models\GpsTrackingSession;
use App\Domain\Gps\Models\GpsVehicleLatestLocation;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Trips\Models\Trip;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

final class GpsLocationQueryService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly GpsAccess $access,
        private readonly GpsTrackingStatusResolver $statusResolver,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listVehicles(int $companyId, User $user): array
    {
        $this->entitlements->assertFeature($companyId, 'gps.tracking');
        if (! $this->access->canRead($user)) {
            throw new GpsException('GPS read permission required.', 'gps_forbidden', 403);
        }

        $rows = GpsVehicleLatestLocation::query()
            ->where('company_id', $companyId)
            ->orderBy('vehicle_id')
            ->get();

        if ($this->access->isDriver($user) && ! $this->access->canManage($user)) {
            $driverId = $this->access->driverId($user);
            // Only positions this driver reported; never where someone else now drives the same vehicle.
            $sessionIds = GpsTrackingSession::query()
                ->where('company_id', $companyId)
                ->where('driver_id', $driverId)
                ->pluck('id')
                ->all();
            $rows = $rows->whereIn('session_id', $sessionIds);
        }

        return $rows->map(fn (GpsVehicleLatestLocation $row) => $this->serializeLatest($row))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function latestForVehicle(int $companyId, User $user, int $vehicleId): array
    {
        $this->entitlements->assertFeature($companyId, 'gps.tracking');
        $this->assertCanReadVehicle($companyId, $user, $vehicleId);

        $latest = GpsVehicleLatestLocation::query()
            ->where('company_id', $companyId)
            ->where('vehicle_id', $vehicleId)
            ->first();

        if ($latest !== null && $this->access->isDriver($user) && ! $this->access->canManage($user)
            && ! GpsTrackingSession::query()->whereKey($latest->session_id)->where('user_id', $user->id)->exists()) {
            $latest = null;
        }

        if ($latest === null) {
            throw new GpsException('No location available for vehicle.', 'gps_location_missing', 404);
        }

        return $this->serializeLatest($latest);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{points: LengthAwarePaginator, observed_distance_m: string|null, distance_notes: list<string>, distance_excluded: array{accuracy: int, speed: int, timestamp: int, jump: int, gap: int}}
     */
    public function history(int $companyId, User $user, array $filters): array
    {
        $this->entitlements->assertFeature($companyId, 'gps.tracking');
        if (! $this->access->canHistory($user) && ! ($this->access->isDriver($user) && $this->access->canTrack($user))) {
            throw new GpsException('GPS history permission required.', 'gps_forbidden', 403);
        }

        $from = isset($filters['from']) ? Carbon::parse((string) $filters['from'])->utc() : now()->subDay();
        $to = isset($filters['to']) ? Carbon::parse((string) $filters['to'])->utc() : now();
        $maxDays = (int) config('gps.history_max_days', 31);
        if ($from->diffInDays($to) > $maxDays) {
            throw new GpsException(
                'History range exceeds configured maximum.',
                'gps_history_range_exceeded',
                422,
                ['max_days' => $maxDays],
            );
        }

        $query = GpsLocationPoint::query()
            ->where('company_id', $companyId)
            ->where('ingest_status', 'accepted')
            ->whereBetween('recorded_at', [$from, $to])
            ->orderBy('recorded_at')
            ->orderBy('id');

        if (! empty($filters['vehicle_id'])) {
            $vehicleId = (int) $filters['vehicle_id'];
            $this->assertCanReadVehicle($companyId, $user, $vehicleId);
            $query->where('vehicle_id', $vehicleId);
        } elseif (! empty($filters['trip_id'])) {
            $tripId = (int) $filters['trip_id'];
            $trip = Trip::query()->where('company_id', $companyId)->whereKey($tripId)->first();
            if ($trip === null) {
                throw new GpsException('Trip not found.', 'gps_trip_not_found', 404);
            }
            if ($this->access->isDriver($user) && (int) $trip->driver_id !== (int) $this->access->driverId($user)) {
                throw new GpsException('Not allowed to view this trip route.', 'gps_forbidden', 403);
            }
            $query->where('trip_id', $tripId);
        } elseif (! empty($filters['session_id'])) {
            $session = GpsTrackingSession::query()
                ->where('company_id', $companyId)
                ->whereKey((int) $filters['session_id'])
                ->first();
            if ($session === null) {
                throw new GpsException('Session not found.', 'gps_session_not_found', 404);
            }
            if ($this->access->isDriver($user) && $session->user_id !== $user->id) {
                throw new GpsException('Not allowed to view this session.', 'gps_forbidden', 403);
            }
            $query->where('session_id', $session->id);
        } else {
            throw new GpsException('vehicle_id, trip_id, or session_id is required.', 'gps_history_filter_required', 422);
        }

        if ($this->access->isDriver($user) && ! $this->access->canManage($user)) {
            $query->where('driver_id', $this->access->driverId($user));
        }

        $pageSize = min(
            (int) ($filters['per_page'] ?? config('gps.history_page_size', 500)),
            (int) config('gps.history_page_size', 500),
        );

        // The whole range, not just the page being returned.
        $distance = $this->observedDistanceMeters((clone $query)->select(['id', 'recorded_at', 'latitude', 'longitude', 'horizontal_accuracy_m', 'speed_mps'])->cursor());
        $paginator = $query->paginate($pageSize);

        return [
            'points' => $paginator,
            'observed_distance_m' => $distance['meters'],
            'distance_notes' => $distance['notes'],
            'distance_excluded' => $distance['excluded'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function configuration(): array
    {
        return [
            'consent_policy_version' => config('gps.consent_policy_version'),
            'max_batch_size' => (int) config('gps.max_batch_size'),
            'max_accuracy_meters' => (float) config('gps.max_accuracy_meters'),
            'stale_after_seconds' => (int) config('gps.stale_after_seconds'),
            'moving_speed_mps' => (float) config('gps.moving_speed_mps'),
            'history_max_days' => (int) config('gps.history_max_days'),
            'history_page_size' => (int) config('gps.history_page_size'),
            'retention_days' => config('gps.retention_days'),
            'retention_purge_enabled' => (bool) config('gps.retention_purge_enabled'),
            'illustrative_mobile_intervals' => config('gps.illustrative_mobile_intervals'),
            'broadcast' => [
                'enabled' => (bool) config('gps.broadcast.enabled'),
                'channel_pattern' => 'private-gps.company.{companyId}.vehicle.{vehicleId}',
                'coalesce_seconds' => (int) config('gps.broadcast.coalesce_seconds'),
                'deployment_note' => 'Broadcast contracts exist; live WebSocket infrastructure is not claimed deployed unless BROADCAST_CONNECTION is configured and verified.',
            ],
            'polling_fallback' => [
                'latest_endpoint' => 'GET /gps/vehicles/{id}/latest',
                'suggested_interval_seconds' => (int) config('gps.stale_after_seconds') / 2,
            ],
            'sources' => config('gps.sources'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeLatest(GpsVehicleLatestLocation $row): array
    {
        $session = $row->session_id
            ? GpsTrackingSession::query()->find($row->session_id)
            : null;
        $status = $this->statusResolver->resolve($row, $session);

        return [
            'vehicle_id' => $row->vehicle_id,
            'registration_number' => Vehicle::query()->where('company_id', $row->company_id)->whereKey($row->vehicle_id)->value('registration_number'),
            'session_id' => $row->session_id,
            'trip_id' => $row->trip_id,
            'latitude' => (string) $row->latitude,
            'longitude' => (string) $row->longitude,
            'horizontal_accuracy_m' => $row->horizontal_accuracy_m !== null ? (string) $row->horizontal_accuracy_m : null,
            'speed_mps' => $row->speed_mps !== null ? (string) $row->speed_mps : null,
            'heading_deg' => $row->heading_deg !== null ? (string) $row->heading_deg : null,
            'altitude_m' => $row->altitude_m !== null ? (string) $row->altitude_m : null,
            'recorded_at' => $row->recorded_at?->toIso8601String(),
            'received_at' => $row->received_at?->toIso8601String(),
            'source' => $row->source,
            'tracking_status' => $status->value,
            'session_status' => $session?->status?->value,
            'is_live' => $status->value !== 'location_stale'
                && $session?->status === GpsSessionStatus::Active
                && $status->value !== 'tracking_stopped'
                && $status->value !== 'tracking_paused',
        ];
    }

    private function assertCanReadVehicle(int $companyId, User $user, int $vehicleId): void
    {
        if ($this->access->canRead($user)) {
            return;
        }
        if ($this->access->isDriver($user) && $this->access->canTrack($user)) {
            $owns = GpsTrackingSession::query()
                ->where('company_id', $companyId)
                ->where('vehicle_id', $vehicleId)
                ->where('user_id', $user->id)
                ->exists();
            if ($owns) {
                return;
            }
        }
        throw new GpsException('Not allowed to view this vehicle location.', 'gps_forbidden', 403);
    }

    /**
     * Distance from the positions that pass the configured quality rules. Rejected positions stay in
     * the history. This is never written to odometer or accounting mileage.
     *
     * @param  iterable<GpsLocationPoint>  $points  ordered by recorded_at
     * @return array{meters: string|null, notes: list<string>, excluded: array{accuracy: int, speed: int, timestamp: int, jump: int, gap: int}}
     */
    private function observedDistanceMeters(iterable $points): array
    {
        $maxAccuracy = (float) config('gps.distance.max_accuracy_m');
        $maxSpeed = (float) config('gps.distance.max_speed_mps');
        $maxGap = (int) config('gps.distance.max_gap_seconds');
        $minMove = (float) config('gps.distance.min_move_m');
        $excluded = ['accuracy' => 0, 'speed' => 0, 'timestamp' => 0, 'jump' => 0, 'gap' => 0];
        $total = 0.0;
        $segments = 0;
        $anchor = null;
        $lastSeen = null;

        foreach ($points as $point) {
            if ($point->horizontal_accuracy_m !== null && (float) $point->horizontal_accuracy_m > $maxAccuracy) {
                $excluded['accuracy']++;

                continue;
            }
            if ($point->speed_mps !== null && (float) $point->speed_mps > $maxSpeed) {
                $excluded['speed']++;

                continue;
            }
            if ($anchor === null) {
                [$anchor, $lastSeen] = [$point, $point->recorded_at];

                continue;
            }
            $dt = $lastSeen->diffInSeconds($point->recorded_at, false);
            if ($dt <= 0) {
                $excluded['timestamp']++;

                continue;
            }
            $meters = $this->haversineMeters((float) $anchor->latitude, (float) $anchor->longitude, (float) $point->latitude, (float) $point->longitude);
            $lastSeen = $point->recorded_at;
            if ($dt > $maxGap) {
                $excluded['gap']++;
                $anchor = $point;

                continue;
            }
            // Faster than possible since the last counted position: start again from here, count nothing.
            if ($meters / max(1.0, $anchor->recorded_at->diffInSeconds($point->recorded_at, false)) > $maxSpeed) {
                $excluded['jump']++;
                $anchor = $point;

                continue;
            }
            // Movement within GPS noise accumulates against the same anchor.
            if ($meters < $minMove) {
                continue;
            }
            $total += $meters;
            $segments++;
            $anchor = $point;
        }

        $notes = [
            'GPS-derived distance is observational only and separate from authoritative odometer/accounting mileage.',
            'Missing segments are not fabricated; large time/accuracy gaps reduce reliability.',
        ];

        return ['meters' => $segments === 0 ? null : number_format($total, 2, '.', ''), 'notes' => $notes, 'excluded' => $excluded];
    }

    private function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earth = 6371000.0;
        $φ1 = deg2rad($lat1);
        $φ2 = deg2rad($lat2);
        $Δφ = deg2rad($lat2 - $lat1);
        $Δλ = deg2rad($lon2 - $lon1);
        $a = sin($Δφ / 2) ** 2 + cos($φ1) * cos($φ2) * sin($Δλ / 2) ** 2;

        return 2 * $earth * asin(min(1.0, sqrt($a)));
    }
}
