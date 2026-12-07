<?php

use App\Domain\Platform\Exceptions\PlatformException;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsurePlatformMfaSatisfied;
use App\Http\Middleware\EnsurePlatformRole;
use App\Http\Middleware\EnsurePlatformSuperAdmin;
use App\Http\Middleware\EnsureSubscriptionAccess;
use App\Http\Middleware\EnsureSubscriptionFeatures;
use App\Http\Middleware\EnsureSubscriptionWrites;
use App\Http\Middleware\EnsureTenantContext;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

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

        // This is an API: a guest is answered with 401 JSON, never a redirect to a login page that does not exist.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/');

        $middleware->alias([
            'tenant' => EnsureTenantContext::class,
            'platform' => EnsurePlatformAdmin::class,
            'platform.mfa' => EnsurePlatformMfaSatisfied::class,
            'platform.role' => EnsurePlatformRole::class,
            'platform.super' => EnsurePlatformSuperAdmin::class,
            'account.active' => EnsureActiveAccount::class,
            'subscription' => EnsureSubscriptionAccess::class,
            'subscription.records' => EnsureSubscriptionWrites::class,
            'subscription.features' => EnsureSubscriptionFeatures::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('saas:process-subscription-states')->hourly();
        // No-op until GPS_RETENTION_PURGE_ENABLED=true and retention days approved.
        $schedule->command('gps:purge-locations')->dailyAt('03:30');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expected refusals, answered by their own render().
        $exceptions->dontReport([PlatformException::class, SaaSException::class]);

        // A missing table or column means migrations are pending: say so instead of "Server Error".
        $schemaBehind = fn (QueryException $e): bool => in_array((string) $e->getCode(), ['42S02', '42S22'], true);
        $exceptions->report(function (QueryException $e) use ($schemaBehind) {
            if ($schemaBehind($e) || request()->is('api/v1/auth/*')) {
                // The statement and its bindings can carry secrets, so only the driver's reason is logged.
                // Which database answered matters when the CLI and the web server disagree.
                $target = (array) config('database.connections.'.$e->getConnectionName(), []);
                Log::error('Database query failed', [
                    'database' => sprintf('%s:%s/%s', $target['host'] ?? '?', $target['port'] ?? '?', $target['database'] ?? '?'),
                    'sqlstate' => (string) $e->getCode(),
                    'reason' => $e->getPrevious()?->getMessage(),
                ]);

                return false;
            }
        });
        $exceptions->render(function (QueryException $e, Request $request) use ($schemaBehind) {
            if ($request->is('api/*') && $schemaBehind($e)) {
                return ApiResponse::error('database_not_migrated', 'The server database is missing a required update. Run the pending migrations, then try again.', 503);
            }
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
