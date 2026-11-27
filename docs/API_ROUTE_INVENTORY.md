# API route inventory (Phase 7-PRE)

Source: `Illuminate\Support\Facades\Route` compared with `docs/openapi.yaml` 0.19.0.
HEAD is collapsed with GET by Laravel; this inventory counts the application method only.

## Counts

| Class | Count |
|-------|------:|
| Supported `/api/v1` operations (GET, POST, PUT, PATCH, DELETE) | 388 |
| Documented in OpenAPI 0.19.0 | 388 |
| Implemented but undocumented | 0 |
| Documented but not implemented | 0 |
| Previously documented (0.18.0) | 252 |
| Newly documented in 0.19.0 | 136 |

Coverage of supported operations: **388 / 388 = 100%**. HEAD and OPTIONS are not in the denominator.

## Classification

| Class | What | Reason |
|-------|------|--------|
| Implemented and documented | All 388 `/api/v1` operations | Each has method, path, `operationId`, auth, and (where the controller validates) a request schema |
| Implemented but undocumented | None | Closed in 0.19.0 |
| Documented but not implemented | None | `OpenApiRouteCoverageTest` fails if an OpenAPI operation has no route |
| Contract mismatch | None that remove or invent a route | Precision limits below |
| Intentionally excluded | HEAD, OPTIONS, and the non-API routes below | `docs/openapi.exemptions.json` plus this table |
| Planned or blocked | No route | Listed in `docs/FRONTEND_API_GAP_BACKLOG.md`. They are not in OpenAPI |

## Intentional exclusions

| Route | Reason |
|-------|--------|
| `HEAD` on every GET | Registered automatically by Laravel. The GET is the contract. |
| `OPTIONS` | CORS preflight middleware, not an application operation. |
| `GET /sanctum/csrf-cookie` | Sanctum SPA cookie bootstrap. Represented by the `sanctumCookie` security scheme, not a business operation. |
| `GET /up` | Framework process health. Product health is `GET /api/v1/health`. |
| `GET /` | Framework welcome closure. Not a product API. |
| `GET|POST /broadcasting/auth` | Private-channel authorization. GPS broadcast is not deployed (`gps.broadcast.enabled=false`). Not a tenant data API. |
| `GET|PUT /storage/{path}` | Framework public-disk file route. Private uploads use the authenticated attachment endpoints. Not a product contract. |

`POST /api/v1/saas/payment-webhooks/test` is **included**. It is the test-provider webhook, public, HMAC-verified, and not a live gateway.

## Auth groups (as implemented)

| Group | Middleware observed | OpenAPI security |
|-------|---------------------|------------------|
| Public | no `auth` | none (`/health`, login, password, test webhook) |
| Mobile / tenant | `auth:sanctum` + `tenant` where required | `sanctumBearer` + optional `X-Company-Id` |
| Platform | `auth:sanctum` + `platform` + `platform.mfa` | `sanctumCookie` |

## Precision limits (not missing operations)

- New operations' success body is the shared `ApiSuccess` envelope. Nested response fields were not invented where the controller does not publish a resource schema.
- Request properties come from the controller `validate()` rules (or the private helper the action calls). Fields enforced only inside a domain service are described as 422 conflicts, not as extra request properties.
- Permission text is included only when the controller (or its `deny` helper) names the permission. Service-layer checks are not guessed.
- A write is documented as `201` only when the action source returns HTTP 201. Other writes are `200`.
- `DecimalString` is used for amounts, balances, rates, litres, and odometer-style fields. Other strings stay strings. Null is not typed as zero.
