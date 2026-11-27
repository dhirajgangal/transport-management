# OpenAPI coverage report (Phase 7-PRE)

**Specification:** `docs/openapi.yaml` **0.19.0**
**Check:** `php artisan test --filter=OpenApiRouteCoverageTest` (also part of the full suite)

## Result

| | 0.18.0 | 0.19.0 |
|--|------:|------:|
| Supported `/api/v1` operations | 388 | 388 |
| Documented operations | 252 | **388** |
| Undocumented supported operations | 136 | **0** |
| Documented operations with no route | not measured | **0** |
| Unique `operationId` | partial (105 missing) | **388 / 388** |
| Coverage | 252/388 = 64.9% | **100%** |

The earlier "136" figure is confirmed. `route:list` reported 388 routes because Laravel counts `GET|HEAD` as one route. OpenAPI documents the GET once. HEAD is an exemption, not a missing operation.

## What 0.19.0 added

136 operations, including every V2.2 screen route that was implemented but undocumented: compensation entries and rates, salary history and payments, advance settlement and reimbursement, Cash Credit statement, FASTag recharge, individual toll, statement and mappings, reconciliation suggest, driver trip complete, round-trip report, and platform SaaS features, plan patch, and plan versions.

Request bodies were generated from the controller validation rules. Decimal fields use `DecimalString` (a string, not a JSON number).

## Exclusions

Only `HEAD` and `OPTIONS`, with reasons in `docs/openapi.exemptions.json`. The coverage test rejects any other exemption. Non-API framework routes are listed in `docs/API_ROUTE_INVENTORY.md` and are outside the `/api/v1` contract.

## V2.2 screen readiness after this pass

| App | API ready | Partial | Blocked | Future integration |
|-----|----------:|--------:|--------:|-------------------:|
| Mobile (43) | 21 | 22 | 0 | 0 |
| Super Admin (10) | 0 | 4 | 2 | 4 |

Partial screens have a working contract plus a blocked action or a pending client decision (for example FASTag reversal, or a mileage method with no approved default). Blocked: SA22-06 and SA22-07 (no support-grant API). Future: SA22-01, SA22-02, SA22-09, SA22-10 (provider catalog, GPS retention, payment-provider settings — no route, external dependency).
