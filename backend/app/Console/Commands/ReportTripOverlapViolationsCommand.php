<?php

namespace App\Console\Commands;

use App\Domain\Trips\Services\TripOverlapGuard;
use Illuminate\Console\Command;

/**
 * Reports existing in_progress overlaps without mutating them (ADR-029).
 */
class ReportTripOverlapViolationsCommand extends Command
{
    protected $signature = 'transportpro:report-trip-overlaps {--company= : Limit to company id}';

    protected $description = 'Report vehicles with more than one in_progress trip (policy reconciliation)';

    public function handle(TripOverlapGuard $guard): int
    {
        $companyId = $this->option('company') !== null ? (int) $this->option('company') : null;
        $violations = $guard->findViolations($companyId);

        if ($violations === []) {
            $this->info('No overlapping active (in_progress) trips found.');

            return self::SUCCESS;
        }

        $this->warn('Found '.count($violations).' vehicle(s) with overlapping active trips:');
        foreach ($violations as $row) {
            $this->line(sprintf(
                'company=%d vehicle=%d trips=%s (%s)',
                $row['company_id'],
                $row['vehicle_id'],
                implode(',', $row['trip_ids']),
                implode(',', $row['trip_numbers']),
            ));
        }

        $this->comment('No records were modified. Resolve manually, then re-run.');

        return self::SUCCESS;
    }
}
