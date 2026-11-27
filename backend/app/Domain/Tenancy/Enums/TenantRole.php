<?php

namespace App\Domain\Tenancy\Enums;

enum TenantRole: string
{
    case Owner = 'owner';
    case OfficeStaff = 'office_staff';
    case Driver = 'driver';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::OfficeStaff => 'Office Staff',
            self::Driver => 'Driver',
        };
    }
}
