# Mobile progress

## SaaS, registration and customer support batch · 4 December 2026 · awaiting approval

Not committed. API and app must ship together.

- Registration, two-step onboarding, forgot/reset password, plans and free trial, subscription status/usage/invoices, locked and limit states, support tickets and replies, in-app notifications.
- Jest 490 passed (32 suites); TypeScript and ESLint passed.
- Emulator against the isolated API, synthetic data: registration, onboarding, trial, dashboard, vehicle limit, expired lock, ticket, reply, notifications, forgot/reset forms; Gujarati and Hindi dark on selected screens. Evidence in `docs/mobile-audit/evidence/saas-batch/`. Last small edits (notification subtitle, quota title, onboarding note when expired) were not re-seen on device.
- Not run on device: a completed password reset, invoices with data, a paid plan, office staff and driver views.
- Screens: 72 of 176 complete (was 64), 13 missing (was 25), 18 blocked. No visual comparison with reference PNGs.

## Partner capital, investment and profit distribution batch · 3 December 2026 · awaiting approval

Not committed. API and app must ship together.

- Partner accounts and statements, investment records, profit-sharing schemes with previews, three partner reports, unallocated and non-trip figures, closing preview figures, FASTag evidence attachment.
- Jest 487 passed (31 suites); TypeScript and ESLint passed.
- Emulator against the isolated API, synthetic data: current opening and payment, investment record, scheme create/stages/activate/preview/export, partner and cost reports, closing preview, FASTag evidence by camera; Hindi and Gujarati dark on selected screens. Evidence in `docs/mobile-audit/evidence/partner-batch/`.
- Not run on device: capital contribution/withdrawal form, group scheme, new version, driver refusal.
- Screens: 64 of 176 complete (was 56), 25 missing (was 28), 18 blocked (was 23).

## Reports, profit and loss and monthly closing batch · 3 December 2026 · awaiting approval

Not committed. API and app must ship together; one new migration.

- Reports hub, eleven report views with export, monthly review, payment account create/edit/archive, capital statement export, FASTag provider balance record.
- Jest 484 passed (30 suites); TypeScript and ESLint passed. Emulator against the isolated API; evidence in `docs/mobile-audit/evidence/reports-batch/`. Excel and PDF contents of sample exports were read and matched the screen.
- Fixed: trips without a planned date were left out of trip reports; Hindi/Gujarati statement PDFs showed boxes for English text and misplaced vowel signs.
- Screens: 56 of 176 complete (was 51), 28 missing (was 32).

## Accounting and ledger completion batch · 3 December 2026 · awaiting approval

Not committed. API and app must ship together.

- Opening balances, receivables/payables ageing, unallocated payments, receipt and pump-payment lists with allocation and reversal, statement filters and Excel/PDF export, FASTag wallet edit/close/reopen.
- Jest 481 passed (29 suites); TypeScript and ESLint passed. Emulator against the isolated API; evidence in `docs/mobile-audit/evidence/ledger-batch/`. Export files were shared but their contents not opened.
- Screens: 51 of 176 complete (was 45), 32 missing (was 35).

## FASTag and statement reconciliation batch · 3 December 2026 · awaiting approval

Not committed. API and app must ship together. No live bank integration.

- Wallet detail (mapping, balance check), import mapping/preview/check, reconciliation and difference review, tolls by vehicle; wallet, toll, refund, aggregate, loan and Cash Credit creation are restart-safe; daily-total toll now asks for the vehicle.
- Jest 478 passed (28 suites); TypeScript and ESLint passed. Synthetic CSV run on the emulator against the isolated API; evidence in `docs/mobile-audit/evidence/fastag-batch/`.
- Second emulator run: wallet creation, recharge, refunds, trip-total toll, XLSX import, loan/Cash Credit/aggregate resend. Fixed the recharge-refund balance sign (server) and missing payment account (app).
- Screens: 45 of 176 complete (was 37), 35 missing (was 41).

## Loans, EMI and Cash Credit batch · 3 December 2026 · awaiting approval

Not committed. API and app must ship together.

- Loan and Cash Credit detail screens; money entries saved on the phone and resent or discarded by key; several advance returns and settlement reversal; receipt camera (`expo-image-picker`); fixed a quote heading that described salaried drivers as daily-rate.
- Jest 476 passed (27 suites); TypeScript and ESLint passed. Emulator against the isolated API, including salaried pay; evidence in `docs/mobile-audit/evidence/loans-batch/`.
- Screens: 37 of 176 complete (was 27), 7 unverified (was 14).

