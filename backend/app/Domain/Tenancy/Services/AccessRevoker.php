<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Facades\Session;

/**
 * Revokes sessions/tokens so suspended users or companies cannot keep using prior credentials.
 */
final class AccessRevoker
{
    public function revokeUser(User $user): void
    {
        $user->tokens()->delete();
        $user->forceFill(['mfa_passed_at' => null])->save();
    }

    /**
     * Delete every Sanctum token belonging to members of the company.
     */
    public function revokeAllMemberTokens(Company $company): int
    {
        $userIds = CompanyMembership::query()
            ->where('company_id', $company->id)
            ->pluck('user_id')
            ->unique()
            ->all();

        if ($userIds === []) {
            return 0;
        }

        $deleted = (int) PersonalAccessToken::query()
            ->where('tokenable_type', User::class)
            ->whereIn('tokenable_id', $userIds)
            ->delete();

        if ((int) Session::get('active_company_id') === $company->id) {
            Session::forget(['active_company_id', 'active_membership_id', 'active_role']);
        }

        return $deleted;
    }
}
