<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        // Public endpoint: report only up/down. No database name, driver, server version or environment.
        $connected = false;

        try {
            DB::connection()->getPdo();
            $connected = true;
        } catch (Throwable $exception) {
            report($exception);
        }

        $healthy = $connected;

        return ApiResponse::success(
            data: [
                'service' => 'TransportPro API',
                'version' => 'v1',
                'status' => $healthy ? 'ok' : 'degraded',
                'database' => ['connected' => $connected],
                'timestamp' => now()->utc()->toIso8601String(),
            ],
            status: $healthy ? 200 : 503,
        );
    }
}
