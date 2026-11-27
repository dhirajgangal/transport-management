<?php

namespace App\Domain\SaaS\Payments;

/**
 * Provider-independent payment adapter. Live gateways require explicit approval.
 */
interface PaymentProviderContract
{
    public function name(): string;

    /**
     * @param  array<string, mixed>  $checkout
     * @return array{provider_reference: string, checkout_payload: array<string, mixed>}
     */
    public function prepareCheckout(array $checkout): array;

    /**
     * Verify a provider notification / test callback.
     *
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $payload
     * @return array{
     *     event_id: string,
     *     event_type: string,
     *     provider_reference: string,
     *     amount: string,
     *     currency: string,
     *     status: string,
     *     verified: bool
     * }
     */
    public function verifyEvent(array $headers, array $payload): array;
}
