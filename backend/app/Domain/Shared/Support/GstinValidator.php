<?php

namespace App\Domain\Shared\Support;

final class GstinValidator
{
    /**
     * Indian GSTIN: 15 chars — 2 digit state + 10 PAN + entity + Z + checksum.
     */
    public static function isValid(?string $gstin): bool
    {
        if ($gstin === null || $gstin === '') {
            return true;
        }

        $gstin = strtoupper(trim($gstin));

        return (bool) preg_match(
            '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/',
            $gstin,
        );
    }
}
