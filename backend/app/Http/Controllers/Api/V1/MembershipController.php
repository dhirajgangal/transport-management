<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MembershipSelector;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\InviteMemberRequest;
use App\Http\Requests\Auth\SelectMembershipRequest;
use App\Http\Resources\MembershipResource;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MembershipController extends Controller
{
    public function __construct(
        private readonly MembershipSelector $membershipSelector,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $memberships = $request->user()
            ->activeMemberships()
            ->with('company')
            ->orderBy('id')
            ->get();

        return ApiResponse::success([
            'memberships' => MembershipResource::collection($memberships)->resolve(),
        ]);
    }

    public function select(SelectMembershipRequest $request): JsonResponse
    {
        try {
            $membership = $this->membershipSelector->select(
                $request->user(),
                (int) $request->integer('company_id'),
            );
        } catch (AuthorizationException $exception) {
            return ApiResponse::error('forbidden', $exception->getMessage(), 403);
        }

        $membership->load('company');

        return ApiResponse::success([
            'membership' => (new MembershipResource($membership))->resolve(),
        ]);
    }

    public function invite(InviteMemberRequest $request): JsonResponse
    {
        $companyId = $this->tenantContext->companyId();

        $membership = DB::transaction(function () use ($request, $companyId) {
            $email = $request->input('email');
            $mobile = $request->input('mobile');

            $user = User::query()
                ->when($email, fn ($q) => $q->where('email', $email))
                ->when($mobile, fn ($q) => $q->orWhere('mobile', $mobile))
                ->first();

            if ($user === null) {
                $user = User::query()->create([
                    'name' => $request->string('name')->toString(),
                    'email' => $email,
                    'mobile' => $mobile,
                    'password' => $request->string('password')->toString(),
                    'status' => 'active',
                    'locale' => 'en',
                ]);
            }

            $existing = CompanyMembership::query()
                ->where('company_id', $companyId)
                ->where('user_id', $user->id)
                ->first();

            if ($existing !== null) {
                return false;
            }

            $membership = CompanyMembership::query()->create([
                'company_id' => $companyId,
                'user_id' => $user->id,
                'role' => TenantRole::from($request->string('role')->toString()),
                'status' => MembershipStatus::Active,
                'invited_by' => $request->user()->id,
                'invited_at' => now(),
                'accepted_at' => now(),
            ]);

            $this->auditLogger->log('membership.invited', $request->user(), $companyId, $membership, [
                'role' => $membership->role->value,
                'invited_user_id' => $user->id,
            ]);

            return $membership->load('company');
        });

        if ($membership === false) {
            return ApiResponse::error(
                'membership_exists',
                'User already has a membership in this company.',
                409,
            );
        }

        return ApiResponse::success([
            'membership' => (new MembershipResource($membership))->resolve(),
        ], status: 201);
    }
}
