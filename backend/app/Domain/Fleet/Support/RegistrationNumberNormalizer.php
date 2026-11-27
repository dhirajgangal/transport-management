<?php

namespace App\Domain\Fleet\Support;

final class RegistrationNumberNormalizer
{
    public static function normalize(string $registrationNumber): string
    {
        $normalized = strtoupper(trim($registrationNumber));
        $normalized = preg_replace('/[\s\-]+/', '', $normalized) ?? '';

        return $normalized;
    }
}
