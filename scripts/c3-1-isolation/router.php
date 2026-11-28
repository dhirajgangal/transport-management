<?php

declare(strict_types=1);

/* Router for `php -S`. Use this instead of `artisan serve`, which drops DB_* overrides. */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/guard.php';

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path !== '/__isolation' && ! str_starts_with($path, '/api/') && ! str_starts_with($path, '/sanctum/')) {
    http_response_code(404);

    return true;
}

define('LARAVEL_START', microtime(true));
$app = c31_app();
$app->make(Kernel::class)->bootstrap();
$identity = c31_require_verified($app);

if ($path === '/__isolation') {
    $connection = $app->make('db')->connection();
    $live = $connection->selectOne('SELECT @@port AS port, DATABASE() AS db');
    header('Content-Type: application/json');
    echo json_encode([
        'configured' => ['host' => $connection->getConfig('host'), 'port' => $connection->getConfig('port'), 'database' => $connection->getConfig('database')],
        'server' => ['port' => (int) $live->port, 'database' => $live->db, 'datadir' => $identity['datadir']],
        'environment_path' => $app->environmentPath(),
        'storage_path' => $app->storagePath(),
    ], JSON_UNESCAPED_SLASHES);

    return true;
}

$app->handleRequest(Request::capture());

return true;
