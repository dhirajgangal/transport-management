<?php

declare(strict_types=1);

/*
 * Fail-closed isolation guard for C3.1 live verification.
 *
 * Boots the Laravel app only against the disposable MySQL on 127.0.0.1:33417. backend/.env is never
 * read: the environment path is moved to an empty directory and storage is moved out of the project.
 * The effective database configuration and the identity of the server are checked before any
 * service provider connects. Any mismatch stops the process. run.sh adds an OS-level network rule.
 */

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;

const C31_DB_HOST = '127.0.0.1';
const C31_DB_PORT = '33417';
const C31_DB_PATTERN = '/^transportpro_c31_[a-z0-9_]+$/';

function c31_fail(string $reason): never
{
    $message = 'ISOLATION GUARD: '.$reason;
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message.PHP_EOL);
        exit(97);
    }
    error_log($message);
    http_response_code(503);
    header('Content-Type: text/plain');
    echo $message;
    exit(97);
}

function c31_env(string $key): string
{
    $value = getenv($key);

    return $value === false ? '' : $value;
}

/** Process environment must already describe the disposable database. Nothing is connected here. */
function c31_check_environment(): void
{
    $expected = ['DB_CONNECTION' => 'mysql', 'DB_HOST' => C31_DB_HOST, 'DB_PORT' => C31_DB_PORT, 'DB_URL' => '', 'DB_SOCKET' => ''];
    foreach ($expected as $key => $value) {
        if (c31_env($key) !== $value) {
            c31_fail($key.' is "'.c31_env($key).'", expected "'.$value.'"');
        }
    }
    if (preg_match(C31_DB_PATTERN, c31_env('DB_DATABASE')) !== 1) {
        c31_fail('DB_DATABASE "'.c31_env('DB_DATABASE').'" is not a disposable C3.1 database');
    }
    foreach (['C31_ENV_DIR', 'C31_STORAGE', 'C31_DATADIR'] as $key) {
        if (c31_env($key) === '' || ! is_dir(c31_env($key))) {
            c31_fail($key.' must name an existing directory');
        }
    }
    if (glob(rtrim(c31_env('C31_ENV_DIR'), '/').'/.env*') !== []) {
        c31_fail('C31_ENV_DIR must not contain an env file');
    }
}

/** Asks the server who it is. Returns port, data directory and selected database. */
function c31_server_identity(?string $database): array
{
    $dsn = 'mysql:host='.C31_DB_HOST.';port='.C31_DB_PORT.($database === null ? '' : ';dbname='.$database);
    $pdo = new PDO($dsn, c31_env('DB_USERNAME'), c31_env('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $row = $pdo->query('SELECT @@port AS port, @@datadir AS datadir, DATABASE() AS db')->fetch(PDO::FETCH_ASSOC);

    if ((string) $row['port'] !== C31_DB_PORT) {
        c31_fail('server reports port '.$row['port']);
    }
    if (realpath((string) $row['datadir']) !== realpath(c31_env('C31_DATADIR'))) {
        c31_fail('server data directory '.$row['datadir'].' is not the disposable one');
    }
    if ($database !== null && $row['db'] !== $database) {
        c31_fail('server selected database "'.$row['db'].'"');
    }

    return $row;
}

function c31_app(): Application
{
    c31_check_environment();
    $backend = realpath(__DIR__.'/../../backend');
    require_once $backend.'/vendor/autoload.php';
    /** @var Application $app */
    $app = require $backend.'/bootstrap/app.php';
    $app->useEnvironmentPath(c31_env('C31_ENV_DIR'));
    $app->useStoragePath(c31_env('C31_STORAGE'));

    // Runs after configuration is loaded and before any provider boots or connects.
    $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
        if ($app->configurationIsCached()) {
            c31_fail('cached configuration is present');
        }
        $config = $app->make('config');
        $mysql = $config->get('database.connections.mysql');
        $effective = [
            'default' => $config->get('database.default'),
            'host' => (string) ($mysql['host'] ?? ''),
            'port' => (string) ($mysql['port'] ?? ''),
            'database' => (string) ($mysql['database'] ?? ''),
            'url' => (string) ($mysql['url'] ?? ''),
            'socket' => (string) ($mysql['unix_socket'] ?? ''),
        ];
        $wanted = ['default' => 'mysql', 'host' => C31_DB_HOST, 'port' => C31_DB_PORT, 'database' => c31_env('DB_DATABASE'), 'url' => '', 'socket' => ''];
        if ($effective !== $wanted || isset($mysql['read']) || isset($mysql['write'])) {
            c31_fail('effective database configuration is '.json_encode($effective));
        }
        // No other connection stays reachable by name.
        $config->set('database.connections', ['mysql' => $mysql]);
        $app->instance('c31.identity', c31_server_identity($wanted['database']) + ['host' => $effective['host']]);
    });

    return $app;
}

/** Call after bootstrapping: proves the configuration check actually ran. */
function c31_require_verified(Application $app): array
{
    if (! $app->bound('c31.identity')) {
        c31_fail('the configuration check did not run');
    }

    return $app->make('c31.identity');
}
