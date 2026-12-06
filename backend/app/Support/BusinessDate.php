<?php

namespace App\Support;

use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\TenantContext;
use Carbon\CarbonImmutable;

/**
 * Company business dates. Timestamps stay in UTC; "today", month boundaries and
 * as-of dates are read in the active company's timezone (default Asia/Kolkata).
 */
final class BusinessDate
{
    public static function timezone(?int $companyId = null): string
    {
        $companyId ??= app(TenantContext::class)->companyId();
        $timezone = $companyId === null ? null : Company::query()->whereKey($companyId)->value('timezone');

        if (is_string($timezone) && $timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
            return $timezone;
        }

        return (string) config('transport.company_default_timezone', 'Asia/Kolkata');
    }

    public static function now(?int $companyId = null): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone($companyId));
    }

    public static function today(?int $companyId = null): string
    {
        return self::now($companyId)->toDateString();
    }

    public static function monthStart(?int $companyId = null): string
    {
        return self::now($companyId)->startOfMonth()->toDateString();
    }

    public static function monthEnd(?int $companyId = null): string
    {
        return self::now($companyId)->endOfMonth()->toDateString();
    }
}
