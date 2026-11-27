<?php

namespace App\Domain\Gps\Services;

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
            $vehicleIds = GpsTrackingSession::query()
                ->where('company_id', $companyId)
                ->where('driver_id', $driverId)
                ->pluck('vehicle_id')
                ->all();
            $rows = $rows->whereIn('vehicle_id', $vehicleIds);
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

        if ($latest === null) {
            throw new GpsException('No location available for vehicle.', 'gps_location_missing', 404);
        }

        return $this->serializeLatest($latest);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{points: LengthAwarePaginator, observed_distance_m: string|null, distance_notes: list<string>}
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

        $paginator = $query->paginate($pageSize);
        $distance = $this->observedDistanceMeters($paginator->getCollection()->all());

        return [
            'points' => $paginator,
            'observed_distance_m' => $distance['meters'],
            'distance_notes' => $distance['notes'],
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
     * Haversine observed distance between consecutive accepted points. Gaps and accuracy limit trust.
     *
     * @param  list<GpsLocationPoint>  $points
     * @return array{meters: string|null, notes: list<string>}
     */
    private function observedDistanceMeters(array $points): array
    {
        $notes = [
            'GPS-derived distance is observational only and separate from authoritative odometer/accounting mileage.',
            'Missing segments are not fabricated; large time/accuracy gaps reduce reliability.',
        ];
        if (count($points) < 2) {
            return ['meters' => null, 'notes' => $notes];
        }

        $total = 0.0;
        $gapSkips = 0;
        for ($i = 1, $n = count($points); $i < $n; $i++) {
            $prev = $points[$i - 1];
            $curr = $points[$i];
            $dt = $prev->recorded_at->diffInSeconds($curr->recorded_at, false);
            if ($dt > (int) config('gps.stale_after_seconds', 300) * 2) {
                $gapSkips++;

                continue;
            }
            $total += $this->haversineMeters(
                (float) $prev->latitude,
                (float) $prev->longitude,
                (float) $curr->latitude,
                (float) $curr->longitude,
            );
        }
        if ($gapSkips > 0) {
            $notes[] = "Skipped {$gapSkips} segment(s) due to large time gaps.";
        }

        return ['meters' => number_format($total, 2, '.', ''), 'notes' => $notes];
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
