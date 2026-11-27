<?php

namespace App\Domain\Fleet\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Inclusive trip calendar-day counting (client clarification Phase 4G / ADR-040).
 *
 * Monday→Wednesday = 3 days; same-day = 1 day. Company timezone applies.
 * Cross-month accounting allocation of compensation remains a separate open policy.
 */
final class InclusiveTripDayCounter
{
    public function count(string $departureDate, string $returnDate, string $timezone = 'Asia/Kolkata'): int
    {
        try {
            $start = CarbonImmutable::parse($departureDate, $timezone)->startOfDay();
            $end = CarbonImmutable::parse($returnDate, $timezone)->startOfDay();
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('Invalid departure or return date.', 0, $e);
        }

        if ($end->lessThan($start)) {
            throw new InvalidArgumentException('Return date must be on or after departure date.');
        }

        // Inclusive: DateInterval::days is whole calendar days between (0 for same day).
        $days = $start->diff($end)->days;
        if (! is_int($days)) {
            throw new InvalidArgumentException('Unable to compute inclusive trip days.');
        }

        return $days + 1;
    }
}
