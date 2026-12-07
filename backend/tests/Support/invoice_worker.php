<?php

/*
 * Issues one SaaS invoice in its own PHP process and database connection, for the concurrency test.
 * Reports "ready", then issues once the shared start file appears.
 */

use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Services\BillingService;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

if (! $app->environment('testing') || DB::connection()->getDatabaseName() !== 'transportpro_testing') {
    fwrite(STDERR, 'Refusing to run outside the transportpro_testing database.');
    exit(2);
}

$input = json_decode((string) stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
// Every worker numbers from the same second.
Carbon::setTestNow($input['now']);
$subscription = SaasSubscription::withoutGlobalScopes()->findOrFail($input['subscription_id']);
$actor = User::query()->findOrFail($input['actor_id']);
fwrite(STDOUT, "ready\n");
$deadline = microtime(true) + 30;
while (! file_exists($input['start_file'])) {
    if (microtime(true) > $deadline) {
        exit(3);
    }
    usleep(200);
    clearstatcache();
}

$invoice = $app->make(BillingService::class)->issueInvoiceForSubscription($subscription, $actor);

fwrite(STDOUT, $invoice->invoice_number."\n");