## Diesel, expenses and driver pay batch · 3 December 2026 · awaiting approval

Not committed. API and app must ship together.

- Expense approval and rejection, pending and approved totals, settlement actions, driver reimbursement, driver pay and salary screens, diesel verification, odometer, trip heading from load places.
- Jest 473 passed (26 suites); TypeScript and ESLint passed. Workflow run on the emulator against the isolated API; evidence in `docs/mobile-audit/evidence/settlement-batch/`.
- Screens: 27 of 176 complete (was 15), 41 missing (was 44). Details in `MOBILE_REQUIREMENTS_STATUS.md`.

## Trips, team and archive batch · 3 December 2026 · awaiting approval

Not committed. API and app must ship together.

- Team list, role change, access removal, invitations screen; archived vehicles and drivers with restore; group membership end.
- Loads: party, material, places, dates, freight basis, server calculator, edit and delete. Stops. Advance totals by mode. Searchable selectors.
- Found on the emulator and fixed: a refused (422) save replayed the old refusal on every retry; trip totals stayed stale after adding an expense; the settlement balance was labelled "Recoverable from the driver" although it also covers money owed to the driver.
- Jest 469 passed (25 suites), TypeScript and ESLint passed. Four-load round trip run on the emulator against the isolated API; evidence in `docs/mobile-audit/evidence/trips-batch/`.

## Vehicles, drivers and master data · 3 December 2026 — implemented, not committed

- A-FUNC-03: file-picker failures are shown. A-FUNC-06: a receipt or document is sent once and replayed under the same key. A-FUNC-07: an edit can clear a stored field.
- Vehicle groups, any number of partners, team and invite screens, fuller vehicle, driver, party and pump fields, searchable selectors, format validation.
- Screens: 9 of 176 complete (was 6), 48 missing (was 52). Modules 2 and 3 have no missing screen.

Jest 464 passed (24 suites); TypeScript and ESLint passed. PHPUnit Masters 16 and Operations 48 passed on `transportpro_testing`. Android emulator against the isolated server: vehicle create, edit, assign, upload, archive; driver create, edit, archive; group, three-partner ownership and invite. Gujarati dark checked on three forms; Hindi not checked. What was not verified: `MOBILE_REQUIREMENTS_STATUS.md`. Evidence: `mobile-audit/evidence/masters-batch/`. API and app must ship together for upload replay.

## Financial forms and accounting usability · 3 December 2026 — implemented, not committed

- Concurrent tests for receipts, pump payments, recharges, cancel-versus-post, allocations and account creation; no failures found in the posting logic.
- FASTag recharge is saved before sending and recovered like transfers.
- A-FIN-02 to 06: named pickers replace typed record IDs; interest mode, advance payment mode and provider are chosen by the user; confirmation lists what is sent.
- Payment, FASTag and capital statements show transaction rows (latest 100).
- UI-12: the keyboard no longer covers footer buttons on Android.

Jest 461 passed (23 suites); TypeScript and ESLint passed. PHPUnit Accounting, Fastag, Fuel, Operations: 202 passed. Details and unchecked items: `MOBILE_REQUIREMENTS_STATUS.md`. Evidence: `mobile-audit/evidence/forms-batch/`.

## Money safety and driver access · 3 December 2026 — implemented, not committed

- RB-1: party receipts and pump payments are saved on the device before sending and recovered like transfers (send again, check status, discard). The server returns the original for a repeated key.
- RB-2: each allocation posts once and has its own journal; reversal also reverses allocation journals; negative and malformed amounts are refused.
- S-01: drivers reach trip mileage and fuel readings only for their own trip.
- A-FIN-01: FASTag entries use a named wallet picker and post to the selected wallet.

Jest 459 passed (22 suites); TypeScript and ESLint passed. PHPUnit Accounting, Fuel, Operations, Fastag: 197 passed on `transportpro_testing` (disposable MySQL, port 33417). Android emulator against the isolated server: a receipt with a dropped reply survived a restart and posted once; a pump payment was confirmed by status check; a recharge reached the second wallet. S-01 checked against the isolated API, not on screen. Hindi and Gujarati wording of the new strings is unreviewed. iOS unverified. Evidence: `mobile-audit/evidence/rb-batch/`.

## Premium UI UI-11, languages and accessibility · 3 December 2026 — approved

