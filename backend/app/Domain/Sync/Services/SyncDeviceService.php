<?php

namespace App\Domain\Sync\Services;

use App\Domain\Gps\Services\GpsSessionService;
use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Sync\Models\SyncDevice;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Laravel\Sanctum\TransientToken;

final class SyncDeviceService
{
    public const PROTOCOL_VERSION = '1.0';

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function register(int $companyId, User $user, array $data, mixed $currentToken = null): SyncDevice
    {
        $deviceUuid = (string) $data['device_uuid'];
        $tokenId = null;
        // Sanctum::actingAs() may provide a mock token whose id is not persisted.
        if ($currentToken instanceof PersonalAccessToken
            && PersonalAccessToken::query()->whereKey($currentToken->id)->exists()) {
            $tokenId = $currentToken->id;
        }

        $device = SyncDevice::query()->updateOrCreate(
            [
                'company_id' => $companyId,
                'user_id' => $user->id,
                'device_uuid' => $deviceUuid,
            ],
            [
                'device_name' => $data['device_name'] ?? null,
                'platform' => $data['platform'] ?? null,
                'app_version' => $data['app_version'] ?? null,
                'protocol_version' => self::PROTOCOL_VERSION,
                'personal_access_token_id' => $tokenId,
                'status' => 'active',
                'revoked_at' => null,
                'revoked_by' => null,
                'revoke_reason' => null,
                'last_seen_at' => now(),
                'meta' => [
                    'subscription_hooks' => [
                        'entitlements_server_authoritative' => true,
                        'pending_ops_preserved_on_expiry' => true,
                        'billing_implemented' => true,
                        'live_gateway_enabled' => (bool) config('saas.live_gateway_enabled'),
                    ],
                ],
            ],
        );

        $this->auditLogger->log('sync.device.registered', $user, $companyId, $device);

        return $device;
    }

    public function revoke(int $companyId, int $deviceId, User $actor, ?string $reason = null): SyncDevice
    {
        $device = SyncDevice::query()
            ->where('company_id', $companyId)
            ->whereKey($deviceId)
            ->firstOrFail();

        if ($device->user_id !== $actor->id && ! $this->isOwnerActor($actor, $companyId)) {
            // Owners may revoke company devices; users revoke own.
            throw new SyncException('Not allowed to revoke this device.', 'sync_device_forbidden', 403);
        }

        $device->forceFill([
            'status' => 'revoked',
            'revoked_at' => now(),
            'revoked_by' => $actor->id,
            'revoke_reason' => $reason ?? 'revoked',
        ])->save();

        if ($device->personal_access_token_id) {
            PersonalAccessToken::query()->whereKey($device->personal_access_token_id)->delete();
        }

        app(GpsSessionService::class)->stopForDevice($companyId, (int) $device->id, 'device_revoked');

        $this->auditLogger->log('sync.device.revoked', $actor, $companyId, $device, [
            'reason' => $reason,
        ]);

        return $device;
    }

    public function requireActive(int $companyId, int $deviceId): SyncDevice
    {
        $device = SyncDevice::query()
            ->where('company_id', $companyId)
            ->whereKey($deviceId)
            ->firstOrFail();

        if (! $device->isActive()) {
            throw new SyncException('Sync device is revoked.', 'sync_device_revoked', 403);
        }

        $device->forceFill(['last_seen_at' => now()])->save();

        return $device;
    }

    public function touchFromToken(int $companyId, User $user, mixed $token): ?SyncDevice
    {
        if ($token instanceof TransientToken || ! ($token instanceof PersonalAccessToken)) {
            return SyncDevice::query()
                ->where('company_id', $companyId)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->orderByDesc('id')
                ->first();
        }

        return SyncDevice::query()
            ->where('company_id', $companyId)
            ->where('personal_access_token_id', $token->id)
            ->where('status', 'active')
            ->first();
    }

    private function isOwnerActor(User $actor, int $companyId): bool
    {
        return $actor->memberships()
            ->where('company_id', $companyId)
            ->where('role', 'owner')
            ->where('status', 'active')
            ->exists();
    }
}
