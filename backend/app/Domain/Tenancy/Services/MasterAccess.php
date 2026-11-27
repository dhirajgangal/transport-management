<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\User;

/**
 * Resolves tenant master-data permissions from verified membership context.
 */
final class MasterAccess
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function membershipFor(User $user): ?CompanyMembership
    {
        $companyId = $this->tenantContext->companyId();
        if ($companyId === null) {
            return null;
        }

        return CompanyMembership::query()
            ->where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->where('status', MembershipStatus::Active->value)
            ->first();
    }

    public function canManage(User $user): bool
    {
        $membership = $this->membershipFor($user);

        return $membership !== null && $membership->can('masters.manage');
    }

    public function canRead(User $user): bool
    {
        $membership = $this->membershipFor($user);
        if ($membership === null) {
            return false;
        }

        return $membership->can('masters.read')
            || $membership->can('masters.manage')
            || $membership->can('masters.pumps.read')
            || $membership->can('masters.vehicles.read.own')
            || $membership->can('masters.drivers.read.own')
            || $membership->can('masters.documents.read.own');
    }

    public function isDriver(User $user): bool
    {
        $membership = $this->membershipFor($user);

        return $membership !== null && $membership->role === TenantRole::Driver;
    }

    public function role(User $user): ?string
    {
        return $this->membershipFor($user)?->role?->value;
    }
}
