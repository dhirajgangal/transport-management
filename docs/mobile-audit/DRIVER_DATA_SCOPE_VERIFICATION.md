# Driver data scope verification

**27 November 2026 · Confirmed unauthorized disclosure · Fix verified · Human approval pending**

## Approved policy · 28 November 2026

A driver needs an active linked profile. Expense reads require both authorship and current parent-trip assignment. Diesel reads require driver attribution and a vehicle assignment covering the fill timestamp. Trip-linked diesel also requires the matching trip driver and vehicle. Diesel from a prior assignment is read-only, including when a later assignment starts on the same vehicle. New entries and edits require current authorization. The Laravel policy and query scopes apply to direct routes, dashboard counts, and diesel and expense sync access. Owner and office staff routes retain their tenant permissions.

The mobile lists and detail screens start a fresh authorization check on focus and foreground resume. Payloads are discarded on blur, background, or failed refresh. A cache regression verifies the former successful amount is removed when a 403 arrives.

| Check | Result |
|---|---|
| Focused Laravel tests | 28 passed, 241 assertions across driver permissions, diesel and odometer, sync, and OpenAPI route coverage |
| Full backend regression | 259 passed, 1 skipped, 1,927 assertions. The skip requires five reference accounting workbooks unavailable in this environment. |
| Static checks | Full Pint and PHPStan passed. YAML parsed as OpenAPI 3.1.0. 397 operation IDs, zero duplicate paths or operation IDs, and zero undeclared path parameters. |
| Mobile checks | 74 tests passed across 9 suites. TypeScript and ESLint with zero warnings passed. |
| Database isolation | PHP tests used a separate socket-only MySQL instance with schema `transportpro_testing`. Android used the existing QA company in its own `transportpro_testing` schema. Only temporary synthetic records were created and removed. |

| Android scenario | Evidence |
|---|---|
| Signed in as the linked QA driver | [Driver home](evidence/driver-scope/approved-driver-home.png) |
| Expense list contained the driver's ₹123.45 expense only. The office expense detail was denied. | [Expense list](evidence/driver-scope/approved-own-expense.png) · [Office expense denial](evidence/driver-scope/approved-office-denied.png) |
| Assigned diesel showed ₹321.75. Its detail remained readable after the vehicle assignment ended. Edit denial was verified through Laravel. | [Diesel list](evidence/driver-scope/approved-own-diesel.png) · [Historical diesel detail](evidence/driver-scope/approved-historical.png) |
| Open expense detail displayed ₹123.45. Profile revoked while Expo Go was backgrounded. Resuming through Android Recents displayed permission denial and removed the amount. | [Before revocation](evidence/driver-scope/approved-before-revoke.png) · [On resume](evidence/driver-scope/approved-resume-denied.png) |
| Returning from diesel detail to the mounted list after profile revocation refreshed the list from one row to zero. | [Before blur](evidence/driver-scope/approved-before-blur.png) · [After focus](evidence/driver-scope/approved-refocus-empty.png) |
| Both lists returned zero after the profile link was revoked. | [Diesel](evidence/driver-scope/approved-unlinked-diesel.png) · [Expenses](evidence/driver-scope/approved-unlinked-expenses.png) |

## Original investigation · 27 November 2026

## QA ownership

Read-only inspection of the live MySQL fixture on `transportpro_testing` found the following. The health endpoint on port 8001 independently identified that schema. The initial checkout was clean at `bc02e0a`.

| QA record | Database observation |
|---|---|
| QA driver login | User 37. All six company driver profiles (7–12) had null `user_id`. The company had zero driver–vehicle assignment rows. |
| Ten trips | IDs 5–14, all assigned to profiles 7–12. None belonged to this login. |
| Three diesel entries | IDs 2–4, all on vehicle 7. All three had null `driver_id`, `trip_id`, and `created_by`. Each displayed 50.000 L and ₹4,500.00. |
| Two trip expenses | IDs 3 and 4, both on trip 5 assigned to profile 7. Both had null `created_by`. |

## Cause and enforcement

Laravel applies company scope via the models and obtains the driver profile via verified membership and the active company. The operations controllers enforce row access. There is no independent entry policy in the serializer. A nullable equality in the diesel list selected all unassigned rows for a missing profile. The original diesel detail check already denied that case. Expense lists selected unassigned parent trips by the same mechanism, and the detail check converted both missing IDs to zero. The two existing QA expenses happened to be on an assigned trip. A synthetic unassigned trip was necessary to exercise the expense defect.

