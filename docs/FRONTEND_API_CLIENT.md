# Frontend API client

Generator: `openapi-typescript` 7.13.0.

```powershell
cd super-admin
npm run generate:api
```

That writes `packages/api-contract/schema.ts`. Super Admin imports it as `@transportpro/api-contract`. Money fields that use `DecimalString` stay `string`. The client does not run `Number()` on them.

`src/api/client.ts`:

- `credentials: 'include'`
- CSRF cookie from `GET /sanctum/csrf-cookie`, sent as `X-XSRF-TOKEN`
- JSON and `FormData` bodies
- `apiDownload` for binary responses
- Optional `Idempotency-Key`
- `ApiRequestError` for `ApiError` and Laravel `{ message, errors }` 422 bodies
- Query retry skips 401, 403, 419, and 422. Mutations do not retry.

Plan and feature calls live in `src/api/saas.ts`. Prices are sent as strings. Blank limits are omitted so the server stores null (unlimited). Plan create is protected from a double click by disabling the button while the mutation is pending. The plans API does not require an idempotency key.

Subscription, usage, billing, lifecycle, and audit calls live in `src/api/platform.ts`. Billing drops `request_payload` and `verified_payload` before the UI sees them. Decimal amounts stay strings. Mutations disable their confirm button while pending and then invalidate the subscription, usage, billing, event, and audit queries. OpenAPI 0.19.3 is the generated contract for those responses.

Foundation calls: platform login, session, logout, MFA setup/confirm/verify, preferences, company list/detail/create/activate/suspend/reactivate, and health. Paths in `docs/FRONTEND_API_GAP_BACKLOG.md` are not called.
