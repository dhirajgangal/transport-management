<?php

use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsurePlatformMfaSatisfied;
use App\Http\Middleware\EnsurePlatformRole;
use App\Http\Middleware\EnsureSubscriptionAccess;
use App\Http\Middleware\EnsureTenantContext;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA cookie auth + CSRF on configured first-party domains.
        $middleware->statefulApi();

        $middleware->alias([
            'tenant' => EnsureTenantContext::class,
            'platform' => EnsurePlatformAdmin::class,
            'platform.mfa' => EnsurePlatformMfaSatisfied::class,
            'platform.role' => EnsurePlatformRole::class,
            'account.active' => EnsureActiveAccount::class,
            'subscription' => EnsureSubscriptionAccess::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('saas:process-subscription-states')->hourly();
        // No-op until GPS_RETENTION_PURGE_ENABLED=true and retention days approved.
        $schedule->command('gps:purge-locations')->dailyAt('03:30');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
