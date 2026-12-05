<?php

namespace App\Domain\Shared\Services;

use App\Domain\Shared\Models\IdempotencyKey;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Company + user scoped Idempotency-Key handling for create POSTs (ADR-021).
 */
final class IdempotencyService
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /**
     * @param  array<string, mixed>  $data  validated upload fields, including `file`
     */
    public static function uploadFingerprint(array $data): string
    {
        $file = $data['file'] ?? null;
        if ($file instanceof UploadedFile) {
            $data['file'] = [$file->getClientOriginalName(), (string) hash_file('sha256', (string) $file->getRealPath())];
        }
        ksort($data);

        return (string) json_encode($data);
    }

    /**
     * `$fingerprint` replaces the raw body in the request hash. Multipart bodies are not readable
     * through `getContent()`, so uploads must pass one.
     *
     * @param  callable(): JsonResponse  $callback
     */
    public function handle(Request $request, User $user, callable $callback, ?callable $authorizeReplay = null, ?string $fingerprint = null): JsonResponse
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
        $requestHash = hash('sha256', $request->method().'|'.$request->path().'|'.($fingerprint ?? $request->getContent()));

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

    /**
     * Settles an unconfirmed key: reports what it already did, or reserves it so a request still
     * travelling can never post. Scoped to the caller's own keys.
     *
     * @return array{state: 'posted'|'cancelled', code: ?string}
     */
    public function cancel(User $user, string $key): array
    {
        $companyId = (int) $this->tenantContext->companyId();
        $key = substr(trim($key), 0, 128);

        return DB::transaction(function () use ($user, $key, $companyId) {
            $existing = IdempotencyKey::query()
                ->where('company_id', $companyId)
                ->where('user_id', $user->id)
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing !== null && $existing->response_code !== null) {
                $code = $existing->response_body['error']['code'] ?? $existing->response_body['code'] ?? null;

                return [
                    'state' => $existing->response_code < 300 ? 'posted' : 'cancelled',
                    'code' => is_string($code) ? $code : null,
                ];
            }

            $refusal = ApiResponse::error('posting_cancelled', 'This entry was discarded and was not posted.', 409);
            $values = [
                'method' => 'POST',
                'path' => '/cancelled',
                // No request hashes to this, so a later arrival is refused as a conflict.
                'request_hash' => hash('sha256', 'cancelled'),
                'response_code' => 409,
                'response_body' => $refusal->getData(true),
                'locked_at' => null,
                'expires_at' => now()->addDays(30),
            ];
            IdempotencyKey::query()->updateOrCreate(['company_id' => $companyId, 'user_id' => $user->id, 'key' => $key], $values);

            return ['state' => 'cancelled', 'code' => null];
        });
    }
}
