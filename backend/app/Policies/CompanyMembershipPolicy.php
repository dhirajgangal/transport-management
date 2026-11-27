<?php

namespace App\Policies;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\User;

class CompanyMembershipPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function invite(User $user): bool
    {
        $context = app(TenantContext::class);

        if (! $context->hasCompany()) {
            return false;
        }

        $membership = CompanyMembership::query()
            ->where('user_id', $user->id)
            ->where('company_id', $context->companyId())
            ->where('status', MembershipStatus::Active->value)
            ->first();

        return $membership !== null && $membership->can('company.team.manage');
    }

    public function view(User $user, CompanyMembership $membership): bool
    {
        if ($membership->user_id === $user->id) {
            return true;
        }

        $context = app(TenantContext::class);

        if ($context->companyId() !== $membership->company_id) {
            return false;
        }

        $actorMembership = CompanyMembership::query()
            ->where('user_id', $user->id)
            ->where('company_id', $membership->company_id)
            ->where('status', MembershipStatus::Active->value)
            ->first();

        return $actorMembership !== null && $actorMembership->can('company.team.read');
    }
}
