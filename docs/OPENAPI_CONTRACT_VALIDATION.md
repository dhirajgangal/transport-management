# OpenAPI contract validation (Phase 7-PRE)

Specification: `docs/openapi.yaml` **0.19.3**. 388 operations, 388 unique `operationId` values, 0 duplicate path keys. 0.19.3 adds response schemas for company subscription, usage, billing, lifecycle actions, and the platform audit list. It does not add routes.

## Route coverage (PHPUnit)

`tests/Feature/Contract/OpenApiRouteCoverageTest.php`, included in the full suite:

- Every supported `/api/v1` method+path is in `docs/openapi.yaml`.
- Every OpenAPI operation has a matching route.
- Every operation has a unique `operationId`.
- Every `{param}` in a path is declared as a required path parameter.
- The exemption file only allows HEAD and OPTIONS, and each exemption has a reason.

Full suite on `transportpro_testing` (2026-11-26): **254 tests, 1755 assertions, PASS**. The 2026-11-25 run was 250 tests / 1654 assertions.

## Structural lint (Redocly 2.83.0)

```powershell
npx --yes @redocly/cli lint docs/openapi.yaml --config docs/redocly.structural.yaml
```

Result on 2026-11-26 for 0.19.3: **valid, exit 0**. Rules: `struct`, `no-unresolved-refs`, `no-identical-paths`, `operation-operationId`, `operation-operationId-unique`, `path-parameters-defined`, `security-defined`.

The recommended preset on the same file is not a pass: **115 errors and 239 warnings**. The first reported rule is still `operation-summary`. That preset is a style gate. It is not the coverage gate.

`no-ambiguous-paths` is off in that config for one pair Laravel already disambiguates: `/accounting/fastag/reconciliation/{reconciliation}/review` and `/accounting/fastag/reconciliation/suggest-individual/{staged}`. The static segment wins at runtime. Both operations stay documented. The paths were not renamed.

The 2026-11-25 recommended-preset count was 122 errors and 244 warnings. The 2026-11-26 count is 115 errors and 239 warnings. Missing summaries were not backfilled.

Fixes applied before the structural lint passed:

- Error descriptions that contained commas are quoted, so YAML no longer treats the rest of the sentence as extra properties.
- OAS 3.0 `nullable: true` (15 fields) is now an OpenAPI 3.1 type array such as `[string, "null"]`.
- Public operations declare `security: []`: health, company registration, password forgot/reset, platform login, mobile login, and `POST /saas/payment-webhooks/test` (HMAC, not Sanctum).

## TypeScript generation

`openapi-typescript` **7.13.0**:

```powershell
npx --yes openapi-typescript@7.13.0 docs/openapi.yaml -o .openapi-types-check/schema.ts
```

Exit 0. `DecimalString` generates as `string`. Amount, litre, and odometer fields that use that schema are not typed as `number`. Output is gitignored (`.openapi-types-check/`). No frontend app was scaffolded.

## Rules the document follows

- OpenAPI 3.1.0.
- Security schemes: `sanctumBearer` (mobile token), `sanctumCookie` (platform SPA).
- Errors use `ApiError` (`error.code`, `error.message`, optional `details`).
- Success uses `ApiSuccess` (`success`, `data`, optional `meta.page` / `per_page` / `total`) on the operations added in 0.19.0.
- File upload: `multipart/form-data` when a validation rule is `file`.
- File download: `application/octet-stream` when the controller returns a download.
- Nullable fields use a 3.1 type array. Unknown money is null, not `"0.00"`.
- Enums that the generator could read (`in:` lists and backed enums referenced as `Rule::enum`) are listed. `min:` / `max:` are not treated as enums.

## Not claimed

A green coverage test does not mean every response property is expanded. See the precision limits in `docs/API_ROUTE_INVENTORY.md`. The 337 generated Postman requests were not executed.