Hindi, Gujarati and large-text walk on the Android emulator; fixed a crash on 14 accounting screens, touch sizes, a covered list and untranslated words. Jest 456 passed across 22 suites; TypeScript and ESLint passed. TalkBack and iOS are unverified. Programme record: [UI progress](mobile-audit/UI_PROGRESS.md), [verification](mobile-audit/UI_VERIFICATION.md).

## Premium UI UI-10, light and dark · 2 December 2026 — approved

Every reachable owner and driver screen reviewed in both themes on the Android emulator; contrast and theme-following faults fixed. Jest 451 passed across 20 suites; TypeScript and ESLint passed. iOS is unverified. No visual baseline. Programme record: [UI progress](mobile-audit/UI_PROGRESS.md), [verification](mobile-audit/UI_VERIFICATION.md).

## Premium UI rollout UI-09, driver · 29 November 2026 — approved 2 December 2026

UI-08 was approved. Driver home, trips, trip, diesel, expense and receipt screens now use the approved design. Jest 432 passed across 18 suites; TypeScript and ESLint passed. Android emulator against the isolated server only. iOS is unverified. No visual baseline. File upload (U-01) was fixed afterwards: Jest 437 passed across 19 suites; receipts, a vehicle document and a FASTag statement uploaded on the Android emulator. **Open fault:** the server lets a driver read another driver's trip mileage preview (S-01). Programme record: [UI progress](mobile-audit/UI_PROGRESS.md), [verification](mobile-audit/UI_VERIFICATION.md).

## Premium UI rollout UI-08, owner and staff · 29 November 2026 — at the approval gate

The UI-07 pilot was approved. Master, document, diesel, expense, accounts, staff home, subscription and state screens now use the approved design. Accounting entry forms and statement rows wait for corrections A3 to A5. Jest 421 passed across 17 suites; TypeScript and ESLint passed. Android emulator against the isolated server only. iOS is unverified. No visual baseline. Programme record: [UI progress](mobile-audit/UI_PROGRESS.md), [verification](mobile-audit/UI_VERIFICATION.md).

## Premium UI pilot UI-03 to UI-07 · 29 November 2026 — at the approval gate

Shared header, container, back behaviour and navigation stack across the app; redesigned login, dashboard, trip list, trip details, create trip, bottom navigation, profile and settings. Jest 409 passed across 16 suites; TypeScript and ESLint passed. Android emulator against the isolated server only. iOS is unverified. No visual baseline. Programme record: [UI progress](mobile-audit/UI_PROGRESS.md), [verification](mobile-audit/UI_VERIFICATION.md).

## Driver Security Preflight · 28 November 2026

On Android, the driver saw their own expense and historical diesel. The office expense and the revoked expense detail were denied. Mobile Jest passed 74 tests across 9 suites. TypeScript and ESLint passed. [Verification](mobile-audit/DRIVER_DATA_SCOPE_VERIFICATION.md)

## Correction A1.2 — navigation at the approval gate (27 November 2026)

Dashboard and profile destinations that returned to Home now open. Expo Router was sending `href: null` tabs back to Home. The profile Log out bar no longer sits on top of the last row; a row on the fold still needs a scroll. Owner, staff home, and driver home were checked on `emulator-5554` against `transportpro_testing`. The QA driver finance route shows permission denied and no amount. Report: `docs/mobile-audit/CORRECTION_A1_2_NAVIGATION.md`.

Jest: 9 suites, 72 passed. TypeScript and ESLint passed. Expo Doctor 20/20. PHPUnit was not run, so the QA rows were not wiped. **STOP.** Correction A2 was not started.

## Correction A1.1 — identity closure at the approval gate (27 November 2026)

A-SEC-01 is **VERIFIED** on emulator `emulator-5554` with Expo Go 58.0.6 against `transportpro_testing` at `http://10.0.2.2:8001/api/v1`. Alpha's FASTag statement showed ₹4,181.50 and Beta's showed ₹7,264.25. The other company's account id showed denial and no amount. After logout, the driver opening the same route saw denial and no amount. An invalid toll date returned a validation message and left the owner signed in.

`transportpro` was not wiped. Jest: 8 suites, 70 passed. TypeScript and ESLint passed. Expo Doctor 20/20. Backend auth and driver tests: 9 passed, 49 assertions. A native delayed response, a native attachment download, and a real pending SQLite row were not executed. SQLCipher remains Phase 5.1. **STOP.** Correction A2 was not started.

