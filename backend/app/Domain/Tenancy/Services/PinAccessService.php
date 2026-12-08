<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Mobile number + 6-digit PIN for everyone on mobile.
 *
 * A mobile number is one account that may belong to several companies, so there are two kinds of PIN.
 * A staff or driver PIN belongs to one membership, is set by that company and opens that company only.
 * An owner's PIN belongs to the person, is set only by them (registration, emailed link, or from their
 * own signed-in app) and opens only the companies they own. No company can set or reset it, so no
 * owner can take over another owner. Every PIN session works in one company.
 *
 * Six digits are still guessable, so the hash is peppered with a server secret (config/pin.php),
 * common PINs are refused and wrong tries lock the number for longer and longer. PINs of 4 digits set
 * before this policy keep working until the membership signs in with 6.
 *
 * A phone that signed in with the PIN before is "known". Wrong tries from other phones lock only
 * other phones, so nobody can keep a driver out of their own phone by guessing their number.
 */
final class PinAccessService
{
    /** Digits in every new PIN. */
    public const LENGTH = 6;

    /** Wrong tries before the number is locked. */
    public const TRIES = 5;

    /** How long a PIN session lasts before the PIN is asked again. */
    public const SESSION_DAYS = 90;

    /** Devices one membership may be signed in on by PIN; the oldest is dropped. */
    public const DEVICES = 3;

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /** Whether the company may set this role's PIN. Owners set their own. */
    public static function allowedFor(TenantRole $role): bool
    {
        return $role === TenantRole::OfficeStaff || $role === TenantRole::Driver;
    }

    /** The ten digits of an Indian number, however it was typed. */
    public static function normalizeMobile(string $mobile): string
    {
        $digits = (string) preg_replace('/\D+/', '', $mobile);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }

        return strlen($digits) === 11 && str_starts_with($digits, '0') ? substr($digits, 1) : $digits;
    }

    /** The ways the same number may already be stored. */
    public function storedForms(string $mobile): array
    {
        $ten = self::normalizeMobile($mobile);

        return array_values(array_unique([trim($mobile), $ten, '+91'.$ten, '91'.$ten, '0'.$ten, '+91 '.$ten]));
    }

    public static function isWeak(string $pin, string $mobile = ''): bool
    {
        $digits = array_map('intval', str_split($pin));
        $steps = [];
        for ($i = 1; $i < count($digits); $i++) {
            $steps[] = $digits[$i] - $digits[$i - 1];
        }
        $ten = $mobile === '' ? '' : self::normalizeMobile($mobile);

        return count(array_unique($digits)) <= 2                                    // 000000, 121212, 111222
            || count(array_unique($steps)) === 1 && abs($steps[0]) === 1            // 123456, 654321
            || preg_match('/^(\d{2})\1\1$|^(\d{3})\2$/', $pin) === 1                // 454545, 123123
            || preg_match('/^(\d)\1(\d)\2(\d)\3$/', $pin) === 1                      // 112233
            || in_array($pin, ['012345', '234567', '345678', '456789', '567890', '987654', '876543', '159753', '147258', '258369', '147852', '753951', '102030', '010203'], true)
            || ($ten !== '' && (str_starts_with($ten, $pin) || str_ends_with($ten, $pin)));
    }

    /** A company sets or changes a staff or driver PIN. This also turns their app login on again. */
    public function set(CompanyMembership $membership, string $pin, User $actor): void
    {
        $user = User::query()->findOrFail($membership->user_id);
        if (! self::allowedFor($membership->role) || $user->isPlatformAdmin()) {
            throw new DomainConflictException('pin_not_allowed', 'A company sets PINs only for office staff and drivers. An owner sets their own PIN.', [], 422);
        }
        if ($membership->status !== MembershipStatus::Active) {
            throw new DomainConflictException('membership_inactive', 'This person does not have active access.', [], 422);
        }
        $this->assertUsable($user, $pin);

        DB::transaction(function () use ($membership, $user, $pin, $actor): void {
            $changed = $membership->pin_hash !== null;
            $enabled = ! $changed || $membership->login_disabled_at !== null;
            $this->storeMembershipPin($membership, $pin, $actor);
            $this->revokeSessions($membership);
            $this->forgetAttempts($user);
            app(TemporaryPinService::class)->end($user->id, $membership->id);
            // A new PIN is a fresh start: no phone is known for it yet. Owner phones stay confirmed.
            DB::table('pin_known_devices')->where('user_id', $user->id)->whereNull('verified_at')->delete();
            if ($enabled) {
                $this->auditLogger->log('membership.login_enabled', $actor, $membership->company_id, $membership);
            }
            $this->auditLogger->log('membership.pin_set', $actor, $membership->company_id, $membership, ['changed' => $changed]);
        });
    }

    /**
     * An owner's own PIN. The caller has already proved who this is. Their other sessions as an owner
     * end and every phone must be confirmed again.
     */
    public function setPersonal(User $user, string $pin, ?int $keepTokenId = null, bool $revoke = true): void
    {
        if ($user->isPlatformAdmin() || $this->ownedMemberships($user)->isEmpty()) {
            throw new DomainConflictException('pin_not_allowed', 'This account cannot have an owner PIN.', [], 422);
        }
        $this->assertUsable($user, $pin);

        DB::transaction(function () use ($user, $pin, $keepTokenId, $revoke): void {
            $changed = $user->pin_hash !== null;
            $user->forceFill([
                'pin_hash' => Hash::make($this->pepper($pin, 'u'.$user->id, $this->currentKeyId())),
                'pin_key_id' => $this->storedKeyId($this->currentKeyId()),
                'pin_set_at' => now(),
            ])->save();
            $companies = $this->ownedMemberships($user)->pluck('company_id');
            if ($revoke) {
                $ended = PersonalAccessToken::query()
                    ->where('tokenable_type', User::class)
                    ->where('tokenable_id', $user->id)
                    ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $companies))
                    ->when($keepTokenId !== null, fn ($q) => $q->whereKeyNot($keepTokenId))
                    ->delete();
                DB::table('pin_known_devices')->where('user_id', $user->id)->delete();
                foreach ($companies as $companyId) {
                    $this->auditLogger->log('auth.sessions_revoked', $user, (int) $companyId, $user, ['sessions' => $ended]);
                }
            }
            $this->forgetAttempts($user);
            app(TemporaryPinService::class)->end($user->id);
            foreach ($companies as $companyId) {
                $this->auditLogger->log($changed ? 'auth.pin_changed' : 'auth.pin_configured', $user, (int) $companyId, $user);
            }
        });
    }

    /** Checks the owner's own PIN again before a sensitive change, with the same lockout. */
    public function confirmOwnPin(User $user, string $pin): void
    {
        $key = hash('sha256', 'confirm|'.$user->id);
        $this->assertNotLocked($key);
        if (! $this->matchesPersonal($user, $pin)) {
            $this->recordFailure($key);
            $this->assertNotLocked($key);

            throw new DomainConflictException('current_pin_invalid', 'Your PIN is not correct.', [], 422);
        }
        DB::table('pin_login_attempts')->where('mobile_key', $key)->delete();
    }

    /**
     * The companies a password still opens for which this person has no 6-digit PIN yet.
     *
     * @return Collection<int, CompanyMembership>
     */
    public function awaitingPin(User $user): Collection
    {
        if ($user->isPlatformAdmin()) {
            return collect();
        }

        return $user->activeMemberships()->openToSignIn(true)->get()
            ->filter(fn (CompanyMembership $m): bool => $m->role === TenantRole::Owner
                ? $user->pin_hash === null
                : $m->pin_length !== self::LENGTH)
            ->values();
    }

    /**
     * The one-time move from email and password to number and PIN. The caller has checked the
     * password again. No email is involved and none is marked verified. The session in use carries on
     * as a PIN session of the company on screen, so nothing waiting on the phone is disturbed.
     *
     * @param  string|null  $mobile  used only when the account has no usable number
     */
    public function migrateFromPassword(User $user, string $pin, ?string $mobile, int $companyId, PersonalAccessToken $token): void
    {
        DB::transaction(function () use ($user, $pin, $mobile, $companyId, $token): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $waiting = $this->awaitingPin($user);
            if ($waiting->isEmpty()) {
                throw new DomainConflictException('pin_already_set', 'This account already has a PIN. Sign in with your mobile number and PIN.', [], 422);
            }
            if (! $user->activeMemberships()->openToSignIn(true)->where('company_id', $companyId)->exists()) {
                throw new DomainConflictException('forbidden', 'You cannot sign in to this company.', [], 403);
            }
            $this->enrolMobile($user, $mobile);
            $this->assertUsable($user, $pin);

            $owner = $waiting->contains(fn (CompanyMembership $m): bool => $m->role === TenantRole::Owner);
            if ($owner) {
                $this->setPersonal($user, $pin, (int) $token->getKey());
            }
            foreach ($waiting as $membership) {
                if ($membership->role !== TenantRole::Owner) {
                    $this->storeMembershipPin($membership, $pin, $user);
                    $this->revokeSessions($membership);
                    $this->auditLogger->log('membership.pin_set', $user, $membership->company_id, $membership, ['changed' => false]);
                }
                $membership->forceFill(['pin_migrated_at' => now()])->save();
                $this->auditLogger->log('auth.pin_migrated', $user, $membership->company_id, $membership);
            }
            $this->forgetAttempts($user);
            // This phone proved the password, so an owner is not asked for an emailed code on it.
            if ($owner) {
                $this->confirmDevice($user, (string) $token->getAttribute('device_uuid'));
            }
            $token->forceFill(['company_id' => $companyId, 'expires_at' => now()->addDays(self::SESSION_DAYS)])->save();
        });
    }

    /** Keeps the registered number. Adds one only when the account has none that can sign in. */
    private function enrolMobile(User $user, ?string $mobile): void
    {
        $number = self::normalizeMobile((string) $user->mobile);
        if (strlen($number) !== 10) {
            $number = self::normalizeMobile((string) $mobile);
            if (strlen($number) !== 10) {
                throw new DomainConflictException('pin_needs_mobile', 'A 10-digit mobile number is needed for PIN sign-in.', [], 422);
            }
            // Not marked verified: nothing was sent to it.
            $user->mobile = $number;
        }
        if (User::query()->whereIn('mobile', $this->storedForms($number))->whereKeyNot($user->id)->exists()) {
            throw new DomainConflictException('mobile_in_use', 'Another account already uses this mobile number.', [], 422);
        }
        $user->save();
    }

    private function storeMembershipPin(CompanyMembership $membership, string $pin, User $actor): void
    {
        $membership->forceFill([
            'pin_hash' => Hash::make($this->pepper($pin, (string) $membership->id, $this->currentKeyId())),
            'pin_key_id' => $this->storedKeyId($this->currentKeyId()),
            'pin_length' => strlen($pin),
            'pin_set_at' => now(),
            'pin_set_by' => $actor->id,
            'login_disabled_at' => null,
        ])->save();
    }

    /** @return Collection<int, CompanyMembership> */
    public function ownedMemberships(User $user): Collection
    {
        return CompanyMembership::query()
            ->where('user_id', $user->id)
            ->where('role', TenantRole::Owner->value)
            ->where('status', MembershipStatus::Active->value)
            ->get();
    }

    private function assertUsable(User $user, string $pin): void
    {
        if (strlen($pin) !== self::LENGTH || ! ctype_digit($pin)) {
            throw new DomainConflictException('pin_length', 'The PIN must be 6 digits.', [], 422);
        }
        if (strlen(self::normalizeMobile((string) $user->mobile)) !== 10) {
            throw new DomainConflictException('pin_needs_mobile', 'A 10-digit mobile number is needed for PIN sign-in.', [], 422);
        }
        if (self::isWeak($pin, (string) $user->mobile)) {
            throw new DomainConflictException('pin_weak', 'This PIN is too easy to guess.', [], 422);
        }
    }

    public function remove(CompanyMembership $membership, ?User $actor = null): void
    {
        $this->revokeSessions($membership);
        if ($membership->pin_hash === null) {
            return;
        }
        $membership->forceFill(['pin_hash' => null, 'pin_key_id' => null, 'pin_length' => null, 'pin_set_at' => null, 'pin_set_by' => null])->save();
        $this->auditLogger->log('membership.pin_removed', $actor, $membership->company_id, $membership);
    }

    /**
     * Turns app login off for this company: no PIN and no old password opens it, and its sessions end.
     * Records stay, and other companies are not touched.
     */
    public function disable(CompanyMembership $membership, User $actor): void
    {
        if (! self::allowedFor($membership->role)) {
            throw new DomainConflictException('pin_not_allowed', 'Remove an owner from the team instead.', [], 422);
        }
        DB::transaction(function () use ($membership, $actor): void {
            $membership->forceFill(['login_disabled_at' => $membership->login_disabled_at ?? now()])->save();
            $this->remove($membership, $actor);
            app(TemporaryPinService::class)->end($membership->user_id, $membership->id);
            $elsewhere = CompanyMembership::query()
                ->where('user_id', $membership->user_id)
                ->whereKeyNot($membership->id)
                ->where('status', MembershipStatus::Active->value)
                ->whereNull('login_disabled_at')
                ->exists();
            if (! $elsewhere) {
                PersonalAccessToken::query()->where('tokenable_type', User::class)->where('tokenable_id', $membership->user_id)->delete();
            }
            $this->auditLogger->log('membership.login_disabled', $actor, $membership->company_id, $membership);
        });
    }

    /** Signs out every session of this person that is tied to this company. */
    public function revokeSessions(CompanyMembership $membership): void
    {
        PersonalAccessToken::query()
            ->where('tokenable_type', User::class)
            ->where('tokenable_id', $membership->user_id)
            ->where('company_id', $membership->company_id)
            ->delete();
    }

    /**
     * The companies this number and PIN open. Empty when they open none. An unknown number is
     * counted, locked and answered exactly like a known one.
     *
     * @return Collection<int, CompanyMembership>
     */
    public function attempt(string $mobile, string $pin, ?string $deviceUuid = null): Collection
    {
        $user = User::query()->whereIn('mobile', $this->storedForms($mobile))->where('status', 'active')->first();
        $device = $deviceUuid === null || trim($deviceUuid) === '' ? null : hash('sha256', trim($deviceUuid));
        $known = $user !== null && $device !== null
            && DB::table('pin_known_devices')->where('user_id', $user->id)->where('device_key', $device)->exists();
        // A known phone has its own count; every other phone shares the number's count.
        $key = $known ? hash('sha256', self::normalizeMobile($mobile).'|'.$device) : $this->mobileKey($mobile);
        $this->assertNotLocked($key);

        $temporary = $user === null || $user->isPlatformAdmin() ? null : app(TemporaryPinService::class)->claim($user, $pin);
        if ($temporary !== null) {
            DB::table('pin_login_attempts')->where('mobile_key', $key)->delete();

            return collect([$temporary]);
        }

        $legacy = strlen($pin) !== self::LENGTH;
        $candidates = $user === null || $user->isPlatformAdmin() ? collect() : CompanyMembership::query()
            ->with('company')
            ->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active->value)
            ->whereNull('login_disabled_at')
            ->get()
            ->filter(function (CompanyMembership $m) use ($user, $legacy): bool {
                if ($m->role === TenantRole::Owner) {
                    return ! $legacy && $user->pin_hash !== null;
                }
                if ($m->pin_hash === null) {
                    return false;
                }

                return $legacy
                    ? (bool) config('auth_policy.legacy_pin') && $m->pin_migrated_at === null && ($m->pin_length ?? 4) === 4
                    : $m->pin_length === self::LENGTH;
            });

        $personal = null;
        $matched = $candidates->filter(function (CompanyMembership $m) use ($user, $pin, &$personal): bool {
            $ok = $m->role === TenantRole::Owner
                ? ($personal ??= $this->matchesPersonal($user, $pin))
                : $this->matches($m, $pin);

            return $ok && $m->company !== null && $m->company->allowsAccess();
        })->values();

        if ($candidates->isEmpty()) {
            // The same work as a real check, so the answer time does not reveal unknown numbers.
            Hash::check($this->pepper($pin, '0', $this->currentKeyId()), Hash::make('unused'));
        }

        if ($matched->isEmpty()) {
            $this->recordFailure($key);
            $this->assertNotLocked($key);

            return $matched;
        }

        DB::table('pin_login_attempts')->where('mobile_key', $key)->delete();
        if ($device !== null && $user !== null) {
            DB::table('pin_known_devices')->upsert(
                [['user_id' => $user->id, 'device_key' => $device, 'last_success_at' => now(), 'created_at' => now(), 'updated_at' => now()]],
                ['user_id', 'device_key'],
                ['last_success_at', 'updated_at'],
            );
        }
        foreach ($matched as $membership) {
            if ($membership->role !== TenantRole::Owner) {
                $this->rehashIfOld($membership, $pin);
            }
        }
        if ($user !== null && $personal === true) {
            $this->rehashPersonalIfOld($user, $pin);
        }

        return $matched;
    }

    /** @return array{0: string, 1: string|null} a peppered hash and the id of the secret used */
    public function hashFor(string $subject, string $pin): array
    {
        return [Hash::make($this->pepper($pin, $subject, $this->currentKeyId())), $this->storedKeyId($this->currentKeyId())];
    }

    public function checkFor(string $subject, string $pin, ?string $hash, ?string $keyId): bool
    {
        return $this->check($subject, $pin, $hash, $keyId);
    }

    /** A staff or driver PIN the person chose themselves. */
    public function storeOwnPin(CompanyMembership $membership, string $pin, User $user): void
    {
        $this->assertUsable($user, $pin);
        $this->storeMembershipPin($membership, $pin, $user);
        $this->forgetAttempts($user);
        $this->auditLogger->log('membership.pin_set', $user, $membership->company_id, $membership, ['changed' => false]);
    }

    /** An owner is not asked for an emailed code on this phone. */
    public function confirmDevice(User $user, string $deviceUuid): void
    {
        $device = trim($deviceUuid);
        if ($device !== '') {
            DB::table('pin_known_devices')->upsert(
                [['user_id' => $user->id, 'device_key' => hash('sha256', $device), 'verified_at' => now(), 'last_success_at' => now(), 'created_at' => now(), 'updated_at' => now()]],
                ['user_id', 'device_key'],
                ['verified_at', 'last_success_at', 'updated_at'],
            );
        }
    }

    private function matches(CompanyMembership $membership, string $pin): bool
    {
        return $this->check((string) $membership->id, $pin, $membership->pin_hash, $membership->pin_key_id);
    }

    private function matchesPersonal(User $user, string $pin): bool
    {
        return $this->check('u'.$user->id, $pin, $user->pin_hash, $user->pin_key_id);
    }

    /** Checks the PIN with the secret it was stored with, or a previous application key. */
    private function check(string $subject, string $pin, ?string $hash, ?string $keyId): bool
    {
        foreach ($hash === null ? [] : $this->secretsFor($keyId) as $secret) {
            if (Hash::check(hash_hmac('sha256', $subject.'|'.$pin, $secret), $hash)) {
                return true;
            }
        }

        return false;
    }

    /** A PIN stored with an older secret is stored again with the current one once it is typed. */
    private function rehashIfOld(CompanyMembership $membership, string $pin): void
    {
        if ($this->isStale((string) $membership->id, $pin, (string) $membership->pin_hash, $membership->pin_key_id)) {
            $membership->forceFill([
                'pin_hash' => Hash::make($this->pepper($pin, (string) $membership->id, $this->currentKeyId())),
                'pin_key_id' => $this->storedKeyId($this->currentKeyId()),
            ])->save();
        }
    }

    private function rehashPersonalIfOld(User $user, string $pin): void
    {
        if ($this->isStale('u'.$user->id, $pin, (string) $user->pin_hash, $user->pin_key_id)) {
            $user->forceFill([
                'pin_hash' => Hash::make($this->pepper($pin, 'u'.$user->id, $this->currentKeyId())),
                'pin_key_id' => $this->storedKeyId($this->currentKeyId()),
            ])->save();
        }
    }

    private function isStale(string $subject, string $pin, string $hash, ?string $keyId): bool
    {
        $stored = $keyId ?? 'app';

        return $stored !== $this->currentKeyId()
            || ($stored === 'app' && ! Hash::check($this->pepper($pin, $subject, 'app'), $hash));
    }

    public function forgetAttempts(User $user): void
    {
        DB::table('pin_login_attempts')->whereIn('mobile_key', [$this->mobileKey((string) $user->mobile), hash('sha256', 'confirm|'.$user->id)])->delete();
    }

    /** @return list<string> */
    private function secretsFor(?string $keyId): array
    {
        $keys = (array) config('pin.keys', []);
        if ($keyId !== null && $keyId !== 'app') {
            return isset($keys[$keyId]) ? [(string) $keys[$keyId]] : [];
        }

        return array_values(array_filter([(string) config('app.key'), ...array_map('strval', (array) config('app.previous_keys', []))]));
    }

    private function currentKeyId(): string
    {
        return (string) config('pin.current', 'app');
    }

    private function storedKeyId(string $keyId): ?string
    {
        return $keyId === 'app' ? null : $keyId;
    }

    private function assertNotLocked(string $key): void
    {
        $until = DB::table('pin_login_attempts')->where('mobile_key', $key)->value('locked_until');
        if ($until !== null && now()->lt($until)) {
            $minutes = max(1, (int) ceil(now()->diffInSeconds($until) / 60));

            throw new DomainConflictException('pin_locked', "Too many wrong tries. Try again in {$minutes} minutes.", ['minutes' => $minutes], 429);
        }
    }

    private function recordFailure(string $key): void
    {
        DB::transaction(function () use ($key): void {
            DB::table('pin_login_attempts')->insertOrIgnore(['mobile_key' => $key, 'failures' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('pin_login_attempts')->where('mobile_key', $key)->lockForUpdate()->first();
            // A day without tries starts the count again.
            $failures = ($row->updated_at !== null && now()->subDay()->gt($row->updated_at) ? 0 : (int) $row->failures) + 1;
            $minutes = $failures % self::TRIES !== 0 ? null : match (true) {
                $failures >= 15 => 1440,
                $failures >= 10 => 60,
                default => 15,
            };
            DB::table('pin_login_attempts')->where('mobile_key', $key)->update([
                'failures' => $failures,
                'locked_until' => $minutes === null ? null : now()->addMinutes($minutes),
                'updated_at' => now(),
            ]);
        });
    }

    private function mobileKey(string $mobile): string
    {
        return hash('sha256', self::normalizeMobile($mobile));
    }

    private function pepper(string $pin, string $subject, string $keyId): string
    {
        return hash_hmac('sha256', $subject.'|'.$pin, $this->secretsFor($keyId)[0] ?? '');
    }
}
