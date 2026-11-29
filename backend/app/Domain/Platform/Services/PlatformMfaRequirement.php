<?php

namespace App\Domain\Platform\Services;

/**
 * MFA is mandatory for platform accounts except a local development opt-out.
 * Production, testing, and any other environment ignore PLATFORM_MFA_REQUIRED=false.
 */
final class PlatformMfaRequirement
{
    public function enforced(): bool
    {
        if (! app()->environment('local')) {
            return true;
        }

        return filter_var(config('transport.platform_mfa_required', true), FILTER_VALIDATE_BOOLEAN);
    }
}
