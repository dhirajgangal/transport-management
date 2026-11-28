<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Exceptions\PlatformException;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class PlatformUserService
{
    public function __construct(
        private readonly PlatformSessionDirectory $sessions,
        private readonly AuditLogger $auditLogger,
        private readonly PlatformRecoveryCodes $recoveryCodes,
    ) {}

    public function deactivate(User $target, User $actor): User
    {
        $this->sessions->assertAvailable();
        if ($target->is($actor)) {
            throw new PlatformException('You cannot deactivate your own account.', 'cannot_deactivate_self', 409);
        }

        return DB::transaction(function () use ($target, $actor): User {
            $active = $this->lockActiveSuperAdmins($actor);
            $user = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            if ($user->status !== 'active') {
                return $user;
            }
            $this->keepOneSuperAdmin($active, $user, 'deactivated');

            $user->forceFill(['status' => 'inactive'])->save();
            $revoked = $this->sessions->revokeAll($user);
            $this->auditLogger->log('platform.user.deactivated', $actor, null, $user, $revoked);

            return $user;
        });
    }

    /** The new role applies from the account's next request; its sessions stay signed in. */
    public function changeRole(User $target, PlatformRole $role, User $actor): User
    {
        if ($target->is($actor)) {
            throw new PlatformException('You cannot change your own role.', 'cannot_change_own_role', 409);
        }

        return DB::transaction(function () use ($target, $role, $actor): User {
            $active = $this->lockActiveSuperAdmins($actor);
            $user = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $from = $user->platform_role;
            if ($from === $role) {
                return $user;
            }
            if ($role !== PlatformRole::SuperAdmin) {
                $this->keepOneSuperAdmin($active, $user, 'demoted');
            }

            $user->forceFill(['platform_role' => $role])->save();
            $this->auditLogger->log('platform.user.role_changed', $actor, null, $user, ['from' => $from?->value, 'to' => $role->value]);

            return $user;
        });
    }

    /**
     * Removes another operator's authenticator and recovery codes and ends every session. They
     * must set up MFA again before any platform access.
     */
    public function resetMfa(User $target, User $actor): User
    {
        $this->sessions->assertAvailable();
        if ($target->is($actor)) {
            throw new PlatformException('Another super admin must reset your MFA. Use a recovery code to sign in.', 'cannot_reset_own_mfa', 409);
        }

        return DB::transaction(function () use ($target, $actor): User {
            $this->lockActiveSuperAdmins($actor);
            $user = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $user->forceFill([
                'mfa_secret' => null,
                'mfa_pending_secret' => null,
                'mfa_confirmed_at' => null,
                'mfa_passed_at' => null,
            ])->save();
            $this->recoveryCodes->clear($user);
            $revoked = $this->sessions->revokeAll($user);
            $this->auditLogger->log('platform.user.mfa_reset', $actor, null, $user, $revoked);

            return $user;
        });
    }

    /**
     * Every super admin row is locked first, in one order, so changes to super admins are
     * serialised: of two operators acting on each other, the second is refused. The actor must
     * still be an active super admin with MFA when the lock is held.
     *
     * @return Collection<int, User>
     */
    private function lockActiveSuperAdmins(User $actor): Collection
    {
        $active = User::query()
            ->where('is_platform_admin', true)
            ->where('platform_role', PlatformRole::SuperAdmin->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->where('status', 'active');

        if (! ($active->firstWhere('id', $actor->id)?->hasMfaEnabled() ?? false)) {
            throw new PlatformException('Only an active super admin can manage platform users.', 'platform_role_forbidden', 403);
        }

        return $active;
    }

    /**
     * @param  Collection<int, User>  $active
     */
    private function keepOneSuperAdmin(Collection $active, User $leaving, string $verb): void
    {
        if ($active->contains('id', $leaving->id) && $active->count() < 2) {
            throw new PlatformException('The last active super admin cannot be '.$verb.'.', 'last_super_admin', 409);
        }
    }

    public function activate(User $target, User $actor): User
    {
        return DB::transaction(function () use ($target, $actor): User {
            $user = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            if ($user->status !== 'active') {
                $user->forceFill(['status' => 'active', 'mfa_passed_at' => null])->save();
                $this->auditLogger->log('platform.user.activated', $actor, null, $user);
            }

            return $user;
        });
    }
}
