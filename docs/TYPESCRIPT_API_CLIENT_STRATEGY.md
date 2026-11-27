# TypeScript API client strategy

Both frontends (Super Admin in Phase 7, mobile in prompt 02) consume **one** contract: `docs/openapi.yaml` (0.19.0, 388 operations). Do not hand-write a second client, and do not call a path that is absent from the file.

## Generate types, not a runtime

Preferred tool: [`openapi-typescript`](https://github.com/openapi-ts/openapi-typescript) (types only, no runtime dependency in the app).

```powershell
cd c:\wamp64\www\TransportPro
cd super-admin
npm run generate:api
# writes packages/api-contract/schema.ts (openapi-typescript 7.13.0)
```

Phase 7-PRE runs that into a temporary directory to prove the file generates. The apps should generate into their own tree when they exist, for example `super-admin/src/api/schema.ts` and `mobile/src/api/schema.ts`, and commit the generator version in the app's lockfile. Do not add the generator to the Laravel `composer.json`.

## Rules for the generated types

- Money, fuel litres, odometer and mileage fields are **strings** (`DecimalString`). Do not parse them with `Number` for arithmetic. Format for display; send the string back.
- `null` means unknown. Do not coerce null to `0` or `"0.00"`.
- Discriminate mileage with `is_estimated` and `calculation_status`. Do not merge actual and estimated totals.
- GPS distance and odometer distance are different properties.
- FASTag calculated balance and provider-verified balance are different properties.
- Feature availability is `planned | implemented | available`. A `planned` code is not a button. `fastag.sync.synthetic` is not a live bank.
- Errors are `{ success: false, error: { code, message, details? } }`. Branch on `error.code` (`saas_feature_not_operational`, `fastag_live_api_disabled`, `period_locked`, and so on).
- Idempotent writes send `client_uuid` or `idempotency_key` once per form open.
- Platform calls use the cookie session. Mobile calls use the bearer token. Do not send a tenant `company_id` to a platform route.

## What not to generate a call for

The backlog in `docs/FRONTEND_API_GAP_BACKLOG.md`. Those screens render a blocked or future state. There is no operationId to import.

## CI

`backend` PHPUnit `OpenApiRouteCoverageTest` fails the build when a route and the specification drift. Regenerate TypeScript after a version bump. Do not weaken the exemption file to hide a route.
