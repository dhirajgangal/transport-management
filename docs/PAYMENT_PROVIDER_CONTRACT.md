# Payment Provider Contract

Interface: `App\Domain\SaaS\Payments\PaymentProviderContract`

## Methods

- `prepareCheckout(array $checkout): array` — returns `provider_reference` + client checkout payload  
- `verifyEvent(array $headers, array $payload): array` — signature + required fields  

## Test provider

`TestPaymentProvider`

- HMAC-SHA256 over raw JSON body with `saas.test_provider.webhook_secret`  
- Header: `X-Saas-Signature`  
- Endpoint: `POST /api/v1/saas/payment-webhooks/test`  

## Verification rules before activation

1. Signature valid  
2. Event id unique (dedup)  
3. Amount matches attempt  
4. Currency matches attempt  
5. Status is `verified`/`paid`  

Invalid events reject; subscription is not activated.  
Live gateway remains disabled (`saas.live_gateway_enabled=false`). Never store card details.
