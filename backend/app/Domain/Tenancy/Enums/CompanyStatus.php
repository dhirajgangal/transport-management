<?php

namespace App\Domain\Tenancy\Enums;

enum CompanyStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case Suspended = 'suspended';
    case Expired = 'expired';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function allowsAccess(): bool
    {
        return in_array($this, [self::Trial, self::Active], true);
    }
}
