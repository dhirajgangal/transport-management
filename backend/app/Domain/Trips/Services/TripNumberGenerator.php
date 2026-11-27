<?php

namespace App\Domain\Trips\Services;

use App\Domain\Trips\Models\Trip;
use Illuminate\Support\Facades\DB;

/**
 * Concurrent-safe trip number allocation per company (ADR-019).
 */
final class TripNumberGenerator
{
    public function next(int $companyId): string
    {
        $prefix = 'T'.now()->format('Ym');

        return DB::transaction(function () use ($companyId, $prefix) {
            $latest = Trip::query()
                ->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('trip_number', 'like', $prefix.'%')
                ->lockForUpdate()
                ->orderByDesc('trip_number')
                ->value('trip_number');

            $seq = 1;
            if (is_string($latest) && preg_match('/^'.$prefix.'(\d{4})$/', $latest, $matches) === 1) {
                $seq = ((int) $matches[1]) + 1;
            }

            return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        });
    }
}
