<?php

namespace App\Domain\Tenancy\Enums;

enum PlatformRole: string
{
    case SuperAdmin = 'super_admin';
    case Support = 'support';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
