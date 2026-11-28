<?php

declare(strict_types=1);

/* PHPUnit bootstrap for targeted C3.1 tests: verify the disposable server before any test connects. */

require __DIR__.'/guard.php';

c31_check_environment();
fwrite(STDERR, 'isolated database: '.json_encode(c31_server_identity(c31_env('DB_DATABASE')), JSON_UNESCAPED_SLASHES).PHP_EOL);
require __DIR__.'/../../backend/vendor/autoload.php';
