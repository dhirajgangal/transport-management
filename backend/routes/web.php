<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'service' => 'TransportPro API',
        'message' => 'API-first backend. Use /api/v1/health for status.',
        'docs' => '/docs (repository root)',
    ]);
});
