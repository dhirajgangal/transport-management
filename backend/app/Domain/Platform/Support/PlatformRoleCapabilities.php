<?php

namespace App\Domain\Platform\Support;

use App\Domain\Tenancy\Enums\PlatformRole;

/**
 * What each fixed platform role may do, for display. Enforcement lives in the `platform.role` and
 * `platform.super` middleware; PlatformRecoveryAndRolesTest checks this table against it.
 */
final class PlatformRoleCapabilities
{
    /**
     * @return list<array{code: string, access: array<string, string>}> access is manage, view, own or denied
     */
    public static function matrix(): array
    {
        $row = fn (string $code, string $super, string $support): array => [
            'code' => $code,
            'access' => [PlatformRole::SuperAdmin->value => $super, PlatformRole::Support->value => $support],
        ];

        return [
            $row('companies', 'manage', 'view'),
            $row('subscriptions_billing', 'manage', 'view'),
            $row('dashboard_health', 'view', 'view'),
            $row('audit_log', 'view', 'view'),
            $row('platform_access', 'manage', 'denied'),
            $row('own_account', 'own', 'own'),
            $row('tenant_financials', 'denied', 'denied'),
        ];
    }
}
