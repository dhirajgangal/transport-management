# Mobile test coverage audit

27 November 2026 • Windows/WAMP • Mobile Phases 1–5 including 4.1

## Evidence from this checkout

| Working directory | Command or check | Observed result |
|---|---|---|
| mobile | `node_modules\.bin\tsc.cmd --noEmit` | Exit 0 |
| mobile | `node_modules\.bin\eslint.cmd . --max-warnings 0` | Exit 0 |
| mobile | `node_modules\.bin\jest.cmd --ci --runInBand --no-cache` | 6 suites, 46 tests passed, 0 snapshots, 272.62 s |
| mobile | `node <existing npm cache>/node_modules/expo-doctor/build/index.js --verbose` | v1.21.9, 20/20 checks passed |
| backend | `php vendor/bin/pint --test` | Passed. An initial attempt with an unsupported no-cache option exited 1 before lint ran. |
| backend | `php vendor/bin/phpstan analyse --memory-limit=1G --no-progress` | Passed, 0 errors |
| backend | `php vendor/bin/phpunit --testsuite Unit --do-not-cache-result` | 9 tests, 28 assertions passed |
| backend | `php vendor/bin/phpunit tests/Feature/Contract/OpenApiRouteCoverageTest.php --do-not-cache-result` | 2 tests, 11 assertions passed. The Xdebug log was inaccessible in the sandbox. The test process exited 0. Contract 0.19.5, 397 documented operations. |
| Windows host | Android SDK platform-tools adb devices -l; emulator -list-avds | Empty device list and empty AVD list. Platform android-36 installed. No Maestro command on PATH. No current native screens, native test executions or baseline approvals. |

Node v22.13.1, project dependency Expo ~58.1.0, default Java 1.8.0_351. The configured development API host matches Wi-Fi 192.168.1.9. The localhost HTTP health probe timed out. The API results below used the Laravel kernel in process. Phone-to-host connectivity, a native build, iOS, hardware-backed storage and runtime permissions remain unverified.

## Synthetic MySQL evidence

The normal feature-suite refresh trait calls `migrate:fresh` (framework RefreshDatabase.php:121). A read-only preflight found the existing test schema, 30 recorded migrations and zero companies. For selected single-method runs, a PHP stdin runner checked the database name, transactional engines and empty companies, selected one method per fresh PHP process, set Laravel's already-migrated test flag, then invoked PHPUnit with the repository configuration and result caching disabled. Each method used the trait's normal begin/rollback path. The runner checked zero companies after the test. This is a selected test run on an existing schema. Fresh installation, migrations and full-suite regression were outside this run.

| Executed method | Assertions passed |
|---|---:|
| test_full_lifecycle_draft_to_verified | 13 |
| test_amreli_round_trip_four_freights_shared_expenses_once | 28 |
| test_driver_advance_excluded_from_contribution_and_profit | 18 |
| test_case_a_multi_load_round_trip_partial_allocations | 15 |
| test_case_b_pump_ledger_credit_cash_and_payment | 6 |

A separate stdin probe bootstrapped the real HTTP kernel in testing mode. It checked the actual MySQL connection and transactional tables before beginning a rollback transaction. `OperationsTestHelpers.php:35` supplied synthetic master records, assignment and pump rate. Requests used a disposable owner bearer, company membership and JSON. The probe exercised endpoint validation, authentication, tenant selection and persisted query results inside the transaction. Master creation screens, token issuance through the login screen and transport over LAN were outside this probe.

| One parent trip, extended run | HTTP evidence |
|---|---|
| Create draft with party and INR 15,000, assign driver/vehicle, start | 201, 200, 200 |
| Add three further loads with the mobile payload | 201 three times |
| Enter advance, diesel and shared expense | 201 each |
| Complete, verify, read grouped report | 200 each, four freight entries totalling 53000.00 |
| Explicitly recognize an added load | 422, `party_required` |
| Explicitly recognize the eligible first load through API | 201 |
| Create synthetic cash account, allocate receipt of 10000.00 | 201, 201 |
| Read party outstanding | 200, 5000.00 |
| Roll back | Zero companies remained |

