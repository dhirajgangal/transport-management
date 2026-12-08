<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Session;
use Laravel\Sanctum\TransientToken;

final class MembershipSelector
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function select(User $user, int $companyId): CompanyMembership
    {
        $bound = PersonalAccessToken::boundCompanyId($user);
        if ($bound !== null && $bound !== $companyId) {
            throw new AuthorizationException('No active membership for this company.');
        }

        $membership = CompanyMembership::query()
            ->with('company')
            ->where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->where('status', MembershipStatus::Active->value)
            ->openToSignIn(PersonalAccessToken::isPasswordSession($user))
            ->first();

        $company = $membership?->company;

        if ($membership === null || $company === null || ! $company->allowsAccess()) {
            throw new AuthorizationException('No active membership for this company.');
        }

        $this->tenantContext->set(
            $membership->company_id,
            $membership->id,
            $membership->role->value,
        );

        $this->persistSelection($user, $membership);

        $this->auditLogger->log(
            action: 'membership.selected',
            actor: $user,
            companyId: $membership->company_id,
            subject: $membership,
        );

        return $membership;
    }

    public function resolveFromRequest(User $user, ?int $requestedCompanyId = null): ?CompanyMembership
    {
        $companyId = $requestedCompanyId
            ?? $this->companyIdFromToken($user)
            ?? Session::get('active_company_id');

        // A PIN session names one company; asking for any other is refused, never switched.
        $bound = PersonalAccessToken::boundCompanyId($user);
        if ($bound !== null) {
            if ($companyId !== null && (int) $companyId !== $bound) {
                return null;
            }
            $companyId = $bound;
        }

        if ($companyId === null) {
            return null;
        }

        $membership = CompanyMembership::query()
            ->with('company')
            ->where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->where('status', MembershipStatus::Active->value)
            ->openToSignIn(PersonalAccessToken::isPasswordSession($user))
            ->first();

        $company = $membership?->company;

        if ($membership === null || $company === null || ! $company->allowsAccess()) {
            return null;
        }

        $this->tenantContext->set(
            $membership->company_id,
            $membership->id,
            $membership->role->value,
        );

        return $membership;
    }

    private function persistSelection(User $user, CompanyMembership $membership): void
    {
        Session::put('active_company_id', $membership->company_id);
        Session::put('active_membership_id', $membership->id);
        Session::put('active_role', $membership->role->value);

        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->forceFill([
                'abilities' => [
                    'access',
                    'company:'.$membership->company_id,
                    'role:'.$membership->role->value,
                ],
            ])->save();
        }
    }

    private function companyIdFromToken(User $user): ?int
    {
        $token = $user->currentAccessToken();

        if ($token === null || $token instanceof TransientToken) {
            return Session::get('active_company_id');
        }

        $abilities = $token->abilities ?? null;

        if (is_array($abilities)) {
            foreach ($abilities as $ability) {
                if (is_string($ability) && str_starts_with($ability, 'company:')) {
                    return (int) substr($ability, 8);
                }
            }
        }

        // Sanctum::actingAs() uses a Mockery token without a readable abilities list.
        return Session::get('active_company_id');
    }
}
