<?php

namespace App\Domain\Accounting\Support;

use Carbon\CarbonImmutable;

final class CreditTerms
{
    /** No terms recorded means no due date; no default period is assumed. */
    public static function dueDate(string $accountingDate, mixed $termsDays): ?string
    {
        return $termsDays === null ? null : CarbonImmutable::parse($accountingDate)->addDays((int) $termsDays)->toDateString();
    }

    /** Business dates are read in India time. */
    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Kolkata')->toDateString();
    }

    /** Whole days past the due date; zero on the due date, before it, or when none is recorded. */
    public static function daysOverdue(?string $dueDate, string $asOf): int
    {
        if ($dueDate === null) {
            return 0;
        }

        return max(0, (int) CarbonImmutable::parse($dueDate)->diffInDays(CarbonImmutable::parse($asOf), false));
    }
}
