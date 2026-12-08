<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\SaaS\Services\UsageLimitService;
use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\AccountRecoveryService;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MembershipSelector;
use App\Domain\Tenancy\Services\PinAccessService;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\InviteMemberRequest;
use App\Http\Requests\Auth\SelectMembershipRequest;
use App\Http\Resources\MembershipResource;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MembershipController extends Controller
{
    public function __construct(
        private readonly MembershipSelector $membershipSelector,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly PinAccessService $pins,
        private readonly AccountRecoveryService $recovery,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $bound = PersonalAccessToken::boundCompanyId($request->user());
        $memberships = $request->user()
            ->activeMemberships()
            ->openToSignIn(PersonalAccessToken::isPasswordSession($request->user()))
            ->when($bound !== null, fn ($q) => $q->where('company_id', $bound))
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

        try {
            if ($request->input('role') === TenantRole::Owner->value) {
                $this->confirmOwnerChange($request);
                if (! $request->filled('password')) {
                    $this->recovery->assertCanDeliver();
                }
            }
            $membership = $this->inviteMember($request, $companyId);
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        }

        if ($membership === false) {
            return ApiResponse::error(
                'membership_exists',
                'User already has a membership in this company.',
                409,
            );
        }

        // Sent only after the access is saved. A new partner chooses their own PIN from the link.
        $emailed = null;
        if ($membership->role === TenantRole::Owner && ! $request->filled('password')) {
            $partner = User::query()->findOrFail($membership->user_id);
            if ($partner->pin_hash === null) {
                $emailed = $this->recovery->sendLink($partner, 'setup');
            } else {
                $this->recovery->notify($partner, 'owner_added');
            }
        }

        return ApiResponse::success(array_filter([
            'membership' => (new MembershipResource($membership))->resolve(),
            'setup_email_sent' => $emailed,
        ], fn ($value) => $value !== null), status: 201);
    }

    /** Changing who owns the company asks an owner who has a PIN to type it again. */
    private function confirmOwnerChange(Request $request): void
    {
        $actor = $request->user();
        if ($actor->pin_hash !== null) {
            $this->pins->confirmOwnPin($actor, (string) $request->input('current_pin', ''));
        }
    }

    /**
     * Owner access is recovered by email. An identity another company also uses must have proved its
     * email itself, so one company cannot attach an address and take the account.
     */
    private function assertMayBecomeOwner(User $user, int $companyId, ?string $email): void
    {
        $elsewhere = CompanyMembership::query()->where('user_id', $user->id)->where('company_id', '!=', $companyId)->exists();
        if ($user->isPlatformAdmin() || ($elsewhere && $user->email_verified_at === null)) {
            throw new DomainConflictException('owner_identity_in_use', 'This mobile number is already used by another account. Use a different number for this owner.', [], 422);
        }
        if ($email !== null && $user->email !== null && strcasecmp($email, $user->email) !== 0) {
            throw new DomainConflictException('owner_identity_in_use', 'This mobile number or email already belongs to an account with a different email.', [], 422);
        }
        if ($user->email === null) {
            if ($email === null) {
                throw new DomainConflictException('owner_needs_email', 'An owner needs their own email address.', [], 422);
            }
            if (User::query()->where('email', $email)->exists()) {
                throw new DomainConflictException('email_in_use', 'Another account already uses this email.', [], 422);
            }
            $user->forceFill(['email' => $email])->save();
        }
    }

    private function inviteMember(InviteMemberRequest $request, ?int $companyId): CompanyMembership|false
    {
        return DB::transaction(function () use ($request, $companyId) {
            $email = $request->input('email');
            $mobile = $request->input('mobile');
            $pin = $request->input('pin');

            $user = User::query()
                ->when($email, fn ($q) => $q->where('email', $email))
                ->when($mobile, fn ($q) => $q->orWhere('mobile', $mobile))
                ->first();

            $isNewLogin = $user === null;
            $ownerByEmail = $request->input('role') === TenantRole::Owner->value && ! $request->filled('password');
            if (! $isNewLogin && $ownerByEmail) {
                $this->assertMayBecomeOwner($user, (int) $companyId, $email);
            }
            if ($isNewLogin) {
                $user = User::query()->create([
                    'name' => $request->string('name')->toString(),
                    'email' => $email,
                    'mobile' => $mobile,
                    // A PIN-only person gets an unusable password; nobody is ever told it.
                    'password' => $request->filled('password') ? $request->string('password')->toString() : Str::random(48),
                    'status' => 'active',
                    'locale' => 'en',
                ]);
            }

            $existing = CompanyMembership::query()
                ->where('company_id', $companyId)
                ->where('user_id', $user->id)
                ->first();

            // A revoked member may be invited again; any other membership already stands.
            if ($existing !== null && $existing->status !== MembershipStatus::Suspended) {
                return false;
            }

            // A login the owner just created has nobody to ask. An existing person must accept first.
            $membership = $existing ?? new CompanyMembership(['company_id' => $companyId, 'user_id' => $user->id]);
            // With a PIN the company gives the access itself, as a driver login already does: the PIN
            // opens this company only.
            $active = $isNewLogin || $pin !== null || $ownerByEmail;
            $membership->fill([
                'role' => TenantRole::from($request->string('role')->toString()),
                'status' => $active ? MembershipStatus::Active : MembershipStatus::Invited,
                'invited_by' => $request->user()->id,
                'invited_at' => now(),
                'accepted_at' => $active ? now() : null,
            ])->save();
            if ($pin !== null) {
                $this->pins->set($membership, (string) $pin, $request->user());
            }

            $this->auditLogger->log('membership.invited', $request->user(), $companyId, $membership, [
                'role' => $membership->role->value,
                'invited_user_id' => $user->id,
            ]);

            if ($membership->role === TenantRole::Owner) {
                $this->auditLogger->log('membership.owner_added', $request->user(), $companyId, $membership);
            }

            return $membership->load('company');
        });
    }

    /** Sets or resets a staff or driver PIN and turns their app login on. Their sessions here end. */
    public function setPin(Request $request, int $membership): JsonResponse
    {
        if (($deny = $this->denyUnlessTeamOwner($request)) !== null) {
            return $deny;
        }
        $data = $request->validate([
            'pin' => ['required', 'string', 'digits:6'],
            // Optional, so older apps that send the PIN once keep working.
            'pin_confirmation' => ['sometimes', 'string', 'same:pin'],
        ]);
        $member = CompanyMembership::query()->where('company_id', $this->tenantContext->companyId())->find($membership);
        if (! $member instanceof CompanyMembership) {
            return ApiResponse::error('not_found', 'Member not found.', 404);
        }
        try {
            $this->pins->set($member, $data['pin'], $request->user());
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        }

        return ApiResponse::success(['member' => $this->member($member->load('user'), $request->user())]);
    }

    public function removePin(Request $request, int $membership): JsonResponse
    {
        if (($deny = $this->denyUnlessTeamOwner($request)) !== null) {
            return $deny;
        }
        $member = CompanyMembership::query()->where('company_id', $this->tenantContext->companyId())->find($membership);
        if (! $member instanceof CompanyMembership) {
            return ApiResponse::error('not_found', 'Member not found.', 404);
        }
        try {
            $this->pins->disable($member, $request->user());
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        }

        return ApiResponse::success(['member' => $this->member($member->load('user'), $request->user())]);
    }

    public function team(Request $request): JsonResponse
    {
        if (($deny = $this->denyUnlessTeamOwner($request)) !== null) {
            return $deny;
        }

        $members = CompanyMembership::query()
            ->where('company_id', $this->tenantContext->companyId())
            ->with('user')
            ->orderBy('id')
            ->get();

        return ApiResponse::success([
            'members' => $members->map(fn (CompanyMembership $m) => $this->member($m, $request->user()))->all(),
        ]);
    }

    public function changeRole(Request $request, int $membership): JsonResponse
    {
        if (($deny = $this->denyUnlessTeamOwner($request)) !== null) {
            return $deny;
        }
        $data = $request->validate(['role' => ['required', Rule::in(TenantRole::values())]]);
        $role = TenantRole::from($data['role']);

        $partner = null;
        $response = $this->changeMember($request, $membership, $role !== TenantRole::Owner, function (CompanyMembership $member) use ($request, $role, &$partner): void {
            $from = $member->role->value;
            if ($role === TenantRole::Owner && $member->role !== TenantRole::Owner) {
                $user = User::query()->findOrFail($member->user_id);
                // From a PIN-owning owner the new partner is set up by email; older apps are unchanged.
                if ($request->user()->pin_hash !== null) {
                    $this->assertMayBecomeOwner($user, (int) $member->company_id, null);
                    $partner = $user;
                }
            }
            $member->forceFill(['role' => $role])->save();
            if (! PinAccessService::allowedFor($role)) {
                $this->pins->remove($member, $request->user());
            }
            $this->auditLogger->log('membership.role_changed', $request->user(), $member->company_id, $member, [
                'from' => $from, 'to' => $role->value,
            ]);
            if ($from !== $role->value && ($from === TenantRole::Owner->value || $role === TenantRole::Owner)) {
                $this->auditLogger->log($role === TenantRole::Owner ? 'membership.owner_added' : 'membership.owner_removed', $request->user(), $member->company_id, $member);
            }
        }, $role === TenantRole::Owner);

        if ($partner instanceof User && $response->isSuccessful() && $partner->pin_hash === null) {
            $this->recovery->sendLink($partner, 'setup');
        }

        return $response;
    }

    public function revoke(Request $request, int $membership): JsonResponse
    {
        if (($deny = $this->denyUnlessTeamOwner($request)) !== null) {
            return $deny;
        }

        return $this->changeMember($request, $membership, true, function (CompanyMembership $member) use ($request): void {
            // The row stays so that history and a later re-invitation have something to point at.
            $member->forceFill(['status' => MembershipStatus::Suspended])->save();
            $this->pins->remove($member, $request->user());
            $this->auditLogger->log('membership.revoked', $request->user(), $member->company_id, $member);
            if ($member->role === TenantRole::Owner) {
                $this->auditLogger->log('membership.owner_removed', $request->user(), $member->company_id, $member);
            }
        });
    }

    /** Invitations waiting for the signed-in person. No company context is needed to read them. */
    public function invitations(Request $request): JsonResponse
    {
        $rows = CompanyMembership::query()
            ->where('user_id', $request->user()->id)
            ->when(PersonalAccessToken::boundCompanyId($request->user()) !== null, fn ($q) => $q->whereRaw('1 = 0'))
            ->where('status', MembershipStatus::Invited->value)
            ->with('company')
            ->orderBy('id')
            ->get();

        return ApiResponse::success([
            'invitations' => $rows->map(fn (CompanyMembership $m) => [
                'id' => $m->id,
                'role' => $m->role->value,
                'company_name' => $m->company?->name,
                'invited_at' => DateValue::toIso8601($m->invited_at),
            ])->all(),
        ]);
    }

    public function accept(Request $request, int $membership): JsonResponse
    {
        return $this->answerInvitation($request, $membership, true);
    }

    public function decline(Request $request, int $membership): JsonResponse
    {
        return $this->answerInvitation($request, $membership, false);
    }

    private function answerInvitation(Request $request, int $id, bool $accept): JsonResponse
    {
        if (PersonalAccessToken::boundCompanyId($request->user()) !== null) {
            return ApiResponse::error('forbidden', 'Sign in with your password to answer invitations.', 403);
        }

        return DB::transaction(function () use ($request, $id, $accept): JsonResponse {
            $row = CompanyMembership::query()
                ->where('user_id', $request->user()->id)
                ->where('status', MembershipStatus::Invited->value)
                ->lockForUpdate()
                ->find($id);
            if (! $row instanceof CompanyMembership) {
                return ApiResponse::error('not_found', 'Invitation not found.', 404);
            }

            if ($accept) {
                // Invitations do not count until accepted, so the user limit is checked again here.
                $companyId = (int) $row->company_id;
                app(UsageLimitService::class)->assertCanCreate($companyId, 'users', app(EntitlementService::class)->snapshot($companyId)->limits);
            }
            $row->forceFill($accept
                ? ['status' => MembershipStatus::Active, 'accepted_at' => now()]
                : ['status' => MembershipStatus::Suspended])->save();
            $this->auditLogger->log($accept ? 'membership.accepted' : 'membership.declined', $request->user(), $row->company_id, $row);

            return ApiResponse::success(['accepted' => $accept]);
        });
    }

    private function denyUnlessTeamOwner(Request $request): ?JsonResponse
    {
        return $request->user()->can('invite', CompanyMembership::class)
            ? null
            : ApiResponse::error('forbidden', 'Only an owner may manage the team.', 403);
    }

    /**
     * @param  callable(CompanyMembership): void  $apply
     */
    private function changeMember(Request $request, int $id, bool $removesOwnership, callable $apply, bool $grantsOwnership = false): JsonResponse
    {
        $companyId = $this->tenantContext->companyId();

        // Checked outside the transaction so a wrong PIN stays counted.
        $target = CompanyMembership::query()->where('company_id', $companyId)->find($id);
        if ($target instanceof CompanyMembership && ($grantsOwnership || $target->role === TenantRole::Owner)) {
            try {
                $this->confirmOwnerChange($request);
            } catch (DomainConflictException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
            }
        }

        try {
            return DB::transaction(function () use ($request, $id, $removesOwnership, $apply, $companyId): JsonResponse {
                // Lock every active owner first, so two owners cannot remove each other at once.
                $owners = CompanyMembership::query()
                    ->where('company_id', $companyId)
                    ->where('role', TenantRole::Owner->value)
                    ->where('status', MembershipStatus::Active->value)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if (! $owners->contains('user_id', $request->user()->id)) {
                    return ApiResponse::error('forbidden', 'Only an owner may manage the team.', 403);
                }

                $member = CompanyMembership::query()->where('company_id', $companyId)->lockForUpdate()->find($id);
                if (! $member instanceof CompanyMembership) {
                    return ApiResponse::error('not_found', 'Member not found.', 404);
                }

                if ($removesOwnership && $owners->contains('id', $member->id) && $owners->count() <= 1) {
                    return ApiResponse::error('last_owner', 'A company must keep at least one owner.', 422);
                }

                $apply($member);

                return ApiResponse::success(['member' => $this->member($member->load('user'), $request->user())]);
            });
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function member(CompanyMembership $member, User $actor): array
    {
        return [
            'id' => $member->id,
            'name' => $member->user?->name,
            'email' => $member->user?->email,
            'mobile' => $member->user?->mobile,
            'role' => $member->role->value,
            'status' => $member->status->value,
            'invited_at' => DateValue::toIso8601($member->invited_at),
            'accepted_at' => DateValue::toIso8601($member->accepted_at),
            'is_self' => $member->user_id === $actor->id,
            'has_pin' => $member->loginState() === 'pin',
            'login_state' => $member->loginState(),
        ];
    }
}
