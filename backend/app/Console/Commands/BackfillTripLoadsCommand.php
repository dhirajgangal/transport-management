<?php

namespace App\Console\Commands;

use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripLoad;
use App\Domain\Trips\Services\TripLoadService;
use App\Models\User;
use Illuminate\Console\Command;

class BackfillTripLoadsCommand extends Command
{
    protected $signature = 'transportpro:backfill-trip-loads {--company= : Limit to company id} {--dry-run : Report only}';

    protected $description = 'Backfill one legacy trip_load per trip missing loads (Phase 3.1B)';

    public function handle(TripLoadService $loads): int
    {
        $query = Trip::query()->withoutGlobalScopes()->orderBy('id');
        if ($this->option('company')) {
            $query->where('company_id', (int) $this->option('company'));
        }

        $created = 0;
        $skipped = 0;

        $query->chunkById(100, function ($trips) use ($loads, &$created, &$skipped): void {
            foreach ($trips as $trip) {
                if (TripLoad::query()->withoutGlobalScopes()->where('trip_id', $trip->id)->exists()) {
                    $skipped++;

                    continue;
                }

                if ($this->option('dry-run')) {
                    $this->line("Would backfill trip {$trip->id} ({$trip->trip_number})");
                    $created++;

                    continue;
                }

                $actor = User::query()->find($trip->created_by)
                    ?? User::query()->find($trip->updated_by);

                if ($actor === null) {
                    $this->warn("Skipping trip {$trip->id}: no actor user");
                    $skipped++;

                    continue;
                }

                // Tenant scope expects company context for create path; use withoutGlobalScopes write via service.
                app(TenantContext::class)->set(
                    (int) $trip->company_id,
                    null,
                    'owner',
                );

                $loads->backfillLegacyLoad($trip, $actor);
                $created++;
            }
        });

        $this->info(($this->option('dry-run') ? 'Would create' : 'Created')." {$created} legacy loads; skipped {$skipped}.");

        return self::SUCCESS;
    }
}
