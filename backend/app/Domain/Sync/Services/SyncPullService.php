<?php

namespace App\Domain\Sync\Services;

use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Sync\Models\SyncChangeLog;
use App\Domain\Sync\Models\SyncDevice;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Models\TripExpense;
use App\Models\User;

final class SyncPullService
{
    public const PAGE_SIZE = 100;

    public const MAX_CURSOR_AGE_DAYS = 30;

    public function __construct(private readonly OperationalAccess $ops) {}

    /**
     * @return array<string, mixed>
     */
    public function pull(int $companyId, User $user, SyncDevice $device, ?int $cursor, ?int $limit = null): array
    {
        $limit = max(1, min($limit ?? self::PAGE_SIZE, self::PAGE_SIZE));
        $after = max(0, (int) ($cursor ?? 0));

        if ($after > 0) {
            $anchor = SyncChangeLog::query()->where('company_id', $companyId)->whereKey($after)->first();
            if ($anchor === null) {
                throw new SyncException(
                    'Sync cursor is invalid or expired. Rebootstrap required; retain pending unsynced operations.',
                    'sync_cursor_expired',
                    409,
                    ['rebootstrap' => true, 'preserve_pending_operations' => true],
                );
            }
            if ($anchor->occurred_at !== null && $anchor->occurred_at->lt(now()->subDays(self::MAX_CURSOR_AGE_DAYS))) {
                throw new SyncException(
                    'Sync cursor is too old. Rebootstrap required; retain pending unsynced operations.',
                    'sync_cursor_expired',
                    409,
                    ['rebootstrap' => true, 'preserve_pending_operations' => true],
                );
            }
        }

        $isDriver = $this->ops->isDriver($user);
        $query = SyncChangeLog::query()
            ->where('company_id', $companyId)
            ->where('id', '>', $after)
            ->orderBy('id')
            ->limit($limit + 1);

        if ($isDriver) {
            $driverId = $this->ops->driverProfileId($user);
            $query->where(function ($rows) use ($driverId, $user): void {
                $rows->whereNotIn('entity_type', ['diesel_entry', 'trip_expense'])
                    ->orWhere(fn ($diesel) => $diesel->where('entity_type', 'diesel_entry')->whereIn('entity_id',
                        DieselEntry::visibleToDriver($driverId)->select('id')))
                    ->orWhere(fn ($expenses) => $expenses->where('entity_type', 'trip_expense')->whereIn('entity_id',
                        TripExpense::visibleToDriver($user, $driverId)->select('id')));
            });
            $query->where(function ($q) use ($user): void {
                $q->where('driver_visible', true)
                    ->where(function ($q2) use ($user): void {
                        $q2->whereNull('visible_to_user_id')
                            ->orWhere('visible_to_user_id', $user->id);
                    });
            });
        }

        $rows = $query->get();
        $hasMore = $rows->count() > $limit;
        /** @var list<SyncChangeLog> $pageRows */
        $pageRows = $rows->take($limit)->all();
        $last = $pageRows !== [] ? $pageRows[array_key_last($pageRows)] : null;
        $nextCursor = $last !== null ? (int) $last->id : $after;

        $changes = [];
        foreach ($pageRows as $row) {
            $payload = $row->payload ?? [];
            if ($isDriver) {
                foreach (['freight_amount', 'profit', 'contribution_amount', 'salary_amount'] as $hidden) {
                    unset($payload[$hidden]);
                }
            }

            $changes[] = [
                'cursor' => $row->id,
                'entity_type' => $row->entity_type,
                'entity_id' => $row->entity_id,
                'entity_uuid' => $row->entity_uuid,
                'entity_version' => $row->entity_version,
                'change_type' => $row->change_type,
                'payload' => $payload,
                'occurred_at' => $row->occurred_at->toIso8601String(),
            ];
        }

        $device->forceFill(['last_pull_cursor' => $nextCursor, 'last_seen_at' => now()])->save();

        return [
            'protocol_version' => SyncDeviceService::PROTOCOL_VERSION,
            'server_time' => now()->toIso8601String(),
            'cursor' => $after,
            'next_cursor' => $nextCursor,
            'has_more' => $hasMore,
            'changes' => $changes,
        ];
    }
}
