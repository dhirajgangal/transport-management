<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Platform\Services\PlatformMfaRequirement;
use App\Domain\Platform\Services\PlatformMfaSession;
use App\Domain\Platform\Services\PlatformSessionDirectory;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MembershipSelector;
use App\Domain\Tenancy\Services\PinAccessService;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\UpdatePreferencesRequest;
use App\Http\Resources\MembershipResource;
use App\Http\Resources\UserResource;
use App\Models\PersonalAccessToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\TransientToken;

class MeController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MembershipSelector $membershipSelector,
        private readonly AuditLogger $auditLogger,
        private readonly PlatformMfaSession $platformMfa,
        private readonly PlatformMfaRequirement $mfaRequirement,
        private readonly PlatformSessionDirectory $platformSessions,
        private readonly PinAccessService $pins,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $bound = PersonalAccessToken::boundCompanyId($user);
        $token = $user->currentAccessToken();
        $temporary = $token instanceof PersonalAccessToken && $token->pin_change_required;
        // A password session left over after every company moved to a PIN (or was turned off) is
        // ended, so the app goes to sign-in instead of showing "permission denied" with no way out.
        if (PersonalAccessToken::isPasswordSession($user) && ! $user->isPlatformAdmin()
            && $user->activeMemberships()->exists() && ! $user->activeMemberships()->openToSignIn(true)->exists()) {
            $token?->delete();

            return ApiResponse::error('pin_required', 'Sign in with your mobile number and 6-digit PIN.', 401);
        }
        $memberships = $user->activeMemberships()->with('company')
            ->openToSignIn(PersonalAccessToken::isPasswordSession($user))
            ->when($bound !== null, fn ($q) => $q->where('company_id', $bound))->get();

        $active = null;
        if ($this->tenantContext->hasCompany()) {
            $active = $memberships->firstWhere('company_id', $this->tenantContext->companyId());
        } else {
            $active = $this->membershipSelector->resolveFromRequest($user);
            if ($active) {
                $active->loadMissing('company');
            }
        }

        return ApiResponse::success([
            'user' => (new UserResource($user))->resolve(),
            'memberships' => MembershipResource::collection($memberships)->resolve(),
            'active_membership' => $active ? (new MembershipResource($active))->resolve() : null,
            'pin_session' => $bound !== null,
            'has_pin' => $user->pin_hash !== null,
            // A password session with no 6-digit PIN yet moves to one.
            'pin_setup_required' => $temporary || (PersonalAccessToken::isPasswordSession($user) && $this->pins->awaitingPin($user)->isNotEmpty()),
            'pin_temporary' => $temporary,
        ]);
    }

    public function updatePreferences(UpdatePreferencesRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->fill($request->validated())->save();

        return ApiResponse::success([
            'user' => (new UserResource($user->fresh()))->resolve(),
        ]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (PersonalAccessToken::boundCompanyId($user) !== null) {
            return ApiResponse::error('forbidden', 'Change your PIN instead.', 403);
        }

        // A platform password is only changed from a session that passed MFA.
        if ($user->isPlatformAdmin() && $this->mfaRequirement->enforced() && ! $this->platformMfa->satisfied($request, $user)) {
            return ApiResponse::error('mfa_required', 'Multi-factor authentication verification is required.', 403);
        }

        if (! Hash::check($request->string('current_password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Current password is incorrect.'],
            ]);
        }

        $user->forceFill([
            'password' => $request->string('password')->toString(),
        ])->save();

        $current = $user->currentAccessToken();
        $keepId = $current instanceof TransientToken ? null : $current?->id;

        $user->tokens()
            ->when($keepId !== null, fn ($q) => $q->whereKeyNot($keepId))
            ->delete();

        if ($user->isPlatformAdmin() && $request->hasSession()) {
            $this->platformSessions->revokeOthers($user, $request->session()->getId());
        }

        $this->auditLogger->log('auth.password.changed', $user);

        return ApiResponse::success(['password_changed' => true]);
    }
}
