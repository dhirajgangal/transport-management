<?php

namespace App\Domain\Platform\Services;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * MFA is satisfied per browser session, not per account: verifying on one device must not open
 * another session that only knows the password. Bound to the current secret and valid for 12 hours.
 */
final class PlatformMfaSession
{
    private const KEY = 'platform_mfa';

    private const HOURS = 12;

    public function mark(Request $request, User $user): void
    {
        $request->session()->put(self::KEY, [
            'user_id' => $user->id,
            'secret' => $this->fingerprint($user),
            'passed_at' => now()->getTimestamp(),
        ]);
    }

    public function forget(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::KEY);
        }
    }

    public function satisfied(Request $request, User $user): bool
    {
        return $request->hasSession() && $this->matches($request->session()->get(self::KEY), $user);
    }

    /**
     * @param  array<array-key, mixed>  $sessionData  decoded session attributes
     */
    public function satisfiedBy(array $sessionData, User $user): bool
    {
        return $this->matches($sessionData[self::KEY] ?? null, $user);
    }

    private function matches(mixed $mark, User $user): bool
    {
        return is_array($mark)
            && $user->hasMfaEnabled()
            && ($mark['user_id'] ?? null) === $user->id
            && hash_equals($this->fingerprint($user), (string) ($mark['secret'] ?? ''))
            && (int) ($mark['passed_at'] ?? 0) > now()->subHours(self::HOURS)->getTimestamp();
    }

    private function fingerprint(User $user): string
    {
        return hash_hmac('sha256', (string) $user->mfa_secret, (string) config('app.key'));
    }
}
