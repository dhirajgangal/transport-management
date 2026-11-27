# Frontend API gap backlog

Phase 9 closed four mobile read gaps. The rows below still have no route, or they have a route whose business result is intentionally withheld. Do not invent those paths in a client.

## Resolved as reads in Phase 9 (ADR-053)

| Item | Route | What the test showed |
|------|-------|----------------------|
| Vehicle expenses awaiting approval | `GET /api/v1/accounting/vehicle-fixed-expenses` | Staff can enter a `draft`. Staff with only `expenses.enter` receive 403 on the list. The owner list returns status `draft`, amount `750.00`, a null journal, and `posting: not_performed`. |
| Compensation rate read | `GET /api/v1/driver-compensation/rates` | Suggested defaults are `900.00` and `1400.00`. Stored company rows are not overwritten. A driver asking for another `driver_id` receives 403. |
| Fuel tank movement read | `GET /api/v1/fuel-tank-movements` | A drain of `10.000` litres is listed. Opening litres are null when no known trip reading exists. |
| Fleet-wide mileage | `GET /api/v1/mileage-reports/fleet?basis=actual\|estimated` | Omitting `basis` is 422. Actual and estimated are not combined. `measurement_method_default` is null. Cross-month policy stays `pending`. Drivers receive 403. |

The stored approval status is `draft`, not `entered`.

## Still blocked

| Item | Current implementation | Missing | Screens | Blocker |
|------|------------------------|---------|---------|---------|
| FASTag reversal | Toll, recharge, refund, and aggregate writes exist. `POST .../refunds` is the refund. | A reversal that preserves the original journal and does not recognize the toll expense twice | M22-FT-05 | B-02. Not implemented in Phase 9 |
| Platform FASTag provider catalog | Tenant `GET /accounting/fastag/providers` | Platform-scoped read with no tenant credentials | SA22-01, SA22-02 | B-FASTAG-01 |
| Integration health | `GET /api/v1/health` | Per-integration status | SA22-05 | B-FASTAG-01, B-SaaS-02 |
| Support-access grants | Redacted `GET /platform/audit-events` | Request, approve, expire, revoke | SA22-06, SA22-07, SA22-08 | No table and no route |
| GPS retention configuration | `retention_days` null, purge disabled | Platform retention policy | SA22-09 | B-GPS-01 |
| Payment provider settings | `live_gateway_enabled` false. Test webhook only | Provider status without a credential form | SA22-10 | B-SaaS-02 |

Partial screens that already have a contract stay in `docs/MOBILE_SCREEN_API_MATRIX.md`. Their blocked actions are not new routes.
