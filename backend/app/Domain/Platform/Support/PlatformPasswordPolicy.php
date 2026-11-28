<?php

namespace App\Domain\Platform\Support;

use Illuminate\Validation\Rules\Password;

/** Platform accounts only (owner decision, 28 November 2026). Tenant rules are unchanged. */
final class PlatformPasswordPolicy
{
    public const MINIMUM = 12;

    public static function rule(): Password
    {
        return Password::min(self::MINIMUM);
    }
}
