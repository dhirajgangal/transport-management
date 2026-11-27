<?php

namespace App\Console\Commands;

use App\Domain\Gps\Services\GpsRetentionService;
use Illuminate\Console\Command;

class PurgeGpsLocationsCommand extends Command
{
    protected $signature = 'gps:purge-locations {--company=}';

    protected $description = 'Purge GPS location points older than configured retention (disabled until approved).';

    public function handle(GpsRetentionService $retention): int
    {
        $companyId = $this->option('company') !== null ? (int) $this->option('company') : null;
        $result = $retention->purgeExpired(null, $companyId);
        $this->info(json_encode($result, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
