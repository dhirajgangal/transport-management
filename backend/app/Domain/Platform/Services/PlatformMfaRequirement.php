<?php

namespace App\Domain\Platform\Services;

/**
 * Platform MFA policy (owner decision, 7 December 2026):
 * - local and staging: PLATFORM_MFA_REQUIRED=false may disable MFA (default true);
 * - production, and any environment that is not local or staging: always mandatory.
 */
final class PlatformMfaRequirement
{
    /** Environments where PLATFORM_MFA_REQUIRED=false is honoured. */
    private const OPT_OUT_ENVIRONMENTS = ['local', 'staging'];

    public function enforced(): bool
    {
        if (! app()->environment(self::OPT_OUT_ENVIRONMENTS)) {
            return true;
        }

        return filter_var(config('transport.platform_mfa_required', true), FILTER_VALIDATE_BOOLEAN);
    }
}
