<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Enums\TenantRole;

final class FieldVisibility
{
    /**
     * Strip restricted commercial fields for drivers (and unknown roles fail closed on commercial keys).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function filter(array $payload, ?string $role): array
    {
        if ($role !== TenantRole::Driver->value) {
            return $payload;
        }

        foreach (RolePermissionRegistry::driverHiddenFields() as $field) {
            unset($payload[$field]);
        }

        return $payload;
    }
}
