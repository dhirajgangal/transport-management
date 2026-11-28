<?php

declare(strict_types=1);

/*
 * Guarded setup commands for the disposable database only.
 *   create-database   creates DB_DATABASE on the verified server if it is missing
 *   migrate           additive migrations
 *   migrate:status    read-only
 *   migrate:rollback  disposable database only, to reproduce an out-of-date schema
 */

use Symfony\Component\Console\Input\ArgvInput;

require __DIR__.'/guard.php';

$command = $argv[1] ?? '';
c31_check_environment();

if ($command === 'create-database') {
    $before = c31_server_identity(null);
    $pdo = new PDO('mysql:host='.C31_DB_HOST.';port='.C31_DB_PORT, c31_env('DB_USERNAME'), c31_env('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `'.c31_env('DB_DATABASE').'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    echo json_encode(c31_server_identity(c31_env('DB_DATABASE')) + ['checked_before_create' => $before['port']], JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit(0);
}

if (! in_array($command, ['migrate', 'migrate:status', 'migrate:rollback'], true)) {
    c31_fail('command "'.$command.'" is not allowed');
}
$app = c31_app();
$status = $app->handleCommand(new ArgvInput);
c31_require_verified($app);
exit($status);
