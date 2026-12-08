<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Fleet\Models\Partner;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Who may become an owner, and the owner access of a partner record (UAT-015). A partner and Team
 * & access show the same user and membership; the owner enrolls and chooses their PIN as always.
 */
final class OwnerAccessService
{
    public function __construct(
        private readonly PinAccessService $pins,
        private readonly AccountRecoveryService $recovery,
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Owner access is recovered by email. An identity another company also uses must have proved its
     * email itself, so one company cannot attach an address and take the account.
     */
    public function assertMayBecomeOwner(User $user, int $companyId, ?string $email): void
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

    /**
     * Gives the partner owner access with their own number and email, reusing the account that
     * already has them. Run inside a transaction, then send what is returned with announce().
     *
     * @return array{0: User|null, 1: 'setup'|'owner_added'|null}
     */
    public function enableForPartner(Partner $partner, User $actor): array
    {
        $companyId = (int) $partner->company_id;
        $partner = Partner::query()->lockForUpdate()->findOrFail($partner->id);
        $linked = $this->membershipOf($partner);

        // Already an owner: asking again only sends the setup link a person has not used yet.
        if ($linked !== null && $this->isLive($linked)) {
            $owner = User::query()->findOrFail($linked->user_id);
            if ($linked->status === MembershipStatus::Active && $owner->pin_hash === null) {
                $this->recovery->assertCanDeliver();

                return [$owner, 'setup'];
            }

            return [null, null];
        }

        $mobile = PinAccessService::normalizeMobile((string) $partner->mobile);
        if (strlen($mobile) !== 10) {
            throw new DomainConflictException('pin_needs_mobile', 'Add a 10-digit mobile number to this partner first.', [], 422);
        }
        $email = trim((string) $partner->getAttribute('email'));
        $email = $email === '' ? null : Str::lower($email);
        $user = $this->accountFor($mobile, $email);
        $membership = $user === null ? null : CompanyMembership::query()->where('company_id', $companyId)->where('user_id', $user->id)->first();

        if ($membership !== null) {
            $taken = Partner::query()->withTrashed()->where('membership_id', $membership->id)->whereKeyNot($partner->id)->exists();
            if ($taken) {
                throw new DomainConflictException('partner_already_linked', 'Another partner record already has this login.', [], 422);
            }
            if ($membership->status !== MembershipStatus::Suspended) {
                if ($membership->role !== TenantRole::Owner) {
                    throw new DomainConflictException('partner_member_other_role', 'This person already has access with another role. Change the role to Owner in Team & access first.', [], 422);
                }
                // Already an owner (added from Team & access): link only, nothing about the login changes.
                $this->link($partner, $membership, $actor);

                return [null, null];
            }
        }

        if ($user === null || $user->pin_hash === null) {
            $this->recovery->assertCanDeliver();
        }
        // Counted like any other new member of the company.
        $this->entitlements->assertQuota($companyId, 'users');
        if ($user === null) {
            if ($email === null) {
                throw new DomainConflictException('owner_needs_email', 'An owner needs their own email address.', [], 422);
            }
            $user = User::query()->create([
                'name' => $partner->name,
                'email' => $email,
                'mobile' => $mobile,
                // Nobody is told it: the owner chooses a PIN from the emailed link.
                'password' => Str::random(48),
                'status' => 'active',
                'locale' => 'en',
            ]);
        } else {
            $this->assertMayBecomeOwner($user, $companyId, $email);
        }

        $membership ??= new CompanyMembership(['company_id' => $companyId, 'user_id' => $user->id]);
        // A block an operator put on this owner stays; one left from a staff or driver login does not.
        if ($membership->exists && $membership->role !== TenantRole::Owner) {
            $membership->forceFill(['login_disabled_at' => null]);
        }
        $membership->fill([
            'role' => TenantRole::Owner,
            'status' => MembershipStatus::Active,
            'invited_by' => $actor->id,
            'invited_at' => now(),
            'accepted_at' => now(),
        ])->save();
        $this->auditLogger->log('membership.invited', $actor, $companyId, $membership, ['role' => TenantRole::Owner->value, 'invited_user_id' => $user->id]);
        $this->auditLogger->log('membership.owner_added', $actor, $companyId, $membership);
        $this->link($partner, $membership, $actor);

        return [$user, $user->pin_hash === null ? 'setup' : 'owner_added'];
    }

    /** Sent only after the access is saved. Returns whether a setup link left, or null when none was due. */
    public function announce(?User $user, ?string $kind): ?bool
    {
        if ($user === null || $kind === null) {
            return null;
        }
        if ($kind === 'setup') {
            return $this->recovery->sendLink($user, 'setup');
        }
        $this->recovery->notify($user, 'owner_added');

        return null;
    }

    public function membershipOf(Partner $partner): ?CompanyMembership
    {
        $id = $partner->getAttribute('membership_id');

        return $id === null ? null : CompanyMembership::query()->with('user')
            ->where('company_id', $partner->company_id)->find($id);
    }

    /** Whether the membership is owner access that is in force or waiting to be accepted. */
    public function isLive(CompanyMembership $membership): bool
    {
        return $membership->role === TenantRole::Owner && $membership->status !== MembershipStatus::Suspended;
    }

    /** none, off, invited, blocked (by TransportPro support), setup_pending or active. */
    public function state(?CompanyMembership $membership): string
    {
        return match (true) {
            $membership === null => 'none',
            ! $this->isLive($membership) => 'off',
            $membership->status === MembershipStatus::Invited => 'invited',
            $membership->login_disabled_at !== null => 'blocked',
            $membership->user?->pin_hash === null => 'setup_pending',
            default => 'active',
        };
    }

    /** The one account with this number or email, or none. Two different people is refused. */
    private function accountFor(string $mobile, ?string $email): ?User
    {
        $byMobile = User::query()->whereIn('mobile', $this->pins->storedForms($mobile))->get();
        $byEmail = $email === null ? null : User::query()->where('email', $email)->first();
        $user = $byMobile->first() ?? $byEmail;
        $mismatch = $byMobile->count() > 1
            || ($byEmail !== null && $byEmail->id !== $user?->id)
            || ($user !== null && PinAccessService::normalizeMobile((string) $user->mobile) !== $mobile)
            || ($user !== null && $email !== null && $user->email !== null && strcasecmp($email, $user->email) !== 0);
        if ($mismatch || $user?->isPlatformAdmin()) {
            throw new DomainConflictException('partner_identity_conflict', 'This mobile number and email belong to a different account. Correct the partner details.', [], 422);
        }

        return $user;
    }

    private function link(Partner $partner, CompanyMembership $membership, User $actor): void
    {
        $partner->forceFill(['membership_id' => $membership->id, 'updated_by' => $actor->id])->save();
        $this->auditLogger->log('partner.owner_access_enabled', $actor, (int) $partner->company_id, $partner, ['membership_id' => $membership->id]);
    }
}
