<?php

use App\Http\Controllers\AccountPinPageController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'service' => 'TransportPro API',
        'message' => 'API-first backend. Use /api/v1/health for status.',
        'docs' => '/docs (repository root)',
    ]);
});

// The page an emailed PIN link opens. The link's token is the credential.
Route::get('/account/pin', [AccountPinPageController::class, 'show']);
Route::post('/account/pin', [AccountPinPageController::class, 'store'])->middleware('throttle:10,1,pin-page');
