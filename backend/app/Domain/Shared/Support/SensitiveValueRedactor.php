<?php

namespace App\Domain\Shared\Support;

/**
 * Removes secret-like keys from API payloads. Stored audit rows are not modified.
 */
final class SensitiveValueRedactor
{
    private const SECRET = '/password|token|secret|cookie|session|authorization|payload|signature|credential|webhook|otp|cvv|\bpin\b|account_number|api_key/i';

    public static function redact(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $output = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && preg_match(self::SECRET, $key) === 1) {
                $output[$key] = '[redacted]';

                continue;
            }
            $output[$key] = self::redact($item);
        }

        return $output;
    }
}