## Mobile Phase 1 — foundation, design system, authentication, role navigation

Status: **at the approval gate**. Native visual approval is **pending**. The eleven Phase 8C Super Admin screenshot candidates were not touched. The three approved authentication baselines were not overwritten. `transportpro` was not wiped. No backend migration or business route was added.

Workspace: `mobile/` (the reserved app directory). Expo SDK 58.0.26, React Native 0.88.1, Expo Router, TypeScript strict. Entry is `expo-router/entry`.

### Commands on 2026-11-26

| Command | Result |
|---------|--------|
| `npx tsc --noEmit` in `mobile/` | Passed after React 19.3.0. The first pass was before that pin. The pin left `useState` imported from React Native; that import was corrected and typecheck passed again. |
| `npx eslint .` in `mobile/` | Passed |
| `npx jest --ci` in `mobile/` | **13 passed** (mocked token store, session decisions, SQLite SQL, connectivity). No device. |
| `npx expo-doctor` | **18/18 passed** after React and react-dom were set to 19.3.0. An earlier run was 17/18 while those packages were 19.3.1. |
| `php artisan test --compact tests/Feature/Auth/MobileAuthTest.php` | **5 passed, 30 assertions** on `transportpro_testing`. |
| Android `adb devices` | Daemon started. **No device attached.** No AVD directory. Emulator binary exists at `%LOCALAPPDATA%\Android\Sdk\emulator\emulator.exe`. |
| Maestro `mobile/.maestro/login.yaml` | File only. **Not executed.** |
| iOS | Not available on this Windows machine. |

Node v22.12.0 prints an Expo engine warning (`>=22.13.0`). Expo Doctor did not fail that check.

### Decisions kept

- Bearer token in Expo SecureStore. Not AsyncStorage, not SQLite, not logs.
- No refresh token.
- SQLite schema version 1 from `docs/MOBILE_SQLITE_SCHEMA_HANDOFF.md`, plus `user_id`, `company_id`, and `quarantined`. Storage is **not** encrypted. SQLCipher remains a production decision.
- Logout and company switch quarantine pending rows with `UPDATE`. They do not `DELETE` them. Token expiry and subscription denial do not delete them.
- Sync engine status is disabled. Protocol stays `1.0`.
- Drivers do not get owner finance routes. Freight, profit, and party or pump balances are not rendered.
- Live payment, live FASTag bank sync, live maps, and GPS collection are not in this version.
- Account `900.00` / `1400.00` compensation defaults were not changed. No accounting rule was changed.

### Not approved

Native screenshots were not captured in the first foundation pass. Phase 1.1 replaces the generic signed-in home with the V2.1 owner dashboard shell: branded header, income and stat cards without sample amounts, seven module cards with kit icons, and the Home / Vehicles / Trips / Accounts / More icon tab bar. Language and appearance stay on More.

## Mobile Phase 2 — master data at the approval gate

Status: **at the human approval gate**. Native visual approval is **pending** for Phase 1, Phase 1.1, and Phase 2. `docs/MOBILE_PHASE_2_IMPLEMENTATION_PLAN.md` was not in the repository. No backend file changed. `transportpro` was not wiped. Trips, diesel transactions, expense transactions, accounting, sync, GPS, and live providers were not started.

`adb devices` on 2026-11-26 listed no attached device, so no native screenshot was saved.

### Dashboard correction

The income card measured its own width and draws the gradient to that width, with padding inside the rounded clip so the chart icon stays inside the card. Stat tiles use two equal columns instead of `48%` plus a 12px gap, which had pushed the row wider than the screen. The greeting and company line use one line and a shrinking column so they do not run into the vehicles shortcut. That shortcut is the truck tile from the reference, not a second settings control. Settings stays on More. Scroll content adds bottom padding plus the safe-area inset. Vehicle count comes from `GET /vehicles` pagination `total`. Running trips come from `GET /dashboard/operations` `active_trips`. Recognised income, preliminary result, and outstanding collection stay `—`.

### Commands

| Command | Result |
|---------|--------|
| `npx tsc --noEmit` | Passed |
| `npx eslint . --max-warnings 0` | Passed |
| `npx jest --ci tests/masters.test.ts tests/shell.test.ts tests/foundation.test.ts` | **23 passed** |
| `npx expo-doctor` | **20/20 passed** |
| Existing Laravel master tests on `transportpro_testing` | `php artisan test --compact` for `VehicleMasterTest`, `MasterDataTest`, and `VehicleGroupAndPartnershipTest` — **15 passed, 67 assertions**. Full backend suite was not re-run because no backend file changed. |

