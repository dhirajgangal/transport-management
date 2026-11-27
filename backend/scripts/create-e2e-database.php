<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (app()->environment('production')) {
    fwrite(STDERR, "Refusing to create a database in production.\n");
    exit(1);
}

DB::statement('CREATE DATABASE IF NOT EXISTS transportpro_e2e CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
echo "transportpro_e2e ready\n";
