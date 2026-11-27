<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Fleet\Enums\DriverEmploymentStatus;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\User;

/**
 * Resolves tenant operational permissions from verified membership context.
 */
final class OperationalAccess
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

    public function isDriver(User $user): bool
    {
        $membership = $this->membershipFor($user);

        return $membership !== null && $membership->role === TenantRole::Driver;
    }

    public function role(User $user): ?string
    {
        return $this->membershipFor($user)?->role?->value;
    }

    public function canManageTrips(User $user): bool
    {
        return $this->can($user, 'trips.manage');
    }

    public function canReadTrips(User $user): bool
    {
        return $this->can($user, 'trips.read')
            || $this->can($user, 'trips.manage')
            || $this->can($user, 'trips.read.own');
    }

    public function canReadCommercial(User $user): bool
    {
        return $this->can($user, 'trips.commercial.read');
    }

    public function canReadProfit(User $user): bool
    {
        return $this->can($user, 'reports.profit.read');
    }

    public function canManageDiesel(User $user): bool
    {
        return $this->can($user, 'diesel.manage')
            || $this->can($user, 'diesel.manage.own');
    }

    public function canManageExpenses(User $user): bool
    {
        return $this->can($user, 'expenses.manage')
            || $this->can($user, 'expenses.manage.own');
    }

    public function canUpdateOwnTripStatus(User $user): bool
    {
        return $this->can($user, 'trips.status.update.own')
            || $this->can($user, 'trips.manage');
    }

    public function driverProfileId(User $user): ?int
    {
        $companyId = $this->tenantContext->companyId();
        if ($companyId === null) {
            return null;
        }

        return Driver::query()
            ->where('employment_status', DriverEmploymentStatus::Active)
            ->where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->value('id');
    }

    public function can(User $user, string $permission): bool
    {
        $membership = $this->membershipFor($user);

        return $membership !== null && $membership->can($permission);
    }
}
