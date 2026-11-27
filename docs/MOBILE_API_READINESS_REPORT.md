# Mobile API readiness report

Phase 9 stops here. Mobile Phase 2 master screens are at their own human approval gate in `mobile/`. The product is not production-ready while the blockers in `docs/BLOCKERS.md` remain open. Native visual approval is pending.

## Baseline that was re-measured

Phase 8C closed at 255 tests and 1809 assertions, OpenAPI 0.19.4, and 393 operations. This phase did not treat that count as the new result.

`backend/phpunit.xml` forces `DB_DATABASE=transportpro_testing`. The development database `transportpro` was not wiped. Live Playwright, when run, uses `transportpro_e2e`.

## Contract

OpenAPI **0.19.5**. Structural Redocly lint passed. `OpenApiRouteCoverageTest` passed (2 tests, 11 assertions). Operation ids: **397**, all unique. TypeScript regeneration wrote `packages/api-contract/schema.ts` with `openapi-typescript` 7.13.0. The four new operations are in that file.

New routes:

| Operation | Behavior verified |
|-----------|-------------------|
| `getAccountingVehicleFixedExpenses` | Draft queue. Staff entry is allowed. Staff list is 403. No journal is posted. |
| `getDriverCompensationRates` | Suggested defaults 900.00 and 1400.00. Stored rates are not overwritten. A driver cannot request another driver. |
| `getFuelTankMovements` | Drain history. Opening litres are null when no known reading exists. |
| `getMileageReportsFleet` | Missing `basis` is 422. Actual and estimated are not combined. Drivers are 403. |

`Phase9MobileReadinessTest` passed with 28 assertions. Postman collection was synced. Those four GET requests were executed by PHPUnit on `transportpro_testing`. They were not clicked in the Postman app.

FASTag reversal was not added (ADR-053, B-02, B-FASTAG-04).

## Screens

Verified from the files, not from the prompt's claim alone:

| Source | Count |
|--------|------:|
| `TransportPro_Mobile_UI_V2_1/screen-inventory.csv` | 147 |
| V2.2 new | 29 |
| V2.2 updated (already inside the 147) | 14 |
| Unique | 176 |
| V2.2 PNGs generated | 0 |

Readiness in `docs/mobile-screen-readiness.json`:

| Status | Count |
|--------|------:|
| API_READY | 20 |
| PARTIAL | 141 |
| BLOCKED_CLIENT_DECISION | 8 |
| BLOCKED_PROVIDER | 7 |
| API_MISSING | 0 |

`API_READY` is limited to screens with no server call, the auth contract inspected in this phase, and the three reads whose response fields were asserted. The other V2.1 screens stay `PARTIAL` even where a module route exists. M22-FT-05 stays `PARTIAL` because refund exists and reversal does not. M22-FM-06 stays `PARTIAL` because B-MILE-01 and B-MILE-02 are open.

Missing V2.2 PNGs and their nearest V2.1 references are listed in `docs/MOBILE_SCREEN_INVENTORY_V2_2.md`. No PNGs were generated.

## Authentication, sync, GPS, money

Mobile bearer tokens stay separate from the Super Admin cookie. Expiration is `SANCTUM_TOKEN_EXPIRATION_MINUTES` (default 30 days). There is no refresh token. Future clients must use platform secure storage.

Sync still uses protocol 1.0. Pending operations are kept when the cursor expires and when the subscription expires. Sync does not post journals or skip period locks.

GPS server routes are unchanged. Android and iOS background tracking were not run. B-GPS-01 through B-GPS-03 stay open. The live map and the live gateway stay off.

Driver responses still omit freight, profit, party and pump balances, and other vehicles. Advances stay advances. Cash Credit interest stays the interest expense. FASTag recharge stays separate from toll expense.

## Subscription mutations

`test_trial_extension_suspend_and_reactivate_mutate_the_stored_trial` passed with 16 assertions. It extended a stored trial by 9 days, suspended that same subscription id, and reactivated it to `active`. `test_upgrade_request_and_platform_apply_preserves_old_version_contract` remains the successful plan-change apply. A missing id was not treated as success.

## Visual baselines

`updateSnapshots` was not switched on. The three baselines that still match (login, MFA, access denied) were not replaced. The eleven signed-in candidates in `super-admin/e2e/screenshots/phase-8c/baseline-candidates/` are still waiting for a person to approve them. Phase 9 does not approve them.

## Quality gates

Recorded from the commands in this phase.

| Check | Result |
|-------|--------|
| Phase9MobileReadinessTest | PASS, 1 test, 28 assertions |
| Trial extend, suspend, reactivate | PASS, 1 test, 16 assertions |
| Full PHPUnit on `transportpro_testing` | PASS, **257 tests, 1853 assertions** |
| Pint `composer lint` | PASS |
| PHPStan one process | PASS, 0 errors |
| OpenAPI structural lint | PASS |
| OpenAPI route coverage | PASS, 2 tests, 11 assertions |
| `npm run generate:api` | PASS |
| ESLint | PASS, 0 warnings |
| Vitest | PASS, 15 tests |
| Production build | PASS (`tsc -b` and Vite) |
| Mocked Playwright except baselines | PASS, 13 tests |
| Approved light baselines | 3 passed, 11 failed. Snapshots were not updated |
| Live Playwright | First run 5 passed and 1 timed out on a plan heading after reload. The same test passed on retry (34.5s). Ports 5174 and 8010. Database `transportpro_e2e` |

## What prompt 02 may do after approval

Follow `docs/MOBILE_PHASE_1_IMPLEMENTATION_PLAN.md`. Do not start it from this phase.

## Mobile Phase 3

Trip, diesel, expense, and advance screens are in `mobile/` and are at their human approval gate. Native visual approval is pending. OpenAPI remains 0.19.5. The only backend change is the driver check on trip-expense show and update.

## Mobile Phase 4

Accounting screens are in `mobile/` and are at their human approval gate. Native visual approval is pending. OpenAPI stays 0.19.5. No backend migration or accounting policy change was made. Operational sync, GPS, live FASTag banks, partner distribution posting, monthly close, and vehicle capitalization were not started. Phase 4.1 and Phase 5 are at the human approval gate. Protocol 1.0 is implemented in the client. SQLite inserts stay refused until `PRAGMA cipher_version` succeeds. The next plan is `docs/MOBILE_PHASE_6_IMPLEMENTATION_PLAN.md`. Do not start GPS from this report.
