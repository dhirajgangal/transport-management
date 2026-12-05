<?php

namespace App\Domain\Gps\Services;

use App\Domain\Gps\Enums\GpsSessionStatus;
use App\Domain\Gps\Exceptions\GpsException;
use App\Domain\Gps\Models\GpsLocationPoint;
use App\Domain\Gps\Models\GpsTrackingConsent;
use App\Domain\Gps\Models\GpsTrackingSession;
use App\Domain\Gps\Models\GpsVehicleLatestLocation;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Sync\Services\SyncDeviceService;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class GpsLocationIngestService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly SyncDeviceService $devices,
        private readonly GpsAccess $access,
        private readonly GpsTrackingStatusResolver $statusResolver,
        private readonly GpsBroadcastService $broadcast,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $points
     * @return array{results: list<array<string, mixed>>, accepted: int, rejected: int, duplicates: int, conflicts: int}
     */
    public function ingestBatch(int $companyId, User $user, int $deviceId, array $points, ?int $sessionId = null): array
    {
        $this->entitlements->assertFeature($companyId, 'gps.tracking');
        if (! $this->access->canTrack($user)) {
            throw new GpsException('GPS track permission required.', 'gps_forbidden', 403);
        }

        $max = (int) config('gps.max_batch_size', 100);
        if (count($points) === 0) {
            throw new GpsException('Location batch cannot be empty.', 'gps_batch_empty', 422);
        }
        if (count($points) > $max) {
            throw new GpsException(
                'Location batch exceeds limit.',
                'gps_batch_too_large',
                422,
                ['max' => $max, 'count' => count($points)],
            );
        }

        $device = $this->devices->requireActive($companyId, $deviceId);
        if ($device->user_id !== $user->id) {
            throw new GpsException('Device does not belong to authenticated user.', 'gps_device_mismatch', 403);
        }

        $session = $this->resolveSession($companyId, $user, $sessionId, (int) $device->id);
        $this->assertSessionAcceptsLocations($companyId, $user, $session);

        $results = [];
        $accepted = 0;
        $rejected = 0;
        $duplicates = 0;
        $conflicts = 0;

        foreach ($points as $index => $raw) {
            try {
                $ack = $this->ingestOne($companyId, $session, $raw, $index);
                $results[] = $ack;
                match ($ack['status']) {
                    'accepted' => $accepted++,
                    'duplicate' => $duplicates++,
                    'conflict' => $conflicts++,
                    default => $rejected++,
                };
            } catch (GpsException $e) {
                $rejected++;
                $results[] = [
                    'index' => $index,
                    'client_location_uuid' => $raw['client_location_uuid'] ?? null,
                    'status' => 'rejected',
                    'reject_code' => $e->errorCode,
                    'message' => $e->getMessage(),
                ];
            }
        }

        return compact('results', 'accepted', 'rejected', 'duplicates', 'conflicts');
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function ingestOne(int $companyId, GpsTrackingSession $session, array $raw, int $index): array
    {
        $uuid = (string) ($raw['client_location_uuid'] ?? '');
        if ($uuid === '' || ! preg_match('/^[0-9a-fA-F-]{36}$/', $uuid)) {
            throw new GpsException('client_location_uuid must be a UUID.', 'gps_uuid_invalid', 422);
        }

        $validated = $this->validatePoint($raw);
        $hash = $this->payloadHash($validated);

        return DB::transaction(function () use ($companyId, $session, $uuid, $validated, $hash, $index) {
            $existing = GpsLocationPoint::query()
                ->where('company_id', $companyId)
                ->where('client_location_uuid', $uuid)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if (hash_equals($existing->payload_hash, $hash)) {
                    return [
                        'index' => $index,
                        'client_location_uuid' => $uuid,
                        'status' => 'duplicate',
                        'point_id' => $existing->id,
                        'message' => 'Identical payload already accepted.',
                    ];
                }

                return [
                    'index' => $index,
                    'client_location_uuid' => $uuid,
                    'status' => 'conflict',
                    'reject_code' => 'gps_uuid_payload_conflict',
                    'point_id' => $existing->id,
                    'message' => 'Same UUID with different payload.',
                ];
            }

            // Re-check session under lock — ended sessions reject new accepts but keep queued offline recoverable via ack.
            $lockedSession = GpsTrackingSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            // A point captured while the session ran may arrive after it ended (offline queue).
            $capturedBeforeStop = $lockedSession->status === GpsSessionStatus::Stopped
                && $lockedSession->stopped_at !== null
                && $validated['recorded_at']->gte($lockedSession->started_at->copy()->startOfSecond())
                && $validated['recorded_at']->lt($lockedSession->stopped_at);
            if (! $lockedSession->status->acceptsLocations() && ! $capturedBeforeStop) {
                $point = GpsLocationPoint::query()->create(array_merge($validated, [
                    'company_id' => $companyId,
                    'client_location_uuid' => $uuid,
                    'session_id' => $lockedSession->id,
                    'vehicle_id' => $lockedSession->vehicle_id,
                    'driver_id' => $lockedSession->driver_id,
                    'trip_id' => $lockedSession->trip_id,
                    'received_at' => now(),
                    'source' => $lockedSession->source,
                    'payload_hash' => $hash,
                    'ingest_status' => 'rejected',
                    'reject_code' => 'gps_session_not_accepting',
                    'is_latest_candidate' => false,
                ]));

                return [
                    'index' => $index,
                    'client_location_uuid' => $uuid,
                    'status' => 'rejected',
                    'reject_code' => 'gps_session_not_accepting',
                    'point_id' => $point->id,
                    'message' => 'Session ended or paused; point recorded as rejected for offline ack.',
                ];
            }

            $point = GpsLocationPoint::query()->create(array_merge($validated, [
                'company_id' => $companyId,
                'client_location_uuid' => $uuid,
                'session_id' => $lockedSession->id,
                'vehicle_id' => $lockedSession->vehicle_id,
                'driver_id' => $lockedSession->driver_id,
                'trip_id' => $lockedSession->trip_id,
                'received_at' => now(),
                'source' => $lockedSession->source,
                'payload_hash' => $hash,
                'ingest_status' => 'accepted',
                'is_latest_candidate' => true,
            ]));

            $updatedLatest = $this->maybeUpdateLatest($lockedSession, $point);

            DB::afterCommit(function () use ($lockedSession, $point, $updatedLatest): void {
                if ($updatedLatest) {
                    $this->broadcast->dispatchVehicleLocation($lockedSession, $point);
                }
            });

            return [
                'index' => $index,
                'client_location_uuid' => $uuid,
                'status' => 'accepted',
                'point_id' => $point->id,
                'updated_latest' => $updatedLatest,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function validatePoint(array $raw): array
    {
        if (! isset($raw['latitude'], $raw['longitude'], $raw['recorded_at'])) {
            throw new GpsException('latitude, longitude, and recorded_at are required.', 'gps_point_incomplete', 422);
        }

        $lat = (float) $raw['latitude'];
        $lng = (float) $raw['longitude'];
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw new GpsException('Coordinates out of range.', 'gps_coordinates_invalid', 422);
        }
        // Reject exact 0/0 fabricated zeros only when both provided as zeros without altitude? Keep 0,0 as suspicious but allowed with flag.
        $suspicious = abs($lat) < 0.0000001 && abs($lng) < 0.0000001;

        try {
            $recordedAt = Carbon::parse((string) $raw['recorded_at'])->utc();
        } catch (\Throwable) {
            throw new GpsException('recorded_at is invalid.', 'gps_timestamp_invalid', 422);
        }

        $maxAgeHours = (int) config('gps.max_point_age_hours', 72);
        $futureSkew = (int) config('gps.max_future_skew_seconds', 300);
        if ($recordedAt->lt(now()->subHours($maxAgeHours))) {
            throw new GpsException('recorded_at is too old.', 'gps_timestamp_too_old', 422);
        }
        if ($recordedAt->gt(now()->addSeconds($futureSkew))) {
            throw new GpsException('recorded_at is too far in the future.', 'gps_timestamp_future', 422);
        }

        $accuracy = array_key_exists('horizontal_accuracy_m', $raw) && $raw['horizontal_accuracy_m'] !== null
            ? (float) $raw['horizontal_accuracy_m']
            : null;
        if ($accuracy !== null) {
            $min = (float) config('gps.min_accuracy_meters', 0);
            $max = (float) config('gps.max_accuracy_meters', 5000);
            if ($accuracy < $min || $accuracy > $max) {
                throw new GpsException('horizontal_accuracy_m out of allowed range.', 'gps_accuracy_invalid', 422);
            }
        }

        $speed = array_key_exists('speed_mps', $raw) && $raw['speed_mps'] !== null ? (float) $raw['speed_mps'] : null;
        $heading = array_key_exists('heading_deg', $raw) && $raw['heading_deg'] !== null ? (float) $raw['heading_deg'] : null;
        $altitude = array_key_exists('altitude_m', $raw) && $raw['altitude_m'] !== null ? (float) $raw['altitude_m'] : null;

        if ($heading !== null && ($heading < 0 || $heading > 360)) {
            throw new GpsException('heading_deg out of range.', 'gps_heading_invalid', 422);
        }
        if ($speed !== null && $speed < 0) {
            throw new GpsException('speed_mps cannot be negative.', 'gps_speed_invalid', 422);
        }

        return [
            'latitude' => number_format($lat, 7, '.', ''),
            'longitude' => number_format($lng, 7, '.', ''),
            'horizontal_accuracy_m' => $accuracy !== null ? number_format($accuracy, 2, '.', '') : null,
            'speed_mps' => $speed !== null ? number_format($speed, 3, '.', '') : null,
            'heading_deg' => $heading !== null ? number_format($heading, 2, '.', '') : null,
            'altitude_m' => $altitude !== null ? number_format($altitude, 2, '.', '') : null,
            'recorded_at' => $recordedAt,
            'meta' => [
                'suspicious_null_island' => $suspicious,
                // Heuristic only — not reliable spoof detection.
                'implausible_flag' => $suspicious || ($speed !== null && $speed > 90),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function payloadHash(array $validated): string
    {
        $canonical = [
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'horizontal_accuracy_m' => $validated['horizontal_accuracy_m'],
            'speed_mps' => $validated['speed_mps'],
            'heading_deg' => $validated['heading_deg'],
            'altitude_m' => $validated['altitude_m'],
            'recorded_at' => $validated['recorded_at'] instanceof Carbon
                ? $validated['recorded_at']->toIso8601String()
                : (string) $validated['recorded_at'],
        ];

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
    }

    private function maybeUpdateLatest(GpsTrackingSession $session, GpsLocationPoint $point): bool
    {
        $latest = GpsVehicleLatestLocation::query()
            ->where('company_id', $session->company_id)
            ->where('vehicle_id', $session->vehicle_id)
            ->lockForUpdate()
            ->first();

        if ($latest !== null && $point->recorded_at <= $latest->recorded_at) {
            // Out-of-order / late historical point must not overwrite newest location.
            $point->forceFill(['is_latest_candidate' => false])->save();

            return false;
        }

        $tmp = new GpsVehicleLatestLocation([
            'recorded_at' => $point->recorded_at,
            'speed_mps' => $point->speed_mps,
            'session_id' => $session->id,
        ]);
        $status = $this->statusResolver->resolve($tmp, $session);

        $attrs = [
            'company_id' => $session->company_id,
            'vehicle_id' => $session->vehicle_id,
            'session_id' => $session->id,
            'point_id' => $point->id,
            'trip_id' => $session->trip_id,
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'horizontal_accuracy_m' => $point->horizontal_accuracy_m,
            'speed_mps' => $point->speed_mps,
            'heading_deg' => $point->heading_deg,
            'altitude_m' => $point->altitude_m,
            'recorded_at' => $point->recorded_at,
            'received_at' => $point->received_at,
            'source' => $point->source,
            'tracking_status' => $status,
        ];

        if ($latest === null) {
            GpsVehicleLatestLocation::query()->create($attrs);
        } else {
            $latest->forceFill($attrs)->save();
        }

        return true;
    }

    private function resolveSession(int $companyId, User $user, ?int $sessionId, int $deviceId): GpsTrackingSession
    {
        $query = GpsTrackingSession::query()->where('company_id', $companyId);
        if ($sessionId !== null) {
            $session = $query->whereKey($sessionId)->first();
        } else {
            $session = $query
                ->where('user_id', $user->id)
                ->where('sync_device_id', $deviceId)
                ->whereIn('status', [GpsSessionStatus::Active->value, GpsSessionStatus::Paused->value, GpsSessionStatus::Stopped->value])
                ->orderByDesc('id')
                ->first();
        }

        if ($session === null) {
            throw new GpsException('Tracking session not found.', 'gps_session_not_found', 404);
        }
        if ($session->user_id !== $user->id) {
            throw new GpsException('Session does not belong to user.', 'gps_forbidden', 403);
        }
        if ((int) $session->sync_device_id !== $deviceId) {
            throw new GpsException('Session device mismatch.', 'gps_device_mismatch', 403);
        }

        return $session;
    }

    private function assertSessionAcceptsLocations(int $companyId, User $user, GpsTrackingSession $session): void
    {
        $consent = GpsTrackingConsent::query()->whereKey($session->consent_id)->first();
        if ($consent === null || ! $consent->isActive() || $consent->user_id !== $user->id) {
            throw new GpsException('Active consent required for location ingest.', 'gps_consent_required', 403);
        }

        if ($session->trip_id !== null) {
            $trip = Trip::query()->where('company_id', $companyId)->whereKey($session->trip_id)->first();
            if ($trip === null || ! in_array($trip->status, [TripStatus::Assigned, TripStatus::InProgress], true)) {
                // Allow batch to proceed so individual points get per-point rejection acks when session stopped.
                if ($session->status->acceptsLocations()) {
                    $session->forceFill([
                        'status' => GpsSessionStatus::Stopped,
                        'stopped_at' => now(),
                        'stop_reason' => 'trip_not_active',
                    ])->save();
                }
            }
        }
    }
}
