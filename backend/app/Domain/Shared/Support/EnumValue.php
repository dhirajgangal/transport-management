<?php

namespace App\Domain\Shared\Support;

use BackedEnum;

final class EnumValue
{
    public static function toString(BackedEnum|string|null $value): ?string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        return $value;
    }
}
