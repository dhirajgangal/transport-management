<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Route;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

foreach (Route::getRoutes() as $route) {
    $uri = $route->uri();
    if (str_starts_with($uri, 'api/')) {
        continue;
    }
    echo implode('|', $route->methods()).' /'.$uri.' '.$route->getActionName().PHP_EOL;
}
