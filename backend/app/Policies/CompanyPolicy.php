<?php

namespace App\Policies;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\User;

class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        if ($user->isPlatformAdmin()) {
            return true;
        }

        return $this->activeMembership($user, $company->id) !== null;
    }

    public function update(User $user, Company $company): bool
    {
        $membership = $this->activeMembership($user, $company->id);

        return $membership !== null && $membership->can('company.settings.manage');
    }

    public function viewSettings(User $user, Company $company): bool
    {
        $context = app(TenantContext::class);

        if ($context->companyId() !== $company->id) {
            return false;
        }

        $membership = $this->activeMembership($user, $company->id);

        if ($membership === null) {
            return false;
        }

        return $membership->can('company.settings.manage')
            || $membership->role === TenantRole::OfficeStaff
            || $membership->role === TenantRole::Owner;
    }

    private function activeMembership(User $user, int $companyId): ?CompanyMembership
    {
        return CompanyMembership::query()
            ->where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->where('status', MembershipStatus::Active->value)
            ->first();
    }
}
