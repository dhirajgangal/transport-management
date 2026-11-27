<?php

namespace App\Domain\Gps\Services;

use App\Domain\Gps\Enums\GpsConsentStatus;
use App\Domain\Gps\Enums\GpsSessionStatus;
use App\Domain\Gps\Exceptions\GpsException;
use App\Domain\Gps\Models\GpsTrackingConsent;
use App\Domain\Gps\Models\GpsTrackingEvent;
use App\Domain\Gps\Models\GpsTrackingSession;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Sync\Services\SyncDeviceService;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class GpsConsentService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly SyncDeviceService $devices,
        private readonly GpsAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function grant(int $companyId, User $user, array $data, ?int $deviceId = null): GpsTrackingConsent
    {
        $this->entitlements->assertFeature($companyId, 'gps.tracking');
        if (! $this->access->canTrack($user) && ! $this->access->canManage($user)) {
            throw new GpsException('GPS consent permission required.', 'gps_forbidden', 403);
        }

        $policy = (string) ($data['policy_version'] ?? config('gps.consent_policy_version'));
        $expected = (string) config('gps.consent_policy_version');
        if ($policy !== $expected) {
            throw new GpsException(
                'Consent policy version mismatch.',
                'gps_consent_policy_mismatch',
                422,
                ['expected' => $expected, 'provided' => $policy],
            );
        }

        if (empty($data['informed']) || $data['informed'] !== true) {
            throw new GpsException('Informed consent acknowledgement required.', 'gps_consent_required', 422);
        }

        $device = null;
        if ($deviceId !== null) {
            $device = $this->devices->requireActive($companyId, $deviceId);
            if ($device->user_id !== $user->id) {
                throw new GpsException('Device does not belong to user.', 'gps_device_mismatch', 403);
            }
        }

        // Owners/partners/admins cannot remotely grant consent for another user.
        return DB::transaction(function () use ($companyId, $user, $policy, $device, $data) {
            GpsTrackingConsent::query()
                ->where('company_id', $companyId)
                ->where('user_id', $user->id)
                ->where('status', GpsConsentStatus::Granted->value)
                ->whereNull('withdrawn_at')
                ->lockForUpdate()
                ->get()
                ->each(function (GpsTrackingConsent $prior): void {
                    $prior->forceFill([
                        'status' => GpsConsentStatus::Withdrawn,
                        'withdrawn_at' => now(),
                        'withdrawal_reason' => 'superseded',
                    ])->save();
                });

            $consent = GpsTrackingConsent::query()->create([
                'company_id' => $companyId,
                'user_id' => $user->id,
                'driver_id' => $this->access->driverId($user),
                'sync_device_id' => $device?->id,
                'policy_version' => $policy,
                'status' => GpsConsentStatus::Granted,
                'granted_at' => now(),
                'meta' => [
                    'informed' => true,
                    'client_note' => $data['note'] ?? null,
                ],
            ]);

            GpsTrackingEvent::query()->create([
                'company_id' => $companyId,
                'session_id' => null,
                'event_type' => 'consent.granted',
                'payload' => ['consent_id' => $consent->id, 'policy_version' => $policy],
                'actor_user_id' => $user->id,
                'occurred_at' => now(),
            ]);

            $this->audit->log('gps.consent.granted', $user, $companyId, $consent);

            return $consent;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function withdraw(int $companyId, User $user, array $data = []): GpsTrackingConsent
    {
        // Consent withdrawal is always allowed for the consenting user — no remote override path.
        $consent = GpsTrackingConsent::query()
            ->where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->where('status', GpsConsentStatus::Granted->value)
            ->whereNull('withdrawn_at')
            ->orderByDesc('id')
            ->first();

        if ($consent === null) {
            throw new GpsException('No active GPS consent to withdraw.', 'gps_consent_missing', 404);
        }

        return DB::transaction(function () use ($companyId, $user, $consent, $data) {
            $consent->forceFill([
                'status' => GpsConsentStatus::Withdrawn,
                'withdrawn_at' => now(),
                'withdrawal_reason' => $data['reason'] ?? 'user_withdrawn',
            ])->save();

            GpsTrackingSession::query()
                ->where('company_id', $companyId)
                ->where('user_id', $user->id)
                ->whereIn('status', [GpsSessionStatus::Active->value, GpsSessionStatus::Paused->value])
                ->lockForUpdate()
                ->get()
                ->each(function (GpsTrackingSession $session): void {
                    $session->forceFill([
                        'status' => GpsSessionStatus::Stopped,
                        'stopped_at' => now(),
                        'stop_reason' => 'consent_withdrawn',
                    ])->save();
                });

            GpsTrackingEvent::query()->create([
                'company_id' => $companyId,
                'session_id' => null,
                'event_type' => 'consent.withdrawn',
                'payload' => ['consent_id' => $consent->id],
                'actor_user_id' => $user->id,
                'occurred_at' => now(),
            ]);

            $this->audit->log('gps.consent.withdrawn', $user, $companyId, $consent, [
                'reason' => $data['reason'] ?? null,
            ]);

            return $consent->fresh() ?? $consent;
        });
    }

    public function requireActiveConsent(int $companyId, User $user): GpsTrackingConsent
    {
        $consent = GpsTrackingConsent::query()
            ->where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->where('status', GpsConsentStatus::Granted->value)
            ->whereNull('withdrawn_at')
            ->orderByDesc('id')
            ->first();

        if ($consent === null || ! $consent->isActive()) {
            throw new GpsException('Active GPS consent required.', 'gps_consent_required', 403);
        }

        $expected = (string) config('gps.consent_policy_version');
        if ($consent->policy_version !== $expected) {
            throw new GpsException(
                'Consent policy version outdated; re-consent required.',
                'gps_consent_policy_outdated',
                403,
                ['expected' => $expected, 'current' => $consent->policy_version],
            );
        }

        return $consent;
    }
}
