<?php

declare(strict_types=1);

/*
 * PHPUnit bootstrap for the accounting concurrency tests, which require a database named
 * transportpro_testing. It is accepted only on the disposable server: loopback port 33417 and the
 * disposable data directory. guard.php and its rules are not changed; run.sh adds the OS network rule.
 */

require __DIR__.'/guard.php';

$expected = ['DB_CONNECTION' => 'mysql', 'DB_HOST' => C31_DB_HOST, 'DB_PORT' => C31_DB_PORT, 'DB_URL' => '', 'DB_SOCKET' => '', 'DB_DATABASE' => 'transportpro_testing'];
foreach ($expected as $key => $value) {
    if (c31_env($key) !== $value) {
        c31_fail($key.' is "'.c31_env($key).'", expected "'.$value.'"');
    }
}
if (c31_env('C31_DATADIR') === '' || ! is_dir(c31_env('C31_DATADIR'))) {
    c31_fail('C31_DATADIR must name an existing directory');
}
fwrite(STDERR, 'isolated concurrency database: '.json_encode(c31_server_identity('transportpro_testing'), JSON_UNESCAPED_SLASHES).PHP_EOL);
require __DIR__.'/../../backend/vendor/autoload.php';
