<?php

namespace App\Domain\Gps\Services;

use App\Domain\Fleet\Models\DriverVehicleAssignment;
use App\Domain\Gps\Enums\GpsSessionStatus;
use App\Domain\Gps\Exceptions\GpsException;
use App\Domain\Gps\Models\GpsTrackingEvent;
use App\Domain\Gps\Models\GpsTrackingSession;
use App\Domain\Gps\Models\GpsVehicleLatestLocation;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Sync\Services\SyncDeviceService;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class GpsSessionService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly SyncDeviceService $devices,
        private readonly GpsConsentService $consents,
        private readonly GpsAccess $access,
        private readonly GpsTrackingStatusResolver $statusResolver,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function start(int $companyId, User $user, array $data, int $deviceId): GpsTrackingSession
    {
        $this->entitlements->assertFeature($companyId, 'gps.tracking');
        if (! $this->access->canTrack($user)) {
            throw new GpsException('GPS track permission required.', 'gps_forbidden', 403);
        }

        $device = $this->devices->requireActive($companyId, $deviceId);
        if ($device->user_id !== $user->id) {
            throw new GpsException('Device does not belong to authenticated user.', 'gps_device_mismatch', 403);
        }

        $consent = $this->consents->requireActiveConsent($companyId, $user);
        $driverId = $this->access->driverId($user);
        if ($driverId === null) {
            throw new GpsException('Driver profile required to start tracking.', 'gps_driver_required', 403);
        }

        $vehicleId = (int) ($data['vehicle_id'] ?? 0);
        $tripId = isset($data['trip_id']) ? (int) $data['trip_id'] : null;
        $workContext = (string) ($data['work_context'] ?? 'active_trip');
        $source = (string) ($data['source'] ?? 'driver_smartphone');
        if (! in_array($source, config('gps.sources', ['driver_smartphone']), true)) {
            throw new GpsException('Unsupported GPS source.', 'gps_source_invalid', 422);
        }

        $this->assertAssignment($companyId, $driverId, $vehicleId);

        if ($workContext === 'active_trip') {
            if ($tripId === null) {
                throw new GpsException('Active trip required for tracking.', 'gps_trip_required', 422);
            }
            $trip = Trip::query()->where('company_id', $companyId)->whereKey($tripId)->first();
            if ($trip === null) {
                throw new GpsException('Trip not found.', 'gps_trip_not_found', 404);
            }
            if (! in_array($trip->status, [TripStatus::Assigned, TripStatus::InProgress], true)) {
                throw new GpsException(
                    'Trip is not in an approved active work state.',
                    'gps_trip_not_active',
                    422,
                    ['status' => $trip->status->value],
                );
            }
            if ((int) $trip->driver_id !== $driverId || (int) $trip->vehicle_id !== $vehicleId) {
                throw new GpsException('Trip assignment does not match driver/vehicle.', 'gps_trip_mismatch', 403);
            }
        } elseif ($workContext === 'authorized_work') {
            // Explicit alternate work context — still requires assignment + consent; not covert.
            $tripId = null;
        } else {
            throw new GpsException('Unsupported work context.', 'gps_work_context_invalid', 422);
        }

        return DB::transaction(function () use ($companyId, $user, $driverId, $vehicleId, $tripId, $device, $consent, $source, $workContext) {
            // One open session per driver.
            GpsTrackingSession::query()
                ->where('company_id', $companyId)
                ->where('driver_id', $driverId)
                ->whereIn('status', [GpsSessionStatus::Active->value, GpsSessionStatus::Paused->value])
                ->lockForUpdate()
                ->get()
                ->each(function (GpsTrackingSession $open) use ($user): void {
                    $open->forceFill([
                        'status' => GpsSessionStatus::Stopped,
                        'stopped_at' => now(),
                        'stop_reason' => 'superseded',
                    ])->save();
                    $this->recordEvent($open, 'session.stopped', $user, ['reason' => 'superseded']);
                });

            $session = GpsTrackingSession::query()->create([
                'company_id' => $companyId,
                'user_id' => $user->id,
                'driver_id' => $driverId,
                'vehicle_id' => $vehicleId,
                'trip_id' => $tripId,
                'sync_device_id' => $device->id,
                'consent_id' => $consent->id,
                'source' => $source,
                'status' => GpsSessionStatus::Active,
                'work_context' => $workContext,
                'started_at' => now(),
            ]);

            $this->recordEvent($session, 'session.started', $user);
            $this->audit->log('gps.session.started', $user, $companyId, $session);

            return $session;
        });
    }

    public function current(int $companyId, User $user): ?GpsTrackingSession
    {
        $query = GpsTrackingSession::query()
            ->where('company_id', $companyId)
            ->whereIn('status', [GpsSessionStatus::Active->value, GpsSessionStatus::Paused->value])
            ->orderByDesc('id');

        if ($this->access->isDriver($user) && ! $this->access->canManage($user)) {
            $query->where('user_id', $user->id);
        } elseif (! $this->access->canRead($user) && ! $this->access->canTrack($user)) {
            throw new GpsException('GPS read permission required.', 'gps_forbidden', 403);
        }

        return $query->first();
    }

    public function pause(int $companyId, User $user, int $sessionId): GpsTrackingSession
    {
        return $this->mutateStatus($companyId, $user, $sessionId, GpsSessionStatus::Paused, 'session.paused');
    }

    public function resume(int $companyId, User $user, int $sessionId): GpsTrackingSession
    {
        $session = $this->requireOwnedOpenSession($companyId, $user, $sessionId);
        if ($session->status !== GpsSessionStatus::Paused) {
            throw new GpsException('Only paused sessions can be resumed.', 'gps_session_not_paused', 422);
        }
        $this->consents->requireActiveConsent($companyId, $user);
        $this->devices->requireActive($companyId, (int) $session->sync_device_id);

        $session->forceFill([
            'status' => GpsSessionStatus::Active,
            'paused_at' => null,
        ])->save();
        $this->recordEvent($session, 'session.resumed', $user);
        $this->refreshLatestStatus($session);

        return $session->fresh() ?? $session;
    }

    public function stop(int $companyId, User $user, int $sessionId, ?string $reason = null): GpsTrackingSession
    {
        $session = $this->requireOwnedOpenSession($companyId, $user, $sessionId, true);
        $session->forceFill([
            'status' => GpsSessionStatus::Stopped,
            'stopped_at' => now(),
            'stop_reason' => $reason ?? 'user_stopped',
        ])->save();
        $this->recordEvent($session, 'session.stopped', $user, ['reason' => $reason ?? 'user_stopped']);
        $this->refreshLatestStatus($session);
        $this->audit->log('gps.session.stopped', $user, $companyId, $session);

        return $session->fresh() ?? $session;
    }

    public function stopForTrip(int $companyId, int $tripId, string $reason = 'trip_completed'): int
    {
        $count = 0;
        GpsTrackingSession::query()
            ->where('company_id', $companyId)
            ->where('trip_id', $tripId)
            ->whereIn('status', [GpsSessionStatus::Active->value, GpsSessionStatus::Paused->value])
            ->get()
            ->each(function (GpsTrackingSession $session) use ($reason, &$count): void {
                $session->forceFill([
                    'status' => GpsSessionStatus::Stopped,
                    'stopped_at' => now(),
                    'stop_reason' => $reason,
                ])->save();
                $this->recordEvent($session, 'session.stopped', null, ['reason' => $reason]);
                $this->refreshLatestStatus($session);
                $count++;
            });

        return $count;
    }

    public function stopForDevice(int $companyId, int $deviceId, string $reason = 'device_revoked'): int
    {
        $count = 0;
        GpsTrackingSession::query()
            ->where('company_id', $companyId)
            ->where('sync_device_id', $deviceId)
            ->whereIn('status', [GpsSessionStatus::Active->value, GpsSessionStatus::Paused->value])
            ->get()
            ->each(function (GpsTrackingSession $session) use ($reason, &$count): void {
                $session->forceFill([
                    'status' => GpsSessionStatus::Stopped,
                    'stopped_at' => now(),
                    'stop_reason' => $reason,
                ])->save();
                $this->recordEvent($session, 'session.stopped', null, ['reason' => $reason]);
                $this->refreshLatestStatus($session);
                $count++;
            });

        return $count;
    }

    public function stopForDriverVehicle(int $companyId, int $driverId, ?int $vehicleId, string $reason = 'assignment_changed'): int
    {
        $query = GpsTrackingSession::query()
            ->where('company_id', $companyId)
            ->where('driver_id', $driverId)
            ->whereIn('status', [GpsSessionStatus::Active->value, GpsSessionStatus::Paused->value]);
        if ($vehicleId !== null) {
            $query->where('vehicle_id', $vehicleId);
        }

        $count = 0;
        $query->get()->each(function (GpsTrackingSession $session) use ($reason, &$count): void {
            $session->forceFill([
                'status' => GpsSessionStatus::Stopped,
                'stopped_at' => now(),
                'stop_reason' => $reason,
            ])->save();
            $this->recordEvent($session, 'session.stopped', null, ['reason' => $reason]);
            $this->refreshLatestStatus($session);
            $count++;
        });

        return $count;
    }

    private function mutateStatus(
        int $companyId,
        User $user,
        int $sessionId,
        GpsSessionStatus $status,
        string $event,
    ): GpsTrackingSession {
        $session = $this->requireOwnedOpenSession($companyId, $user, $sessionId);
        if ($session->status === GpsSessionStatus::Stopped) {
            throw new GpsException('Session already stopped.', 'gps_session_stopped', 422);
        }
        $session->forceFill([
            'status' => $status,
            'paused_at' => $status === GpsSessionStatus::Paused ? now() : $session->paused_at,
        ])->save();
        $this->recordEvent($session, $event, $user);
        $this->refreshLatestStatus($session);

        return $session->fresh() ?? $session;
    }

    private function requireOwnedOpenSession(
        int $companyId,
        User $user,
        int $sessionId,
        bool $allowManage = false,
    ): GpsTrackingSession {
        $session = GpsTrackingSession::query()
            ->where('company_id', $companyId)
            ->whereKey($sessionId)
            ->first();
        if ($session === null) {
            throw new GpsException('Tracking session not found.', 'gps_session_not_found', 404);
        }

        $owns = $session->user_id === $user->id;
        if ($owns) {
            return $session;
        }
        // Manage may stop another user's session for operational safety; cannot grant/remote-consent.
        if ($allowManage && $this->access->canManage($user)) {
            return $session;
        }

        throw new GpsException('Not allowed to control this session.', 'gps_forbidden', 403);
    }

    private function assertAssignment(int $companyId, int $driverId, int $vehicleId): void
    {
        $open = DriverVehicleAssignment::query()
            ->where('company_id', $companyId)
            ->where('driver_id', $driverId)
            ->where('vehicle_id', $vehicleId)
            ->whereNull('assigned_to')
            ->exists();
        if (! $open) {
            throw new GpsException(
                'Driver is not currently assigned to this vehicle.',
                'gps_assignment_required',
                403,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordEvent(
        GpsTrackingSession $session,
        string $type,
        ?User $actor,
        array $payload = [],
    ): void {
        GpsTrackingEvent::query()->create([
            'company_id' => $session->company_id,
            'session_id' => $session->id,
            'event_type' => $type,
            'payload' => $payload,
            'actor_user_id' => $actor?->id,
            'occurred_at' => now(),
        ]);
    }

    private function refreshLatestStatus(GpsTrackingSession $session): void
    {
        $latest = GpsVehicleLatestLocation::query()
            ->where('company_id', $session->company_id)
            ->where('vehicle_id', $session->vehicle_id)
            ->first();
        if ($latest === null) {
            return;
        }
        $latest->forceFill([
            'tracking_status' => $this->statusResolver->resolve($latest, $session),
            'session_id' => $session->id,
        ])->save();
    }
}
