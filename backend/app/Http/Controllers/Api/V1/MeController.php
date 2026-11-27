<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MembershipSelector;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\UpdatePreferencesRequest;
use App\Http\Resources\MembershipResource;
use App\Http\Resources\UserResource;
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
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $memberships = $user->activeMemberships()->with('company')->get();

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

        $this->auditLogger->log('auth.password.changed', $user);

        return ApiResponse::success(['password_changed' => true]);
    }
}
