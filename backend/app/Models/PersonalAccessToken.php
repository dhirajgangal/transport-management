<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * @property bool $pin_change_required opened with a temporary PIN: may only set a PIN
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    protected $fillable = [
        'name',
        'token',
        'abilities',
        'expires_at',
        'device_uuid',
        'device_name',
        'platform',
        'company_id',
    ];

    /** The only company this user's current token works in, or null when it is not limited (password sign-in). */
    public static function boundCompanyId(?User $user): ?int
    {
        $token = $user?->currentAccessToken();

        return $token instanceof self && is_numeric($token->company_id) ? (int) $token->company_id : null;
    }

    /** A mobile token from an email/mobile + password sign-in (not a PIN session, not the web console). */
    public static function isPasswordSession(?User $user): bool
    {
        return $user?->currentAccessToken() instanceof self && self::boundCompanyId($user) === null;
    }
}
