<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Account recovery by an operator (Super Admin or server console), without email (UAT-021).
 *
 * A temporary PIN belongs to one membership of one person, lasts minutes, works once and opens only a
 * session that can do nothing but set the person's own PIN. Only its hash is stored. There is no
 * shared, default or master value.
 */
final class TemporaryPinService
{
    /** Wrong tries before the temporary PIN is thrown away. */
    private const TRIES = 5;

    public function __construct(
        private readonly PinAccessService $pins,
        private readonly AuditLogger $auditLogger,
    ) {}

    public static function minutes(): int
    {
        return max(5, min(1440, (int) config('auth_policy.temporary_pin_minutes', 30)));
    }

    /**
     * Issues a temporary PIN. The old PIN of that role stops working and its sessions end.
     *
     * @param  string|null  $pin  null generates one
     * @param  string  $mobile  must match the registered number; sets it when there is none
     * @return array{pin: string, expires_at: Carbon, mobile: string, sessions_revoked: int}
     */
    public function issue(CompanyMembership $membership, ?string $pin, string $mobile, string $reason, ?User $actor, string $via): array
    {
        return DB::transaction(function () use ($membership, $pin, $mobile, $reason, $actor, $via): array {
            $user = User::query()->lockForUpdate()->findOrFail($membership->user_id);
            $membership = CompanyMembership::query()->with('company')->lockForUpdate()->findOrFail($membership->id);
            if ($user->isPlatformAdmin()) {
                throw new DomainConflictException('pin_not_allowed', 'A platform account has no mobile PIN.', [], 422);
            }
            if ($user->status !== 'active') {
                throw new DomainConflictException('account_inactive', 'This account is not active.', [], 422);
            }
            if ($membership->status !== MembershipStatus::Active) {
                throw new DomainConflictException('membership_inactive', 'This person does not have active access.', [], 422);
            }
            if ($membership->login_disabled_at !== null) {
                throw new DomainConflictException('login_disabled', 'Login is turned off for this person. Enable it first.', [], 422);
            }
            if ($membership->company === null || ! $membership->company->allowsAccess()) {
                throw new DomainConflictException('company_inactive', 'This company cannot sign in at present.', [], 422);
            }
            $number = $this->confirmMobile($user, $mobile);

            if ($pin === null) {
                do {
                    $pin = str_pad((string) random_int(0, 999999), PinAccessService::LENGTH, '0', STR_PAD_LEFT);
                } while (PinAccessService::isWeak($pin, $number));
            } elseif (strlen($pin) !== PinAccessService::LENGTH || ! ctype_digit($pin)) {
                throw new DomainConflictException('pin_length', 'The PIN must be 6 digits.', [], 422);
            } elseif (PinAccessService::isWeak($pin, $number)) {
                throw new DomainConflictException('pin_weak', 'This PIN is too easy to guess.', [], 422);
            }

            $owner = $membership->role === TenantRole::Owner;
            // A reset ends the old PIN. An owner's PIN is their own, for every company they own.
            if ($owner) {
                $user->forceFill(['pin_hash' => null, 'pin_key_id' => null, 'pin_set_at' => null])->save();
                DB::table('pin_known_devices')->where('user_id', $user->id)->delete();
            } else {
                $membership->forceFill(['pin_hash' => null, 'pin_key_id' => null, 'pin_length' => null, 'pin_set_at' => null, 'pin_set_by' => null])->save();
            }
            $ended = $this->endSessions($membership, $user);
            $this->pins->forgetAttempts($user);
            $this->end($user->id);

            $expires = now()->addMinutes(self::minutes());
            [$hash, $keyId] = $this->pins->hashFor('t'.$membership->id, $pin);
            DB::table('pin_temporary_credentials')->insert([
                'user_id' => $user->id, 'membership_id' => $membership->id, 'pin_hash' => $hash, 'pin_key_id' => $keyId,
                'expires_at' => $expires, 'issued_by' => $actor?->id, 'issued_via' => $via, 'reason' => $reason,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->auditLogger->log('auth.temporary_pin_issued', $actor, $membership->company_id, $membership, [
                'user_id' => $user->id, 'reason' => $reason, 'via' => $via,
                'expires_at' => $expires->toIso8601String(), 'sessions_revoked' => $ended,
            ]);

            return ['pin' => $pin, 'expires_at' => $expires, 'mobile' => $number, 'sessions_revoked' => $ended];
        });
    }

    /**
     * Uses the temporary PIN, once. Null when this number has none open or the PIN is not it.
     */
    public function claim(User $user, string $pin): ?CompanyMembership
    {
        $row = DB::table('pin_temporary_credentials')->where('user_id', $user->id)
            ->whereNull('used_at')->whereNull('ended_at')->where('expires_at', '>', now())->first();
        if ($row === null) {
            return null;
        }
        if (strlen($pin) !== PinAccessService::LENGTH || ! $this->pins->checkFor('t'.$row->membership_id, $pin, $row->pin_hash, $row->pin_key_id)) {
            DB::table('pin_temporary_credentials')->where('id', $row->id)->increment('failures');
            DB::table('pin_temporary_credentials')->where('id', $row->id)->where('failures', '>=', self::TRIES)->update(['ended_at' => now()]);

            return null;
        }
        $membership = CompanyMembership::query()->with('company')->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active->value)->whereNull('login_disabled_at')->find($row->membership_id);
        if ($membership === null || $membership->company === null || ! $membership->company->allowsAccess()) {
            return null;
        }
        // One winner when two phones try at the same moment.
        if (DB::table('pin_temporary_credentials')->where('id', $row->id)->whereNull('used_at')->update(['used_at' => now(), 'updated_at' => now()]) !== 1) {
            return null;
        }
        $membership->temporaryCredential = $row;

        return $membership;
    }

    /** Ties the used credential to the one session it opened, which may only set a PIN. */
    public function restrict(CompanyMembership $membership, PersonalAccessToken $token, User $user): void
    {
        $row = $membership->temporaryCredential;
        $token->forceFill(['pin_change_required' => true, 'expires_at' => $row->expires_at])->save();
        DB::table('pin_temporary_credentials')->where('id', $row->id)->update(['token_id' => $token->getKey(), 'updated_at' => now()]);
        $this->auditLogger->log('auth.temporary_pin_used', $user, $membership->company_id, $membership, ['user_id' => $user->id]);
    }

    /** The person chooses their own PIN, typing the temporary one once more. */
    public function complete(User $user, PersonalAccessToken $token, string $temporary, string $pin, int $companyId): void
    {
        DB::transaction(function () use ($user, $token, $temporary, $pin, $companyId): void {
            $row = DB::table('pin_temporary_credentials')->where('user_id', $user->id)->where('token_id', $token->getKey())
                ->whereNull('ended_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            $membership = $row === null ? null : CompanyMembership::query()->where('user_id', $user->id)
                ->where('status', MembershipStatus::Active->value)->whereNull('login_disabled_at')->find($row->membership_id);
            if ($row === null || $membership === null || $membership->company_id !== $companyId) {
                throw new DomainConflictException('temporary_pin_expired', 'The temporary PIN has expired. Ask for a new one.', [], 422);
            }
            if (! $this->pins->checkFor('t'.$row->membership_id, $temporary, $row->pin_hash, $row->pin_key_id)) {
                throw new DomainConflictException('password_invalid', 'The temporary PIN is not correct.', [], 422);
            }
            if (hash_equals($temporary, $pin)) {
                throw new DomainConflictException('pin_weak', 'Choose a PIN different from the temporary one.', [], 422);
            }

            $owner = $membership->role === TenantRole::Owner;
            if ($owner) {
                $this->pins->setPersonal($user, $pin, (int) $token->getKey());
                // The phone that used the operator's credential is confirmed; other phones are checked.
                $this->pins->confirmDevice($user, (string) $token->getAttribute('device_uuid'));
            } else {
                $this->pins->storeOwnPin($membership, $pin, $user);
            }
            $moved = $owner ? $this->pins->ownedMemberships($user)->whereNull('login_disabled_at') : collect([$membership]);
            foreach ($moved as $each) {
                $each->forceFill(['pin_migrated_at' => $each->pin_migrated_at ?? now()])->save();
                $this->auditLogger->log('auth.pin_changed_after_reset', $user, $each->company_id, $each, ['user_id' => $user->id]);
            }
            $this->end($user->id);
            $token->forceFill(['pin_change_required' => false, 'expires_at' => now()->addDays(PinAccessService::SESSION_DAYS)])->save();
        });
    }

    /** Throws away any temporary PIN still open for this person. */
    public function end(int $userId, ?int $membershipId = null): void
    {
        DB::table('pin_temporary_credentials')->where('user_id', $userId)->whereNull('ended_at')
            ->when($membershipId !== null, fn ($q) => $q->where('membership_id', $membershipId))
            ->update(['ended_at' => now(), 'updated_at' => now()]);
    }

    public function open(CompanyMembership $membership): ?stdClass
    {
        return DB::table('pin_temporary_credentials')->where('membership_id', $membership->id)
            ->whereNull('ended_at')->where('expires_at', '>', now())->latest('id')->first();
    }

    /** Ends this person's sessions for the company, and password sessions that could reach it. */
    public function endSessions(CompanyMembership $membership, User $user): int
    {
        $companies = $membership->role === TenantRole::Owner
            ? $this->pins->ownedMemberships($user)->pluck('company_id')->all()
            : [$membership->company_id];

        return PersonalAccessToken::query()->where('tokenable_type', User::class)->where('tokenable_id', $user->id)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $companies))
            ->delete();
    }

    private function confirmMobile(User $user, string $typed): string
    {
        $registered = PinAccessService::normalizeMobile((string) $user->mobile);
        $number = PinAccessService::normalizeMobile($typed);
        if (strlen($registered) === 10 && $registered !== $number) {
            throw new DomainConflictException('mobile_mismatch', 'This is not the registered mobile number of this person.', [], 422);
        }
        if (strlen($number) !== 10) {
            throw new DomainConflictException('pin_needs_mobile', 'A 10-digit mobile number is needed for PIN sign-in.', [], 422);
        }
        if (User::query()->whereIn('mobile', $this->pins->storedForms($number))->whereKeyNot($user->id)->exists()) {
            throw new DomainConflictException('mobile_in_use', 'Another account already uses this mobile number.', [], 422);
        }
        if (strlen($registered) !== 10) {
            $user->forceFill(['mobile' => $number])->save();
        }

        return $number;
    }
}
