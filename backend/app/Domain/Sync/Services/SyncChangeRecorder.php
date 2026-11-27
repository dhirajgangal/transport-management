<?php

namespace App\Domain\Sync\Services;

use App\Domain\Sync\Models\SyncChangeLog;
use App\Domain\Sync\Models\SyncEntityMap;
use App\Models\User;

final class SyncChangeRecorder
{
    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function record(
        int $companyId,
        string $entityType,
        int $entityId,
        string $changeType,
        ?User $actor = null,
        ?array $payload = null,
        ?string $entityUuid = null,
        ?int $entityVersion = null,
        bool $driverVisible = false,
        ?int $visibleToUserId = null,
    ): SyncChangeLog {
        $version = $entityVersion;
        if ($version === null && $entityUuid !== null) {
            $map = SyncEntityMap::query()
                ->where('company_id', $companyId)
                ->where('entity_type', $entityType)
                ->where('client_entity_uuid', $entityUuid)
                ->first();
            $version = $map !== null ? (int) $map->entity_version : 1;
        }

        return SyncChangeLog::query()->create([
            'company_id' => $companyId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'entity_uuid' => $entityUuid,
            'entity_version' => $version ?? 1,
            'change_type' => $changeType,
            'payload' => $this->sanitizePayload($payload),
            'visible_to_user_id' => $visibleToUserId,
            'driver_visible' => $driverVisible,
            'actor_user_id' => $actor?->id,
            'occurred_at' => now(),
        ]);
    }

    public function bumpMapVersion(int $companyId, string $entityType, string $clientUuid, int $serverId, ?User $actor = null): int
    {
        $map = SyncEntityMap::query()->updateOrCreate(
            [
                'company_id' => $companyId,
                'entity_type' => $entityType,
                'client_entity_uuid' => $clientUuid,
            ],
            [
                'user_id' => $actor?->id,
                'server_entity_id' => $serverId,
                'entity_version' => 1,
            ],
        );

        if (! $map->wasRecentlyCreated) {
            $map->forceFill([
                'server_entity_id' => $serverId,
                'entity_version' => ((int) $map->entity_version) + 1,
            ])->save();
        }

        return (int) $map->fresh()->entity_version;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    private function sanitizePayload(?array $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        $hidden = [
            'freight_amount', 'profit', 'profit_amount', 'contribution_amount',
            'party_balance', 'pump_balance', 'partner_distribution', 'net_profit',
            'salary_amount', 'opening_balance', 'share_percent',
        ];

        foreach ($hidden as $key) {
            unset($payload[$key]);
        }

        return $payload;
    }
}