### Not done on a device

Create, edit, archive, assign, upload, and download were not exercised against the Maruti Logistics company. The client tests cover query building, decimal strings, the 100.00 partnership total, offline refusal, driver field stripping, and 403/422 session handling. Server behavior remains those Laravel tests: **15 passed, 67 assertions** on `transportpro_testing`. The full backend suite was not re-run because no backend file changed.

## Mobile Phase 3 — trips, diesel, expenses, and advances at the approval gate

Status: **at the human approval gate**. Native visual approval is **pending**. Phase 2 screens are not visually approved. `transportpro` was not wiped. Operational sync, GPS, and live providers stay disabled. Accounting journals, partner distribution, and monthly close were not started.

The Phase 2 vehicle count already uses `GET /vehicles?per_page=1` and `meta.total`, so the dashboard figure is the authorized total and not the length of the loaded page. Operations lists read `meta.pagination.total` the same way. Logout and company switch delete cache files whose names start with `attachment-`. Pending SQLite rows are still quarantined with `UPDATE`, not deleted.

One backend authorization change: a driver can no longer open or update a trip expense on a trip assigned to another driver. No migration was added. No accounting rule was changed.

### Commands on 2026-11-26

| Command | Result |
|---------|--------|
| `npx tsc --noEmit` in `mobile/` | Passed |
| `npx eslint . --max-warnings 0` in `mobile/` | Passed |
| `npx jest --ci` in `mobile/` | **33 passed** (4 suites) |
| `npx expo-doctor` | **20/20 passed** |
| `adb devices` | No device attached. No native screenshot. |
| `php artisan test --compact` in `backend/` | **258 passed, 1857 assertions** on `transportpro_testing`. Duration about 1004 seconds. |

### Intentional differences

- The trip PNG has a search field. The trip index has no `search` parameter, so the app shows status filters only.
- Reference chips such as running and planned are not extra statuses. The app uses draft, assigned, in_progress, completed, verified, and cancelled.
- Sample trip numbers and amounts from the PNGs are not hardcoded.
- The create form uses choice chips and `YYYY-MM-DD`, not the kit dropdown and date picker.
- Driver advance settlement is hidden because the API requires `trips.commercial.read`.
- The round-trip profit report is requested only with `reports.profit.read`. Office staff do not have that permission.
- Garage, greasing, ticket, and other expenses share one form. The category id comes from the dropdown.
- Compensation days and money come from the quote response. The client does not multiply 900 or 1400.
- Mileage methods are separate requests. None is selected automatically. B-MILE-01 and B-MILE-02 are unchanged.
- Advance return and salary posting are not called.

## Mobile Phase 4 — accounting at the approval gate

Status: **at the human approval gate**. Native visual approval is **pending**. The only PHP change is import order in `DriverPermissionsAndProfitTest.php`. OpenAPI stays 0.19.5. `transportpro` was not wiped. Operational sync, GPS, live providers, distribution posting, monthly close, and vehicle capitalization were not started.

Recognised income and preliminary profit stay unavailable. Outstanding receivables and payables come from the accounting reports. Unallocated receipt and payment counts are shown separately and are not added into profit. Drivers have no Accounts tab.

### Commands on 2026-11-27

| Command | Result |
|---------|--------|
| `npx tsc --noEmit` in `mobile/` | Passed |
| `npx eslint . --max-warnings 0` in `mobile/` | Passed |
| `npx jest --ci` in `mobile/` | Phase 4: **41 passed** (5 suites). Phase 4.1 and 5: **46 passed** (6 suites) |
| `npx expo-doctor` | **20/20 passed** |
| `php artisan test --compact` in `backend/` | **258 passed, 1857 assertions** on `transportpro_testing`. Duration about 1036 seconds. Afterward Pint reordered imports in `DriverPermissionsAndProfitTest.php`. That file was re-run: **4 passed, 19 assertions** |
| `php vendor/bin/pint --test` | Passed after that import-order fix |
| `php vendor/bin/phpstan analyse --memory-limit=1G` | Passed, 0 errors |
| OpenAPI | Unchanged at 0.19.5. Route coverage is inside the 258-test suite |
| `adb devices` | Not attached in the previous check. No native screenshot was saved |

