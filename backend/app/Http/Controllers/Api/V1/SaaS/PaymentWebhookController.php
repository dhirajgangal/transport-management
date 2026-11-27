<?php

namespace App\Http\Controllers\Api\V1\SaaS;

use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Services\BillingService;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Provider webhook / test callback. Activation requires verified signature + amount/currency match.
 */
class PaymentWebhookController extends Controller
{
    public function __construct(private readonly BillingService $billing) {}

    public function __invoke(Request $request): JsonResponse
    {
        try {
            $attempt = $this->billing->handleProviderEvent(
                [
                    'X-Saas-Signature' => (string) $request->header('X-Saas-Signature', ''),
                ],
                $request->all(),
                $request->user(),
            );
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success([
            'payment_attempt' => [
                'uuid' => $attempt->uuid,
                'status' => $attempt->status,
                'verified_at' => $attempt->verified_at?->toIso8601String(),
            ],
        ]);
    }
}
