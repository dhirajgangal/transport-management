<?php

/*
 * One transfer request in its own PHP process and database connection, for the concurrency tests.
 * Reads the request as JSON, reports "ready", then sends it once the shared start file appears.
 * It can set the isolation level and pause once inside its transaction, until a resume file appears.
 */

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

if (! $app->environment('testing') || DB::connection()->getDatabaseName() !== 'transportpro_testing') {
    fwrite(STDERR, 'Refusing to run outside the transportpro_testing database.');
    exit(2);
}

$input = json_decode((string) stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
DB::connection()->getPdo();
if (isset($input['isolation'])) {
    DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL '.match ($input['isolation']) {
        'read committed' => 'READ COMMITTED',
        'repeatable read' => 'REPEATABLE READ',
        default => throw new InvalidArgumentException('Unknown isolation level.'),
    });
}
if (isset($input['pause'])) {
    $pause = $input['pause'];
    $paused = false;
    $app['events']->listen("eloquent.{$pause['event']}: {$pause['model']}", function () use ($pause, &$paused): void {
        if ($paused) {
            return;
        }
        $paused = true;
        touch($pause['paused_file']);
        $until = microtime(true) + 30;
        while (! file_exists($pause['resume_file']) && microtime(true) < $until) {
            usleep(1000);
            clearstatcache();
        }
    });
}
fwrite(STDOUT, "ready\n");
$deadline = microtime(true) + 30;
while (! file_exists($input['start_file'])) {
    if (microtime(true) > $deadline) {
        exit(3);
    }
    usleep(200);
    clearstatcache();
}
$startedAt = microtime(true);

$server = [
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$input['token'],
    'HTTP_X_COMPANY_ID' => (string) $input['company_id'],
];
if ($input['key'] !== null) {
    $server['HTTP_IDEMPOTENCY_KEY'] = $input['key'];
}

$response = $app->make(HttpKernel::class)->handle(Request::create(
    $input['path'] ?? '/api/v1/accounting/payment-account-transfers',
    'POST',
    server: $server,
    content: json_encode($input['body'], JSON_THROW_ON_ERROR),
));

fwrite(STDOUT, json_encode([
    'started_at' => $startedAt,
    'finished_at' => microtime(true),
    'status' => $response->getStatusCode(),
    'body' => json_decode((string) $response->getContent(), true),
], JSON_THROW_ON_ERROR)."\n");
