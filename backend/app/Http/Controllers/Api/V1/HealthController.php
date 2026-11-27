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
        $database = [
            'connected' => false,
            'driver' => config('database.default'),
            'database' => config('database.connections.'.config('database.default').'.database'),
        ];

        try {
            DB::connection()->getPdo();
            $database['connected'] = true;
            $database['server_version'] = DB::selectOne('select version() as version')->version ?? null;
        } catch (Throwable $exception) {
            $database['error'] = 'database_unavailable';
            report($exception);
        }

        $healthy = $database['connected'] === true;

        return ApiResponse::success(
            data: [
                'service' => 'TransportPro API',
                'version' => 'v1',
                'environment' => config('app.env'),
                'status' => $healthy ? 'ok' : 'degraded',
                'database' => $database,
                'timestamp' => now()->utc()->toIso8601String(),
            ],
            status: $healthy ? 200 : 503,
        );
    }
}
