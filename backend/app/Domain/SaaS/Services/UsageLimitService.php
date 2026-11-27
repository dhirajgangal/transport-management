<?php

namespace App\Domain\SaaS\Services;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Models\SaasUsageLock;
use App\Domain\Shared\Models\Attachment;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\CompanyMembership;
use Illuminate\Support\Facades\DB;

/**
 * Counted resource definitions:
 * - vehicles: non-deleted vehicles for company
 * - drivers: non-deleted drivers for company
 * - users: active company memberships
 * - storage_bytes: sum of attachments.size_bytes for company
 */
final class UsageLimitService
{
    /**
     * @return array{vehicles: int, drivers: int, users: int, storage_bytes: int}
     */
    public function currentUsage(int $companyId): array
    {
        return [
            'vehicles' => (int) Vehicle::query()->withoutGlobalScope('company')->where('company_id', $companyId)->count(),
            'drivers' => (int) Driver::query()->withoutGlobalScope('company')->where('company_id', $companyId)->count(),
            'users' => (int) CompanyMembership::query()
                ->where('company_id', $companyId)
                ->where('status', MembershipStatus::Active)
                ->count(),
            'storage_bytes' => (int) Attachment::query()->withoutGlobalScope('company')->where('company_id', $companyId)->sum('size_bytes'),
        ];
    }

    /**
     * Atomically assert a +1 create against quota using a per-resource lock row.
     *
     * @param  array{vehicles: int|null, drivers: int|null, users: int|null, storage_bytes: int|null}|null  $limits
     */
    public function assertCanCreate(int $companyId, string $resource, ?array $limits, int $delta = 1): void
    {
        if ($limits === null) {
            return;
        }
        $limit = $limits[$resource] ?? null;
        if ($limit === null) {
            return; // unlimited
        }

        DB::transaction(function () use ($companyId, $resource, $limit, $delta): void {
            SaasUsageLock::query()->firstOrCreate([
                'company_id' => $companyId,
                'resource' => $resource,
            ]);
            SaasUsageLock::query()
                ->where('company_id', $companyId)
                ->where('resource', $resource)
                ->lockForUpdate()
                ->first();

            $usage = $this->currentUsage($companyId);
            $current = (int) ($usage[$resource] ?? 0);
            if (($current + $delta) > (int) $limit) {
                throw new SaaSException(
                    "Quota exceeded for {$resource}.",
                    'subscription_quota_exceeded',
                    422,
                    [
                        'resource' => $resource,
                        'limit' => (int) $limit,
                        'usage' => $current,
                        'over_limit' => true,
                    ],
                );
            }
        });
    }
}
