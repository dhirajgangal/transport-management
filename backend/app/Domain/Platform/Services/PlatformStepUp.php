<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Exceptions\PlatformException;
use App\Domain\Shared\Support\Totp;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Recent authentication for sensitive actions: the password and a second factor sent with the
 * request itself, on top of a session that already passed MFA.
 */
final class PlatformStepUp
{
    public function __construct(
        private readonly PlatformRecoveryCodes $recoveryCodes,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function confirm(User $user, string $password, string $code, string $action, bool $allowRecoveryCode = false): void
    {
        // Both are checked before answering, and a recovery code is only spent if the password is right.
        $passed = Hash::check($password, (string) $user->password)
            && $user->hasMfaEnabled()
            && (Totp::verify((string) $user->mfa_secret, $code)
                || ($allowRecoveryCode && $this->recoveryCodes->consume($user, $code)));

        if (! $passed) {
            $this->auditLogger->log('auth.platform.reauthentication_failed', $user, null, $user, ['action' => $action]);

            throw new PlatformException('The password or code is not correct.', 'reauthentication_failed', 422);
        }
    }
}