- Standard and driver-prefixed diesel lists, detail authorization, and dashboard counts use the same scoped query. An attributed trip entry must match the assigned trip driver and vehicle. A standalone entry must match both the driver and an open assignment to its vehicle. Missing profiles see zero rows. A vehicle match alone is insufficient.
- Expense lists and counts require a non-null assignment on the parent trip. Detail and its shared update guard reject missing profiles. The existing regression allows an owner-entered expense on the driver's own trip. The driver trip shortcut also excludes unassigned trips for unlinked logins.
- A driver cannot create a diesel entry without a linked profile or add an expense to an unassigned trip through a null match. This preflight covered read authorization. Diesel write-target assignment validation in the create/update service remains a separate review item before financial mutation work.
- The mobile lists use the standard GET endpoints, and details use their standard ID routes. The driver-prefixed collections use the same restrictions. Both API resources return operational fields including the authorized decimal amount and receipt reference. They do not serialize trip freight, profit, or ledger balances. Fixed/office vehicle expense list and detail have separate driver denials. No mobile code or schema change was required.

## Executed checks

| Check | Evidence |
|---|---|
| MySQL production-route feature tests | 9 passed, 89 assertions across DriverPermissionsAndProfitTest and DieselAndOdometerTest. Covered standard/driver lists, pagination and filters, linked and unlinked profiles, unassigned rows and trips, mismatched vehicle, direct denial, staff access, cross-tenant 404 and dashboard counts. Existing same-trip owner-entered expense and diesel arithmetic regressions also ran. |
| Fixture isolation | Invoked PHPUnit with temporary subclasses of those two suites. Each replaced `refreshDatabase()` with a check of `SELECT DATABASE()` followed by Laravel's `beginDatabaseTransaction()`. Tests used the original suite methods, production routes, middleware, controllers, resources and MySQL. Teardown rolled back synthetic rows. No migration, reseed, or fixture wipe. |
| PHP checks | Pint and targeted PHPStan on all six changed PHP files. PHPStan reported zero errors under PHP 8.5.12. |
| Mobile | `npm test -- --runInBand --watchman=false` passed 72 tests / 9 suites. `npm run typecheck` and `npm run lint` exited 0. Expo Doctor's prior 20/20 is historical. |
| Environment | macOS Darwin 25.6, ADB 36.0.0, Medium_Phone on emulator-5554, Expo Go 58.0.6, Metro 8082 and API 8001 reused. Java 17.0.16 available, Maestro absent from PATH. |

## Native evidence

Expo Go used the real API at `10.0.2.2:8001/api/v1` in Gujarati. Captures are device screenshots, outside the visual-baseline manifest.

| Observation | Screenshot |
|---|---|
| Unlinked QA driver saw all three diesel amounts before correction | [Original list](evidence/driver-scope/before-diesel.png) |
| Revisiting the already-mounted list retained its earlier response. Pull-to-refresh produced zero and the empty state. | [Mounted list](evidence/driver-scope/mounted-before-refresh.png) · [Refetched list](evidence/driver-scope/refreshed-diesel.png) |
| Signed-in driver saw zero expenses. Known QA diesel 2 and expense 3 detail links showed permission denial with no entry values. | [Expenses](evidence/driver-scope/after-expenses.png) · [Diesel denial](evidence/driver-scope/denied-diesel.png) · [Expense denial](evidence/driver-scope/denied-expense.png) |
| After force-stopping Expo Go, immediate protected deep links lacked a usable driver identity and displayed denial. This is not evidence of an authenticated empty list. | [Cold profile](evidence/driver-scope/cold-profile.png) · [Cold diesel](evidence/driver-scope/cold-diesel.png) · [Cold expenses](evidence/driver-scope/cold-expenses.png) |
| After explicit QA driver login, the company and identity were visible on Home. Both lists returned zero. | [Identity](evidence/driver-scope/qa-driver-home.png) · [Diesel](evidence/driver-scope/fresh-login-diesel.png) · [Expenses](evidence/driver-scope/fresh-login-expenses.png) |

## Decisions raised in the original investigation

1. The role matrix says “own entries” for expenses. An existing production-route regression explicitly permits owner-entered expenses on the assigned driver's trip. Confirm whether authorship is also required. The existing positive case is preserved pending that decision.
2. For a standalone diesel entry, confirm whether a driver should retain historical access after their assignment ends. The fix conservatively uses the open-assignment rule already used for vehicle access.
The decisions above were resolved on 28 November. TEST-06 remains open. Positive reads for an assigned driver were exercised through Laravel routes. The emulator runs covered the unlinked QA driver. No SQLCipher, offline writes, or subsequent correction phase was authorized.
