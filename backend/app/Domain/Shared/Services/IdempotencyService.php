<?php

namespace App\Domain\Shared\Services;

use App\Domain\Shared\Models\IdempotencyKey;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Company + user scoped Idempotency-Key handling for create POSTs (ADR-021).
 */
final class IdempotencyService
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /**
     * @param  callable(): JsonResponse  $callback
     */
    public function handle(Request $request, User $user, callable $callback, ?callable $authorizeReplay = null): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        if ($key === null || trim($key) === '') {
            return $callback();
        }

        $companyId = $this->tenantContext->companyId();
        if ($companyId === null) {
            return ApiResponse::error('tenant_context_required', 'Company context required.', 403);
        }

        $key = substr(trim($key), 0, 128);
        $requestHash = hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent());

        return DB::transaction(function () use ($request, $user, $callback, $key, $companyId, $requestHash, $authorizeReplay) {
            $existing = IdempotencyKey::query()
                ->where('company_id', $companyId)
                ->where('user_id', $user->id)
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->expires_at === null || $existing->expires_at->isPast()) {
                    $existing->delete();
                    $existing = null;
                } elseif ($existing->request_hash !== $requestHash) {
                    return ApiResponse::error(
                        'idempotency_conflict',
                        'Idempotency-Key was reused with a different request payload.',
                        409,
                    );
                } elseif ($existing->response_code !== null && $existing->response_body !== null) {
                    if ($authorizeReplay !== null) {
                        $authorizeReplay($existing->response_body);
                    }

                    return response()->json($existing->response_body, $existing->response_code);
                }
            }

            if ($existing === null) {
                $existing = IdempotencyKey::query()->create([
                    'company_id' => $companyId,
                    'user_id' => $user->id,
                    'key' => $key,
                    'method' => $request->method(),
                    'path' => '/'.$request->path(),
                    'request_hash' => $requestHash,
                    'locked_at' => now(),
                    'expires_at' => now()->addDays(7),
                ]);
            }

            $response = $callback();
            $payload = $response->getData(true);

            $existing->forceFill([
                'response_code' => $response->getStatusCode(),
                'response_body' => is_array($payload) ? $payload : ['raw' => $response->getContent()],
                'locked_at' => null,
            ])->save();

            return $response;
        });
    }
}