Jest covers recognised receivable strings, unallocated counts, explicit allocation, pending EMI splits, recharge versus toll, closed live-provider and distribution flags, idempotency key change only on a new call, and the driver Accounts tab denial.

## Mobile Phase 4.1 and Phase 5 — at the approval gate

Status: **at the human approval gate**. Native visual approval is pending. SQLCipher was **not** verified. Offline inserts stay refused in Expo Go. No GPS, distribution posting, monthly close, or live provider was started. `transportpro` was not wiped.

Phase 4.1 adds EMI payment, salary payment, cash-credit drawdown, principal repayment, facility interest, aggregate toll, FASTag refund, and reconciliation suggest plus approve with `create_journal: false`. A half-filled allocation is rejected. Toll reversal is not called.

Phase 5 implements protocol 1.0 ordering, acknowledgements, cursor commit, conflict review, and the driver cache strip. `PRAGMA cipher_version` gates SQLite inserts. ADR-054 records that decision.

| Command | Result |
|---------|--------|
| `npx tsc --noEmit` | Passed |
| `npx eslint . --max-warnings 0` | Passed |
| `npx jest --ci` | **46 passed**, 6 suites |
| `npx expo-doctor` | **20/20 passed** |
| `php artisan test --compact` | **258 passed, 1857 assertions** on `transportpro_testing`. No PHP change |
| Pint | Passed |
| PHPStan | Passed, 0 errors |
| OpenAPI | Unchanged at 0.19.5. Route coverage is inside the 258-test suite |

## Mobile Recovery Audit A — complete; Correction A1 at the approval gate

27 November 2026. Audit A was read-only. Correction A1 (identity boundary / session security) was then authorized and implemented. Reports are in `docs/mobile-audit/`, including `CORRECTION_A1_IDENTITY_SECURITY.md`.

### Audit A gates (historical)

| Command in `mobile/` | Result |
|---|---|
| `npx tsc --noEmit` | Exit 0 |
| `npx eslint . --max-warnings 0` | Exit 0 |
| `npx jest --ci` | 6 suites, 46 tests passed (logic/utility) |
| `npx expo-doctor` | 20/20 passed |

Findings: 40 new issues (1 Critical, 11 High, 22 Medium, 6 Low) plus TEST-01 to TEST-05. Critical A-SEC-01: query cache not cleared or partitioned.

### Correction A1 gates (this run)

| Command | Result |
|---|---|
| `npx tsc --noEmit` | Exit 0 |
| `npx eslint . --max-warnings 0` | Exit 0 |
| `npx jest --ci --watchman=false` | **7 suites, 62 tests passed** (16 new production-path identity tests) |
| `npx expo-doctor` | **20/20** |
| Backend | `MobileAuthTest` 5 passed / 30 assertions; `DriverPermissionsAndProfitTest` 4 passed / 19 assertions on `transportpro_testing` |
| Native | Emulator `emulator-5554` attached; AVD `Medium_Phone`; `ANDROID_HOME` set; **Java / JAVA_HOME missing**; no synthetic-account native verification |

A1 fixed: A-SEC-01, A-SEC-02, A-FUNC-05, A-SEC-06, A-OFF-03 reactivation, TEST-04 → **FIX_IMPLEMENTED** (not CLOSED; native proof outstanding).

Status correction: Phase 5 remains protocol logic only (A-OFF-01, A-OFF-02). SQLCipher not verified. Offline operational writes not enabled.

### Correction A1 native gate (same day)

Expo Go 58.0.6 on `emulator-5554` / AVD `Medium_Phone`. API on port 8001, database `transportpro_testing`. Java still absent; Expo Go did not need it. Maestro not installed.

| Scenario | Result |
|---|---|
| Company Alpha ↔ Beta vehicles and trips | PASS |
| Logout then User B (Gamma only); back navigation | PASS |
| Driver tabs, empty trip list, statement and trip deep-link denial | PASS |
| Revoked driver token → one "Session ended" screen → sign in again | PASS |
| Delayed response, live 422, pending SQLite row | NOT_EXECUTED on device |

A-SEC-02 and client A-SEC-06 are **VERIFIED**. A-SEC-01 stays **FIX_IMPLEMENTED** because a distinctive FASTag statement balance and equal numeric ids were not shown. Screenshots: `docs/mobile-audit/evidence/a1-native/`.

**STOP.** Next requires human approval. Correction A2, Audit B, Phase 5.1, and GPS were not started.