An initial shorter run independently reached the same 422 and rolled back. The extended run exercised the positive and negative recognition paths on the same trip. Existing receipt/payment cases additionally verified partial allocations and pump credit, cash and payments using separate fixtures. These are different from exercising a mobile receipt or pump-payment form.

## Coverage gaps

| ID / severity | Screen and source | Expected and actual evidence | Correction and dependency | Acceptance test |
|---|---|---|---|---|
| TEST-01 High | Accounting entry, mobile/tests/accounting.test.ts:47 | Test name promises key reuse across failure. It compares a generated string to itself and then generates another. No submitted form or request is observed. | Test the mounted entry against a controlled response and real synthetic API. Depends on supported posting identity and replay contract. | Record one accepted operation after double tap, lost acknowledgement and retry. Check the wallet, amount, key and journal count. |
| TEST-02 High | Login, dashboard and business navigation, mobile/.maestro/login.yaml:1 | Only native flow launches a package and asserts English login text. Scope needs complete journeys for three roles, both themes and three languages. | Extend device coverage after synthetic accounts and native build are available. | Capture each role's reachable routes and perform one complete owner and driver journey on the same synthetic trip. Verify expiry, role switch, text scaling, keyboard and back navigation. |
| TEST-03 High | Sync centre, mobile/tests/sync.test.ts:14 and :44 | Helper tests operate on arrays and accept a cipher-version string. No encrypted file is keyed, reopened, or transferred in airplane mode. | Add native encrypted persistence and protocol integration coverage after the storage design is approved. | Restart with pending parent and child, reject wrong key, retain queue after logout, restore network, resolve conflict, verify a single server effect. |
| TEST-04 High | Login, role navigation and data views, mobile/tests/foundation.test.ts:60 and :145 | Memory token and role helpers pass. They do not inspect old rows visible on a shared device during reauthentication or network loss. | Add identity-transition tests using a mounted query provider, real server memberships and two synthetic users. | Switch between drivers in one company, revoke a session and switch companies during an in-flight read. Each screen must obey the active identity throughout. |
| TEST-05 High | Round trip and collection, backend/tests/Feature/Accounting/LedgersReceiptsPaymentsTest.php:32 | The fixture sends load parties and calls recognition as a service. Mobile additional-load payload omits the party. The direct HTTP probe reproduced the rejection. | Add contract coverage driven by actual mobile form submissions. Depends on corrected load capture and an authorized manual recognition workflow. | Collect against the second party's load on one four-load trip and reconcile separate balances through the UI. |

The historical 258-test / 1857-assertion result in MOBILE_PROGRESS.md belongs to a previous run. No percentage of statement, branch or native visual coverage was measured.

## Additional selected financial and permission checks

The following single-method cases passed using the same rollback-only method with PHPUnit `--fail-on-risky`. An initial runner bootstrapped Laravel during preflight and caused PHPUnit to report error/exception handler restoration warnings. The repeat used PDO only for preflight and let PHPUnit bootstrap Laravel once. These counts use the clean repeat only.

| Executed method | Assertions passed |
|---|---:|
| test_case_b_emi_principal_interest | 7 |
| test_case_c_missing_emi_breakdown_preserved | 5 |
| test_case_e_salary_accrual_and_partial_payment | 6 |
| test_cash_credit_drawdown_repay_and_interest_once | 15 |
| test_aggregate_1360_four_parts_zero_extra_expense | 12 |
| test_duplicate_source_and_refund | 8 |
| test_closed_period_blocks_posting | 1 |
| test_driver_cannot_see_freight_or_profit_preview | 6 |
| test_cross_company_trip_isolation | 1 |

Across the audit, **25 distinct PHPUnit tests passed with 180 assertions** (9 unit, 2 contract and 14 selected database cases). Normal permission checks cover selected payload and scope behavior. The static security findings need their own acceptance cases.
