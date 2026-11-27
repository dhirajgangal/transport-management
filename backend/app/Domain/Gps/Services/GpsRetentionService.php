<?php

namespace App\Domain\Gps\Services;

use App\Domain\Gps\Models\GpsLocationPoint;
use App\Domain\Gps\Models\GpsTrackingEvent;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bounded retention purge. Disabled until GPS_RETENTION_DAYS + GPS_RETENTION_PURGE_ENABLED approved.
 */
final class GpsRetentionService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{enabled: bool, deleted_points: int, deleted_events: int, cutoff: string|null, reason?: string}
     */
    public function purgeExpired(?User $actor = null, ?int $companyId = null): array
    {
        if (! config('gps.retention_purge_enabled')) {
            return [
                'enabled' => false,
                'deleted_points' => 0,
                'deleted_events' => 0,
                'cutoff' => null,
                'reason' => 'retention_purge_disabled',
            ];
        }

        $days = config('gps.retention_days');
        if ($days === null || (int) $days <= 0) {
            return [
                'enabled' => false,
                'deleted_points' => 0,
                'deleted_events' => 0,
                'cutoff' => null,
                'reason' => 'retention_days_not_configured',
            ];
        }

        $cutoff = now()->subDays((int) $days);

        return DB::transaction(function () use ($cutoff, $companyId, $actor, $days) {
            $points = GpsLocationPoint::query()->where('recorded_at', '<', $cutoff);
            $events = GpsTrackingEvent::query()->where('occurred_at', '<', $cutoff);
            if ($companyId !== null) {
                $points->where('company_id', $companyId);
                $events->where('company_id', $companyId);
            }

            $deletedPoints = (int) $points->delete();
            $deletedEvents = (int) $events->delete();

            if ($actor !== null) {
                $this->audit->log('gps.retention.purged', $actor, $companyId, null, [
                    'deleted_points' => $deletedPoints,
                    'deleted_events' => $deletedEvents,
                    'cutoff' => $cutoff->toIso8601String(),
                    'retention_days' => $days,
                    // Coordinates intentionally omitted from audit payload.
                ]);
            }

            return [
                'enabled' => true,
                'deleted_points' => $deletedPoints,
                'deleted_events' => $deletedEvents,
                'cutoff' => $cutoff->toIso8601String(),
            ];
        });
    }

    /**
     * Authorized company-scoped deletion of historical points older than a cutoff (manage permission).
     *
     * @return array{deleted_points: int, cutoff: string}
     */
    public function authorizedDeleteBefore(int $companyId, User $actor, Carbon $cutoff): array
    {
        $deleted = (int) GpsLocationPoint::query()
            ->where('company_id', $companyId)
            ->where('recorded_at', '<', $cutoff)
            ->delete();

        $this->audit->log('gps.retention.authorized_delete', $actor, $companyId, null, [
            'deleted_points' => $deleted,
            'cutoff' => $cutoff->toIso8601String(),
        ]);

        return [
            'deleted_points' => $deleted,
            'cutoff' => $cutoff->toIso8601String(),
        ];
    }
}
