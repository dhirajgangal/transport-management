<?php

namespace App\Domain\SaaS\Payments;

use App\Domain\SaaS\Exceptions\SaaSException;
use Illuminate\Support\Str;

/**
 * Secure test implementation — never creates live charges or stores cards.
 */
final class TestPaymentProvider implements PaymentProviderContract
{
    public function name(): string
    {
        return (string) config('saas.test_provider.name', 'test');
    }

    public function prepareCheckout(array $checkout): array
    {
        $ref = 'test_'.Str::uuid()->toString();

        return [
            'provider_reference' => $ref,
            'checkout_payload' => [
                'provider' => $this->name(),
                'provider_reference' => $ref,
                'amount' => $checkout['amount'],
                'currency' => $checkout['currency'],
                'live' => false,
                'instructions' => 'POST verified test webhook with matching amount/currency/signature.',
            ],
        ];
    }

    public function verifyEvent(array $headers, array $payload): array
    {
        $secret = (string) config('saas.test_provider.webhook_secret');
        $signature = (string) ($headers['X-Saas-Signature'] ?? $headers['x-saas-signature'] ?? '');
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $expected = hash_hmac('sha256', $body, $secret);
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            throw new SaaSException('Invalid payment provider signature.', 'saas_payment_signature_invalid', 401);
        }

        foreach (['event_id', 'provider_reference', 'amount', 'currency', 'status'] as $required) {
            if (empty($payload[$required])) {
                throw new SaaSException("Missing {$required} in payment event.", 'saas_payment_event_invalid', 422);
            }
        }

        return [
            'event_id' => (string) $payload['event_id'],
            'event_type' => (string) ($payload['event_type'] ?? 'payment.verified'),
            'provider_reference' => (string) $payload['provider_reference'],
            'amount' => (string) $payload['amount'],
            'currency' => strtoupper((string) $payload['currency']),
            'status' => (string) $payload['status'],
            'verified' => true,
        ];
    }
}
