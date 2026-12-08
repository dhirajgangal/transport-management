# API Progress Tracker

## 2026-12-09 — UAT-015: owner login from the partner record (ADR-086)

- Contract 0.23.40, additive migration `2026_12_09_110000`, applied to local `transportpro`. Local and uncommitted. Not deployed.
- Full backend suite (`transportpro_testing`, run after midnight IST): 505 of 509; one failure was the undocumented new route, fixed and re-run with the new tests (6 of 6); the other 3 are the known time-of-day failures (`BLOCKERS.md`). Pint passed, PHPStan 0 errors.
- Mobile: Jest 569 of 569, TypeScript and ESLint passed.
- Android emulator development build, Gujarati, local API 8000, QA company `QAMIG1` (given 7 days of free access for this check): new partner with owner login, setup email in the local catcher, PIN set, shown in Team and access; owner added from an existing partner; driver login from an existing driver; owner access removed from the partner. Screenshots in `uat-015/`.
- Release APK 0.4.1 (versionCode 5) built for the public API: same app ID and signing certificate; version, certificate and bundle contents checked. Not installed on a device.
- Not done: physical phone, Mailtrap, public server, English and Hindi on a device.

## 2026-12-09 — UAT-021: PIN-only mobile sign-in and temporary PIN recovery (ADR-085)

- Contract 0.23.39, additive migration `2026_12_09_100000`, applied to local `transportpro`. Commit `675e77a`, pushed.
- Full backend suite (`transportpro_testing`): 502 of 505 at the real clock after midnight IST (3 time-of-day failures, `BLOCKERS.md`); 504 of 505 with the test clock 6 hours ahead (the one failure is a GPS test that depends on the real clock and passed in the first run). Each test passed in at least one run. Pint passed, PHPStan 0 errors.
- Mobile: Jest 569 of 569, TypeScript and ESLint passed. Super Admin: TypeScript, ESLint, 71 of 71, build passed.
- Local end to end (API 8000, QA accounts): Super Admin reset in a browser → temporary PIN → data refused → own PIN → mobile + PIN; Forgot PIN by email → local mail catcher → reset page → link refused the second time. Screenshots in `uat-021/`.
- Android emulator development build (current JavaScript) against local API 8000: sign-in and Forgot PIN in English and Gujarati; in Gujarati, temporary PIN → set own PIN → dashboard.
- Not done: physical phone, Mailtrap, signing in on the public server, installing the 0.4.0 release APK.

## 2026-12-08 — Release 0.3.0: password accounts move to a PIN (ADR-084)

- Contract 0.23.38, no new migration. Code in commit `b570a4e`. Not deployed.
- `php artisan test` (`transportpro_testing`): 498 of 498 passed, 6,795 assertions. Pint passed, PHPStan 0 errors.
- Mobile: Jest 566 of 566, TypeScript and ESLint passed. Super Admin: TypeScript, ESLint, 71 of 71, build passed.
- Rehearsal on `transportpro_testing`: data created by the 0.2.0 backend, upgraded by this code; 140 tables unchanged by six migrations; the old session moved to a PIN.
- Android emulator development build against local API 8000 (new QA company `QAMIG1`). Physical phone, Mailtrap and the public server not tested.
- Release upgrade on the emulator: 0.2.0 installed, Gujarati chosen, 0.3.0 installed over it (first install time kept, Gujarati kept, no crash, new sign-in screen). No sign-in, so a carried-over session and offline entries were not exercised.

## 2026-12-08 — UAT-020 trip save failure and field errors

- Contract 0.23.37, no migration. Local and uncommitted.
- `php artisan test` (`transportpro_testing`): 495 of 495 passed, 6,726 assertions. Pint passed, PHPStan 0 errors.
- Mobile: Jest 566 of 566, TypeScript and ESLint passed.
- Android emulator development build against local API 8000 (QA company). Physical vivo not connected; the installed APK was not run.

## 2026-12-08 — UAT-018 dashboard entitlements, exact diesel amount, activity log (ADR-082, ADR-083)

- Contract 0.23.36, additive migration `2026_12_08_140000`, applied to local `transportpro`. Local and uncommitted, waiting for approval.
- `php artisan test` (`transportpro_testing`): 492 of 492 passed, 6,663 assertions. Pint passed, PHPStan 0 errors.
- Mobile: Jest 560 of 560, TypeScript and ESLint passed. Super Admin: TypeScript, ESLint, 71 unit tests and build passed; Playwright not run (no screen change).
- Android emulator development build against local API 8000. The physical vivo was not connected. Real email delivery not verified.

## 2026-12-08 — UAT-017 unified six-digit PIN and owner email recovery (ADR-081)

- Contract 0.23.35, one additive migration `2026_12_08_130000`, applied to local `transportpro`. Local and uncommitted, waiting for approval. Rollout and mail settings: `AUTH_MIGRATION.md`.
- `php artisan test` (`transportpro_testing`): 486 of 486 passed, 6,502 assertions, including `UnifiedPinPolicyTest` (9). Pint passed, PHPStan 0 errors.
- Mobile: Jest 551 of 551, TypeScript and ESLint passed. Super Admin: TypeScript passed against the regenerated contract.
- Physical vivo V2521 (Expo Go) against local API 8000, with new QA company `QAUAT017A`. Email was captured by a local mail catcher; real delivery is not verified. iOS, emulator, offline and the client's old APK were not run.

## 2026-12-08 — Client UAT and mobile simplification (ADR-076, ADR-077)

- Contract 0.23.34, migrations `2026_12_08_100000`, `110000`, `120000`. Local and uncommitted, waiting for approval. Checklist: `MOBILE_UX_IMPROVEMENT.md`; client items: `CLIENT_UAT_FEEDBACK.md`.
- Final round (posted diesel correction, PIN keys and per-phone lock): `composer test` (`transportpro_testing`): 467 of 467 passed, 6,128 assertions, including `PostedDieselCorrectionTest` (5) and two new `PinSignInTest` cases. `composer lint` passed, `composer analyse` 0 errors.
- Mobile: Jest 546 of 546, TypeScript and ESLint passed.
- UAT-013 (pump without rate, bill rate suggestion): `composer test` 470 of 470 passed, 6,180 assertions, including `PumpWithoutRateDieselTest` (3); `composer lint` passed, `composer analyse` 0 errors. Emulator, and the physical vivo V2521 in Expo Go as the QA owner.
- Android emulator development build against local API 8000 (`QA-FREE-ACCESS`). The physical phone was connected but locked and was not used.
- Consolidated final round (UAT-014 one login per driver, ADR-080; no rate reason; offline correction): `composer test` 477 of 477 passed, 6,273 assertions, including `UnifiedAppLoginTest` (5) and `PumpWithoutRateDieselTest` (5); `composer lint` passed; `composer analyse` 0 errors; OpenAPI contract tests passed. No migration. Mobile: Jest 550 of 550 (new: used-key test, PIN pair, offline correction), TypeScript and ESLint passed. Android emulator development build as QA office staff, English, Gujarati, Hindi, Gujarati dark at 1.3× text. Later on 8 December the physical vivo V2521 (Expo Go, about 384dp) was connected: driver created with app login (mismatched PIN refused first), Change PIN, Disable and Enable; that driver then signed in on the phone with the PIN; QA office staff signed in with PIN and saw the posted diesel read-only; owner saved a bill at ₹94.25 against a pump rate of ₹92.50 with no reason asked (pump rate unchanged) and saw the ₹5,001 note; Gujarati and Hindi, and both in dark mode at 1.3× text. Offline correction is not possible in Expo Go (emulator only). The client's installed APK was not run; compatibility was checked by API tests that send the installed app's requests.

## 2026-12-07 — Subscription features enforced by the API (ADR-075)

- Contract 0.23.33, no migration. `FeatureAccessRules` applied to company routes and offline push; mobile hides or covers unavailable actions; Super Admin shows each feature as Enabled, Disabled, Planned or Test only; offline trips show their trip number.
- `composer test` (`transportpro_testing`): 447 of 447 passed, 5,846 assertions, including 14 new in `FeatureEnforcementTest`. `composer lint` passed, `composer analyse` 0 errors.
- Super Admin: Vitest 59 of 59, TypeScript, ESLint and build passed. Mocked Playwright: all non-screenshot tests passed (13); the 14 screenshot comparisons have no macOS baseline and were rendered to `super-admin/visual-review/macos/` for review.
- Mobile: Jest 543 of 543, TypeScript and ESLint passed.
- Real Super Admin UI and local API 8000 (`QA-FREE-ACCESS`): diesel off refused diesel create and offline diesel push, kept reads and record counts; on again restored it. Android emulator development build followed both changes without restart. USB phone not used (locked).

## 2026-12-07 — Free access functional verification

- Fixed: duplicate SaaS invoice number within one second (subscription row lock, `-2` suffix, unique index unchanged); feature catalog again marks planned and test-only features; history column reads "Scheduled end"; payment wording hidden for free access on mobile; mobile bottom sheets no longer collapse behind the Android keyboard. No contract or schema change.
- `composer test` (`transportpro_testing`): 433 of 433 passed, 5,145 assertions; PHPStan 0; Pint passed. Migration `2026_12_07_000000` migrated, rolled back and migrated again on `transportpro_testing`; already applied to `transportpro`.
- Super Admin: Vitest 57 of 57, TypeScript, ESLint and build passed. Mocked Playwright 13 passed, 14 need macOS screenshot baselines. Mobile: Jest 536 of 536, TypeScript and ESLint passed.
- Real Super Admin UI on local API 8000 (`QA-BROWSER-ACCESS`): temporary and lifetime grant, extend, features and limits, revoke, convert with and without payment, badges, filters, history, light and dark; support got 403 on all five changes.
- Physical Android phone (Expo Go): lifetime display, vehicle, driver, trip, diesel, expense, vehicle and driver limits, vehicle feature off. Android emulator development build: offline trip, diesel and expense, then sync created one of each.

## 2026-12-07 — Complimentary and lifetime free access (ADR-074)

- Contract 0.23.32, one additive migration, applied to local `transportpro`.
- `composer test` (`transportpro_testing`): 431 of 431 passed, 5,130 assertions, including 7 new tests. PHPStan 0 errors; Pint on changed files.
- Super Admin: Vitest 57 of 57, TypeScript and ESLint passed. Mobile: Jest 536 of 536, TypeScript and ESLint passed.
- Live on local API 8000 with new QA company `QA-FREE-ACCESS`: refused with `subscription_missing`, then after a lifetime grant vehicle, driver, party and offline trip push succeeded; renewal answered `subscription_complimentary`.
- Mocked Playwright: 23 failed, 4 passed, the same counts as on `fc48852`. Redocly lint not run (not installed). The mobile screen was not checked on a device.

## 2026-12-05 — Git checkpoint preparation (not committed)

- Screens: 151 complete, 10 partial, 1 unverified, 0 missing, 14 blocked (176). Earlier entries below keep the counts of their date.
- Disposable MySQL on port 33417 (`run.sh concurrency tests`): full backend suite 394 of 394 passed, 4,796 assertions.
- Mobile: Jest 501/501 (34 suites), TypeScript and ESLint passed. Super Admin: TypeScript and ESLint passed; Vitest 47 of 52, the same 5 failures as on `4e0d331` (`adminRecovery`, `companyBillingWorkflows`).
- Pint fails on `Platform/CompanyController.php` and `Platform/SaasPlatformController.php`. PHPStan reports 26 errors.
- Client-confirmed rules recorded (ADR-070); no code or posting change.

## 2026-12-04 — Batch 7: offline and GPS completion (development checkpoint)

- Contract 0.23.30 unchanged, no new migration. Mobile only: fleet mileage date filters, fuel movement vehicle and type filters, estimated vehicle mileage now requested, Save held while a receipt photo is read.
- Screens unchanged: 136 complete, 25 partial, 1 unverified, 0 missing, 14 blocked (176).
- Android development build, one emulator, isolated API: offline trip, diesel and expense with camera receipts, restart, dropped reply, no duplicates; mileage filters; fuel movement; location refusal, consent withdrawal and company switch.
- Run on port 33417: SaaS 19, Platform 38 (separate session's fixes, re-run here), Gps 17, Sync 18, Fuel 12, Operations 52, Imports 4, Contract 2 passed. Mobile Jest 501/501, tsc and lint clean. Pint: two earlier Platform files and `routes/console.php` (edited outside this batch, left as is).

## 2026-12-04 — Batch 6: SaaS, support and settings (development checkpoint)

- Contract 0.23.30, no new migration. Cash/bank ledger creation and one-time classification; signed-in devices screen; settings links; trial/plan ending state; scheduled expiry fix.
- Screens: 136 complete, 25 partial, 1 unverified, 0 missing, 14 blocked (176).
- Run on isolated port 33417: Contract 2, Operations 52, Fastag 23, Masters 25, Tenancy 13, Auth 21, Mobile 1 passed; new tests 2 passed; Accounting 119 of 135, the other 16 pass under `transportpro_testing` (21/21 concurrency). The SaaS and Platform failures seen in this run were fixed afterwards (SaaS 19/19, Platform 38/38). Mobile Jest 501/501, tsc and lint clean; shared contract regenerated, super-admin tsc clean; PHPStan 26 (unchanged); Pint: two earlier Platform files. Imports, Gps, Fuel, Sync not run.

## 2026-12-04 — Batch 5: reports and partner accounting completion (development checkpoint)

- Contract 0.23.29, migration `2026_12_04_110000_account_cash_kind`. Payment account ledger eligibility (ADR-068); translated FASTag export types; investment detail screen.
- Screens: 131 complete, 29 partial, 2 unverified, 0 missing, 14 blocked (176).
- Run on isolated port 33417: Contract 2, Operations 52, Fastag 23, Masters 25, Tenancy 13 passed; Accounting 118 of 134 there, the other 16 need the name `transportpro_testing` and pass under it (21/21 concurrency). Mobile Jest 501/501, tsc and lint clean; super-admin tsc clean; PHPStan 26 (unchanged); Pint: two earlier Platform files only. Full suite not run.

## 2026-12-04 — Batch 4: accounting, loans and FASTag completion (development checkpoint)

- Contract 0.23.28, no migration. Ledger posting order; statement refresh after entry; garage and other-expense shortcuts.
- Screens: 130 complete, 32 partial, 2 unverified, 0 missing, 12 blocked (176).
- Run on isolated port 33417: Contract 2, Operations 52, Fastag 23, Masters 25, Tenancy 13 passed; Accounting 116 of 132 there, the other 16 need the name `transportpro_testing` and pass under it (21/21 concurrency). Mobile Jest 501/501, tsc and lint clean; PHPStan 26 (unchanged); Pint: two earlier Platform files only. Full suite not run.

## 2026-12-04 — Batch 3: archive restore, driver ledger, trip and expense completion (development checkpoint)

- Contract 0.23.27, no migration. Archived filter and restore for nine master types (ADR-067); driver ledger months, carry-forward, filters and export; filtered party and pump ledger exports.
- Screens: 125 complete, 37 partial, 2 unverified, 0 missing, 12 blocked (176).
- Run on isolated port 33417: Contract 2, Operations 52, Masters 25, Tenancy 13 passed; Accounting 116 of 132 there, the 16 others need the name `transportpro_testing` and pass under it (21/21 concurrency). Mobile Jest 501/501, tsc and lint clean; Super Admin tsc clean; PHPStan 26 (unchanged). Pint: two earlier Platform files only. Full suite not run.

## 2026-12-04 — Remaining-features batch (development checkpoint, not release approval)

- GPS distance filter; tank-reading, movement and driver-rate validation; `GET /trips/{trip}/fuel-readings`; contract 0.23.24.
- Mobile: tank readings, fuel movements, mileage settings, online toll record, locked-period screen, route stops, password change, driver rate form; fixes for the driver Home error after restart and for tracking on company switch.
- Screens: 89 complete, 72 partial, 2 unverified, 0 missing, 13 blocked (176).
- Run: backend full suite 381 tests on the disposable server, 23 not passing there; 18 of them need the name `transportpro_testing` and pass under it (concurrency 21/21, health and guard 3/3, isolated port 33417). The other 5 are the earlier SaaS/Platform failures. Mobile Jest 501/501, tsc and lint clean; Super Admin tsc clean; Pint passed; PHPStan 26 (unchanged baseline).

## Offline gaps and Phase 6 GPS (mobile) · 4 December 2026 · awaiting approval

Not committed. Contract 0.23.23, no new migration. Isolated harness: Sync 18, Gps 16, Contract 2, Operations 51, Fuel 11, Auth 21, Tenancy 13, Fastag 23 passed; SaaS and Platform keep the 5 earlier failures; 16 Accounting concurrency tests fail only because they require the database name `transportpro_testing`. PHPStan 26 earlier findings. Mobile typecheck and lint clean, Jest 499/499. Android debug build succeeded (13 min); iOS not built.

## Offline storage and sync, Phase 5.1 · 4 December 2026 · awaiting approval

Not committed. Contract 0.23.22, no new migration for sync. Backend 377 tests: 372 passed, 5 earlier Platform/SaaS failures. Mobile typecheck and lint clean, Jest 496/496. PHPStan 26 earlier findings. Android debug development build succeeded (arm64) and was checked on one emulator against the isolated backend; iOS not built.

## Partner corrections, SaaS, registration and support · 4 December 2026 · awaiting approval

Not committed. Contract 0.23.21, no new migration; the three 3 December migrations are still pending outside disposable databases. On `transportpro_testing`: SaaS, Platform, Contract, Auth, Accounting and Operations 252 of 257 passed; the 5 failures are the earlier plan-change and report-export tests. Pint passed; PHPStan 26 findings, none from new code. Full suite not run.

## Partner capital, investment and distribution · 3 December 2026 · awaiting approval

Not committed. Contract 0.23.20, no new migration. Environments still need `2026_12_03_100000_trip_expense_approval`, `..110000_advance_return_journals` and `..120000_terms_due_dates_and_fastag_balance_checks` (run only on disposable databases so far). On `transportpro_testing`: Accounting, Fastag and Contract suites 153 passed; Pint passed; PHPStan 27 earlier findings only. Full suite not run.

## Reports and monthly closing · 3 December 2026 · awaiting approval

Not committed. Contract 0.23.19. Migration `2026_12_03_120000_terms_due_dates_and_fastag_balance_checks` (applied only to the disposable verify database). Report tables and exports, payment account update/archive, credit-term due dates, FASTag balance checks, capital statement export. On `transportpro_testing`: Accounting 127, Fastag 23, Contract 2 passed; Operations 51 and Fuel 11 passed before the last two report-only edits; Pint passed; PHPStan 27 pre-existing findings. Full suite not run.

## Accounting and ledger completion · 3 December 2026 · awaiting approval

Not committed. Contract 0.23.18, no migration. Idempotent allocation, reversal and opening-balance posting; filtered paged payment lists; statement brought-forward balance fixed; statement exports; FASTag wallet update/close. On `transportpro_testing`: Accounting 126, Operations 51, Fastag 23, Contract 2 passed; Pint passed; PHPStan 27 pre-existing findings. Full suite not run.

## FASTag import and posting safety · 3 December 2026 · awaiting approval

Not committed. Column map is honoured, dry-run validation, duplicate file/row refusal, toll-only matching, no double match or over-allocation, idempotent toll/aggregate/refund, vehicle toll report, recharge-refund balance sign fixed (API_CHANGELOG 0.23.17). On `transportpro_testing`: Accounting 125, Operations 51, Fastag 23, Contract 2 passed; Pint passed; PHPStan 27 pre-existing findings.

## Settlement reversal, loan and Cash Credit replay · 3 December 2026 · awaiting approval

Contract 0.23.16. Migration `2026_12_03_110000_advance_return_journals` (applied only to the disposable verify database). PHPUnit Accounting 125, Operations 51, Fastag 22, Fuel 11, Masters 22, Contract 2, Sync 16, Tenancy 13 passed on `transportpro_testing`; full suite not run. Open rules in `BLOCKERS.md`.

## Expense approval, settlement and driver pay · 3 December 2026 · awaiting approval

Contract 0.23.15. Migration `2026_12_03_100000_trip_expense_approval`. PHPUnit Operations 51 and Accounting 121 passed on `transportpro_testing`; full suite not run. Open rules in `BLOCKERS.md`.

## Team, archive and trip safety · 3 December 2026 · awaiting approval

Team list/role/revoke, invitation accept/decline, driver restore, archived filters, group membership end (`API_CHANGELOG.md` 0.23.14). Stop and load creates are idempotent; stop reads respect driver scope. Focused PHPUnit passed; five Platform/SaaS tests fail (see `BLOCKERS.md`).

## Platform report exports · 29 November 2026

`GET /platform/reports` and `GET /platform/reports/export` return company growth, subscription lifecycle, contracted MRR, outstanding SaaS invoices, plan usage, upcoming expirations, and fleet, trip, and support counts. Excel and PDF contain those aggregates. Tenant ledgers are not included. `GET /platform/audit-events` accepts `from`, `to`, and `actor`. Contract 0.23.10. No migration. Testing database: `PlatformReportExportTest` passed, 20 assertions; `OpenApiRouteCoverageTest` passed, 2 tests, 11 assertions. Super Admin `tsc --noEmit` passed. Live reports for 1 Jun–29 Nov 2026: 8 companies, MRR INR 2830.50, November paid INR 9499.00, outstanding 0.00, 5 vehicles, 6 drivers, trip counts by status, and 1 resolved support ticket. Search `Silver` left one plan row. Excel was `13,980` bytes, `PK` zip, spreadsheet content type. PDF was `28,497` bytes and started with `%PDF`. Audit actor `Platform` from 1–28 Nov 2026 returned 26 events ending 28 Nov 2026, 11:59 pm, with no 29 Nov rows. No development invoice, payment, or plan version was created.

## Notifications and support · 29 November 2026

In-app platform notifications and company support tickets. Contract 0.23.9. One additive migration, `platform_notifications`, `platform_notification_reads`, `support_tickets`, and `support_ticket_messages`, applied to `transportpro`. Email, SMS, and push are not sent. Support may write tickets and mark notifications read, and remains read-only on other platform writes. Testing database: `PlatformNotificationsAndSupportTest` passed, 35 assertions; `OpenApiRouteCoverageTest` passed, 2 tests, 11 assertions. Super Admin `tsc --noEmit` passed. Live browser: created Demo Haulage ticket `TK-0001`, searched it, replied, and resolved it with “Checked and closed in Super Admin.” The support notification was unread, marked read, and stayed read after reload. Mark all read was disabled once the count was zero. The expiry command was not run on the development database.

## Feature catalog and platform settings · 29 November 2026

`POST /platform/saas/features` updates an engineering-defined code. Unknown codes and availability changes are rejected. A blank description clears the stored description. An inactive feature cannot be newly granted, and a subscription that already includes it keeps it. `GET` and `PUT /platform/settings` store currency, timezone, and reminder days. Currency must be INR. Live gateway, proration, grace, repeat trial, and automatic renewal charges stay off. Contract 0.23.8. One additive migration, `platform_settings`, applied to `transportpro`. Testing database: `FeatureCatalogAndSettingsTest` passed, 48 assertions; `OpenApiRouteCoverageTest` passed, 2 tests, 11 assertions. Super Admin `tsc --noEmit` passed. Live browser: searched the catalog, saved and reloaded a Reports description, then cleared it; Workflow Plan v2 showed `vehicles.manage` and `drivers.manage` selected and was not saved; settings saved reminder days `14, 7`, reloaded, then restored `7, 3, 1` with currency INR and timezone Asia/Kolkata. Gateway and proration stayed off. No plan version, invoice, payment, or feature deactivation was saved on the development data.

## Dashboard and reports · 29 November 2026

`GET /platform/dashboard` now returns company growth, paid invoice totals by month, contracted MRR by plan, and plan usage. Invoice PDFs use the stored plan version. Contract 0.23.7. No migration. Testing database: `test_dashboard_reports_filter_by_date_and_invoice_pdf_keeps_plan_snapshot` passed, 15 assertions. Super Admin `tsc --noEmit` passed. Live dashboard: 8 companies, 3 active, 0 trial, 0 expired, 0 cancelled, MRR INR 2830.50, November paid invoices INR 9499.00. The 1 Jun–31 Oct 2026 filter showed 0 new companies and 0 paid invoices while MRR stayed INR 2830.50. Reports listed Demo Haulage plan, Silver, and Workflow Plan Revised with usage. Invoice 2 PDF reads Workflow Plan Revised v2, yearly. No development rows were created.

## Platform billing directory · 29 November 2026

`GET /platform/saas/invoices`, `GET /platform/saas/payments`, and `GET /platform/saas/invoices/{invoice}/pdf`. Contract 0.23.6. No migration. Testing database only: `test_platform_invoice_directory_blocks_overpayment_and_downloads_pdf` passed, 30 assertions; `OpenApiRouteCoverageTest` passed, 2 tests, 11 assertions. Super Admin `tsc --noEmit` passed. Live browser on the existing development invoices: paid INR 9499.00, pending 0.00, outstanding 0.00; search `SAAS-8` returned one invoice and one payment; status `issued` returned none; PDF download returned `application/pdf` and included Trial Carriers, `WF_TRIAL`, subscription 6, Demo Haulage plan, yearly, and INR 8500.00. No new development invoice or payment was created. The full suite was not run.

## Super Admin C3.3 · 28 November 2026 · Human review

Platform role change, MFA recovery codes, step-up, MFA reset and a 12-character platform password minimum (ADR-061 to ADR-063); contract 0.22.0; one migration. Disposable MySQL 9.7.4 on port 33417: 14 backend test files, 79 tests, 898 assertions passed; PHPStan zero errors; Pint passed. Two-process checks, 40 pairs, passed. Client TypeScript and ESLint passed, 50 tests in 14 files; mobile TypeScript passed. Live browser checks 61 of 61. The full backend suite was not run. [Handoff](ADMIN_HANDOFF.md)

## Super Admin C3.2 · 28 November 2026 · Human review

Platform users, invitations, sessions and mandatory session-bound MFA (ADR-059, ADR-060); contract 0.21.0; one migration. Disposable MySQL 9.7.4 on port 33417: 11 backend test files, 65 tests, 717 assertions passed; PHPStan zero errors; Pint passed. Two-process race check, 20 rounds, passed. Client TypeScript and ESLint passed, 46 tests in 13 files; mobile TypeScript passed against the new contract. Live browser checks 64 of 64. The full backend suite was not run. [Handoff](ADMIN_HANDOFF.md)

## Super Admin C3.1 final verification · 28 November 2026 · Accepted

Platform roles (ADR-058), company-bound plan-change apply and the billing invoice link; contract 0.20.0; no migration. Targeted runs only, through `scripts/c3-1-isolation/run.sh test` on a disposable MySQL 9.7.4 server on port 33417: `PlatformRoleAndBindingTest` 8 passed (89 assertions), `Phase6SubscriptionTest` 14 passed (84), `OpenApiRouteCoverageTest` 2 passed (11). Live browser checks 119 of 119. The full suite, Pint and PHPStan were not run in this verification. [Handoff](ADMIN_HANDOFF.md) · Contract 0.20.0 approved; not released. C3.2 has not started. [Database incident, open](admin-audit/DATABASE_INCIDENT.md)

## Saved-transfer response handling · 28 November 2026 · Human review

No API change. Added contract tests for the response shapes the mobile client relies on. On a throwaway MySQL 9.7.4 instance: full PHPUnit 307 passed, 1 skipped, 2,824 assertions; Pint passed; PHPStan zero errors; the concurrency and cancellation race tests (10) passed two further runs. Mobile Jest 366 passed; 386 after the final mobile-only verification. [Details](CODEX_HANDOFF.md)

## Transfer cancellation · 28 November 2026 · Human review

Added server-side cancellation (ADR-057). On a new throwaway MySQL 9.7.4 instance: full PHPUnit 304 passed, 1 skipped, 2,766 assertions; Pint passed; PHPStan zero errors. The concurrency and cancellation race tests (10) passed two further runs, and 6 cancellation tests failed with the posting guard removed. No migration. [Mobile and emulator results](CODEX_HANDOFF.md)

## Restart-safe transfers · 28 November 2026 · Human review

Added the read-only transfer status endpoint (ADR-056). On a new throwaway MySQL 9.7.4 instance: full PHPUnit 287 passed, 1 skipped, 2,595 assertions; Pint passed; PHPStan zero errors; the route coverage test passed once the operation was documented. No migration. [Mobile and emulator results](CODEX_HANDOFF.md)

## Transfer replay correction · 28 November 2026 · Human review

Each transfer now posts its own journal and repeated requests return the original (ADR-055). Run on a separate throwaway MySQL 9.7.4 instance containing only `transportpro_testing`: full PHPUnit 284 passed, 1 skipped, 2,581 assertions; Pint passed; PHPStan zero errors. The skip count matches the pre-change run (261 passed, 1 skipped). The concurrency tests send 8 simultaneous requests from separate processes; all 4 cases passed six consecutive runs, and the parallel cases failed with retries disabled. A lock wait timeout is attempted once; that test failed under the earlier retry rule. The new migration was rolled back and re-applied on the throwaway instance. It was later applied to the development database `transportpro` on 28 November at 16:30:32 IST. The `transportpro_testing` database on port 3306 is not migrated. [Incident record](CODEX_HANDOFF.md). B-23 is open.

## Driver Security Preflight · 28 November 2026

The approved driver policy passed 28 focused tests with 241 assertions. The full suite passed 259 tests with 1 workbook test skipped and 1,927 assertions. Pint, PHPStan, and OpenAPI checks passed. [Verification](mobile-audit/DRIVER_DATA_SCOPE_VERIFICATION.md)

## Current phase

**Phase 9 — mobile API readiness and backend handoff — at the approval gate.** OpenAPI 0.19.5. ADR-053. 397 operations. Mobile Phase 3 trips, diesel, and expenses are in `mobile/` and are at their own gate. Native visual approval is pending. Eleven signed-in Super Admin screenshot candidates remain unapproved. `updateSnapshots` stays `none`.

**Phase 8C — platform dashboard, subscription directory, and audit detail — complete at its gate.** OpenAPI 0.19.4. ADR-052. Evidence remains below. The 14 approved light baselines were not overwritten.

**Phase 8A — Super Admin plans and feature catalog — COMPLETE.**

**Phase 8A.1 — visual approval FAILED.** Sidebar, branding, and colors moved toward the V2.1 kit. Page structure did not. Superseded by 8A.2.

**Phase 8A.2 — light 1440×900 baselines approved.** The 14 baselines stay in place. Dark and responsive shots are not baselines.

## Phase checklist

| Phase | Status |
|-------|--------|
| 0–6.2B | Done |
| **6.3 Trip fuel mileage** | **Done (gate)** |
| 6.2C Live bank APIs (optional) | Not started |
| **7 Super Admin foundation** | **Done (gate)** |
| **8A Plans and feature catalog** | **Done (gate)** |
| **8A.1 Super Admin UI fidelity** | **Failed visual approval** |
| **8A.2 Screen layout fidelity** | **Complete for the 14 light baselines** |
| **8B Subscriptions, billing, audit** | **At visual approval gate** |
| **8C Platform aggregates** | **Done (gate)** |
| **9 Mobile API handoff** | **At approval gate** |
| **Mobile Phase 1 foundation** | **At approval gate. Native visual approval pending** |

## Phase 6.3 checklist

| Task | Status |
|------|--------|
| Parent-trip distance (odometer authoritative) | Done |
| Tank balance / full-tank / purchased estimate | Done |
| No unapproved default method | Done |
| Completion optional fuel evidence + snapshots | Done |
| Vehicle mileage settings + warnings | Done |
| Weighted vehicle/monthly/yearly/driver reports | Done |
| No expense journals from consumption | Done |
| FASTag live auto_sync → planned; synthetic separate | Done |
| OpenAPI 0.18.0 + ADR-047 + docs | Done |

## Commands executed

```powershell
cd c:\wamp64\www\TransportPro\backend
$env:XDEBUG_MODE='off'
php artisan test
php vendor\bin\pint --test
php vendor\bin\phpstan analyse --memory-limit=1G
```

## Actual test results (this gate)

| Check | Result |
|-------|--------|
| Baseline before Phase 6.3 (Phase 6.2B) | **PASS** — 237 tests / 1505 assertions |
| Phase63TripFuelMileageTest | **PASS** — 10 tests / 131 assertions |
| FASTag + diesel regressions (combined filter earlier) | **PASS** — 36 tests / 326 assertions |
| Full suite after Phase 6.3 | **PASS** — **247 tests / 1636 assertions** |
| Full-project Pint | **PASS** |
| Full-project PHPStan | **PASS** — 0 errors |
| Multi-process concurrency | **Not claimed** (single-process PHPUnit only; transactional locking used for writes) |

## Feature availability (actual)

| Feature | Status |
|---------|--------|
| `mileage.trip` | **available** |
| `fastag.statement_import` / `fastag.multi_provider` | available |
| `fastag.sync.synthetic` | **available** (non-production test adapters only) |
| `fastag.auto_sync` / `fastag.live_sync` | **planned** (not a live bank product) |
| `fastag.trip_matching` | available (suggestions) |
| `fastag.balance_alerts` / `gps_reconciliation` | planned |

## Remaining blockers

Accounting: DR-A* · B-19–B-22  
SaaS: B-SaaS-01–05  
GPS: B-GPS-01–03  
FASTag: B-FASTAG-01–03  
Mileage: **B-MILE-01** client preferred measurement method; **B-MILE-02** cross-month fuel allocation

## UI Kit V2.2 handoff (after Phase 6.3) — COMPLETE (awaiting approval)

Documentation only — no backend code, migrations, tests or design assets changed.

| Deliverable | File |
|-------------|------|
| Requirements | `docs/UI_KIT_V2_2_REQUIREMENTS.md` |
| Mobile inventory | `docs/MOBILE_SCREEN_INVENTORY_V2_2.md` — 29 new, 14 updated, final 176 |
| Super Admin inventory | `docs/SUPER_ADMIN_SCREEN_INVENTORY_V2_2.md` — 6 new, 4 updated, final 82 |
| Screen-to-API mapping | `docs/SCREEN_API_MAPPING_V2_2.md` |
| Machine-readable inventory | `docs/UI_V2_2_SCREEN_INVENTORY.json` (53 entries) |
| Components / l10n / availability | `docs/UI_COMPONENT_INVENTORY_V2_2.md`, `docs/UI_LOCALIZATION_REQUIREMENTS_V2_2.md`, `docs/FRONTEND_FEATURE_AVAILABILITY.md` |
| Phase 7 plan | `docs/PHASE_7_IMPLEMENTATION_PLAN.md` (adds OpenAPI completeness prerequisite) |

Verification commands run: `php artisan route:list --path=api/v1 --json` (388 routes); OpenAPI path extraction (252 operations; 136 implemented routes undocumented); inventory JSON validated — every "implemented" endpoint matches a real route and every `openapi` flag matches `docs/openapi.yaml`. Design assets counted: mobile V2.1 294 PNG + 294 WebP thumbnails; Super Admin V2.1 152 PNG; no V2.2 kit folders exist.

## Phase 7-PRE — OpenAPI completeness

| Check | Result |
|-------|--------|
| Supported `/api/v1` operations | **388** |
| Documented in OpenAPI 0.18.0 | 252 |
| Newly documented | **136** |
| Still undocumented | **0** |
| OpenAPI version | **0.19.0** (ADR-048) |
| Coverage test | `OpenApiRouteCoverageTest` included in the full suite below |
| Catalog-planned features cannot be sold | `test_catalog_planned_features_stay_planned_even_if_database_row_is_edited` |
| New business endpoints | None |
| Screen readiness | Mobile 21 ready / 22 partial. Super Admin 0 ready / 4 partial / 2 blocked / 4 future |
| Full suite | `php artisan test` on `transportpro_testing`: **250 passed / 1654 assertions** (335459 ms). Baseline 247 / 1636 |
| Pint | `php vendor/bin/pint --test`: **PASS** |
| PHPStan | `php vendor/bin/phpstan analyse --memory-limit=1G`: **0 errors** |
| OpenAPI structural lint | Redocly 2.83.0, `docs/redocly.structural.yaml`: **valid**. Recommended preset: 122 errors / 244 warnings (style, mostly missing `summary`) |
| TypeScript | `openapi-typescript` 7.13.0 generated `.openapi-types-check/schema.ts`. `DecimalString` is `string` |
| Postman | Collection 407 requests. Folder "OpenAPI 0.19.0 coverage" has 337 requests. **Not executed.** |

## Phase 7 — Super Admin foundation

| Check | Result |
|-------|--------|
| App | `super-admin/` Vite SPA. ADR-049 |
| OpenAPI | **0.19.1**. Still **388/388** operations. Response schemas added for the foundation endpoints |
| Structural lint | Redocly `docs/redocly.structural.yaml`: **valid** |
| Recommended lint | **115 errors, 243 warnings**. First error is a missing `summary` on `mobileLogout`. Not claimed as a pass |
| Frontend | typecheck pass, ESLint pass, Vitest 7 pass, Vite build pass, Playwright 6 pass |
| Backend suite | `php artisan test`: **251 passed / 1715 assertions**. Pint pass. PHPStan 0 errors |
| Live API | `SuperAdminFoundationContractTest` on `transportpro_testing` |
| Playwright | Mocked JSON. Screenshots in `super-admin/e2e/screenshots/` |

## Phase 8A — Plans, versions, and feature catalog

| Check | Result |
|-------|--------|
| OpenAPI | **0.19.2**. Still **388/388** operations. Plan and feature response schemas added. No new routes |
| Structural lint | Redocly `docs/redocly.structural.yaml`: **valid** |
| Recommended lint | **115 errors, 240 warnings**. Not a pass. Mostly missing `summary` |
| Frontend | Node v22.12.0. typecheck pass, ESLint pass, Vitest 12 pass, Vite build pass |
| Bundle | Main JS **498.35 KB** (157.31 KB gzip). Phase 7 main chunk was about 1.06 MB (327 KB gzip). Dashboard/Recharts is a separate 298.25 KB chunk |
| Mocked Playwright | **7 passed** |
| Live browser | `playwright.api.config.ts` against `transportpro_e2e`: **5 passed** (login, session, plan create, version, planned-feature 422, duplicate code, logout, MFA) |
| Backend suite | `php artisan test` on `transportpro_testing`: **252 passed / 1746 assertions**. Pint pass. PHPStan 0 errors |
| Node | v22.12.0 ran the gates. Several packages prefer Node 22.13 or 22.22. No newer Node is installed |

## Gate status

**Phase 8A.1 visual approval failed.** The shell and palette were not enough. Phase 8A.2 rebuilt page structure against the V2.1 PNGs and is stopped for a new visual review. No screen is marked PASS. Phase 8B has not started.

**Phase 8A gate remains complete.** Do not start Phase 8B, React Native, new business endpoints, Phase 6.2C, or live provider integrations without explicit approval.

## Phase 8A.2 evidence

Commands run from `super-admin/` on 2026-11-26:

- `npx tsc -b --pretty false` — pass (also as part of `npm run build`)
- `npx eslint . --max-warnings 0` — pass
- `npx vitest run` — 5 files, 12 tests passed
- `npm run build` — pass
- `npx playwright test --reporter=line` — 8 passed (foundation, plans, phase-8a-2 visual shots)
- Live `npx playwright test -c playwright.api.config.ts` with `E2E_VITE_PORT=5174`, `E2E_API_PORT=8010`, and `E2E_BASE_URL=http://127.0.0.1:5174` against `transportpro_e2e`: first run **4 passed, 1 failed**. The raw planned-feature `POST /api/v1/platform/saas/plans` returned **401** instead of **422**. Login, reload, logout, and MFA passed, and the browser stayed signed in.

### Authentication regression — fixed, still stopped for visual approval

Root cause: Playwright's `page.request` sent the session cookie and `X-XSRF-TOKEN`, but it sent neither `Origin` nor `Referer`. Sanctum treats a request as stateful only when one of those headers matches `SANCTUM_STATEFUL_DOMAINS`, and otherwise does not start the session. The sorted middleware for `POST /api/v1/platform/saas/plans` is `EnsureFrontendRequestsAreStateful`, then `auth:sanctum`, then `EnsureApiSession`. The guard therefore ran before the cookie could be loaded and returned **401**. The same POST from the browser, which sends `Origin: http://127.0.0.1:5174`, reached the controller and returned **422** `saas_feature_not_operational`. Port 5174 was already included in the isolated E2E stateful-domain list; that setting fixed an earlier login failure and was not the cause of this 401. Production stateful domains were not widened. Sessions are still not started for a cookie that arrives without a stateful origin, so the domain restriction and CSRF stay in place.

The live request now sends the SPA `Origin` and `Referer` with the existing CSRF header. It is not mocked.

Re-run on 2026-11-26, same isolated ports and `transportpro_e2e`:

- `php artisan test --filter=PlatformAuthTest` on `transportpro_testing`: **6 passed / 26 assertions**. A session cookie without `Origin` or `Referer` returns **401**. The same cookie with `Origin: http://localhost:5173` returns **200**.
- `npx tsc -b --pretty false` — pass
- `npx eslint . --max-warnings 0` — pass
- `npx vitest run` — 5 files, **12 passed**
- `npm run build` — pass
- `npx playwright test --reporter=line` — **8 passed**
- Live Playwright — **5 passed** (2.5m). Asserted statuses: session **200** for `e2e-platform@transportpro.test`, companies **200**, valid plan POST **201**, planned-feature POST **422** `saas_feature_not_operational`, session **200** after that 422, reload kept the signed-in plan, anonymous companies request **401**. Company-user rejection, session restore after reload, logout, and MFA also passed.

Files: `super-admin/e2e/api/plans.integration.spec.ts`, `backend/tests/Feature/Auth/PlatformAuthTest.php`. No accounting or subscription-rule changes. `transportpro` was not wiped. No new API routes. Phase 8B has not started.

### Final visual correction — still stopped for human visual approval

No screen is PASS. `toHaveScreenshot` baselines were not approved.

The companies list at 390 CSS pixels reported `documentElement.scrollWidth` 781 while `body.scrollWidth` stayed 390. The wide table sits in `.table-scroll` and is reachable by scrolling that container. The document width came from the screen-reader label in the last header cell (`position: absolute` inside the table). That label is now static and clipped inside the cell, and `.table-scroll` is `position: relative`. The table still scrolls inside its own container. Document `scrollWidth` is asserted at 390, 768, 1024, and 1440 on the dashboard and the companies list. At 390 the companies `.table-scroll` `scrollWidth` is greater than its `clientWidth`.

English pages still show the V2.1 Gujarati line under the title. Hindi screens do not. `hi.ts` contains no Gujarati script.

Dark viewport shots were added for MFA, access denied, company create, company detail, plan create, plan detail, feature catalog, profile, blocked, deferred, and not found. The dashboard viewport PNG is 1440×900. `dashboard-light-full.png` is the separate full-page capture.

Commands from `super-admin/` on 2026-11-26, after the layout changes:

- `npm run build` — pass (`tsc -b` included)
- `npx eslint . --max-warnings 0` — pass
- `npx vitest run` — 5 files, **12 passed**
- `npx playwright test --grep-invert "unapproved" --reporter=line` — **8 passed** (40.3s), including the reference comparison spec, on the build that includes the restored table-cell padding
- `npx playwright test e2e/phase-8a-2-visual.spec.ts --grep "unapproved" --reporter=line` — **1 failed**. `login-light-win32.png` does not exist. `updateSnapshots` is `none`, so the run did not write a baseline.

Phase 8B has not started.

### Final evidence submission — still stopped for human visual approval

The growth chart no longer draws an empty scale or month labels. It is an unavailable panel. No screen is PASS.

Commands from `super-admin/` on 2026-11-26:

- `npx tsc -b --pretty false` — pass
- `npx eslint . --max-warnings 0` — pass
- `npx vitest run` — 5 files, **12 passed**
- `npm run build` — pass
- `npx playwright test --grep-invert "unapproved" --reporter=line` — **8 passed** (57.8s)
- `npx playwright test e2e/phase-8a-2-visual.spec.ts --grep "unapproved" --reporter=line` — **1 failed**. `login-light-win32.png` does not exist. No baseline file was written.
- Live `npx playwright test -c playwright.api.config.ts` with `E2E_VITE_PORT=5174`, `E2E_API_PORT=8010`, and `E2E_BASE_URL=http://127.0.0.1:5174` against `transportpro_e2e` — **5 passed** (2.6m). The planned-feature request still sends `Origin` and `Referer`. The first attempt timed out at 180s while `migrate:fresh` was still running. The webServer wait is now 300s. Development servers on 5173 and 8000 were left running. `transportpro` was not wiped.

Review package: `TransportPro_Phase_8A_2_Final_Visual_Review.zip`. Requirement verdicts are in `docs/UI_DESIGN_FIDELITY_AUDIT.md`. Intentional differences are in `docs/PHASE_8A2_INTENTIONAL_DIFFERENCES.md`.

Phase 8B has not started.

### Acceptance corrections — stopped for final human approval

Accepted screens were not redesigned. The plan editor is now tabbed. Company create uses compact field grids. The suspend dialog was captured in light and dark. No screen is PASS.

Commands from `super-admin/` on 2026-11-26:

- `npx tsc -b --pretty false` — pass
- `npx eslint . --max-warnings 0` — pass
- `npx vitest run` — 5 files, **12 passed**
- `npm run build` — pass
- `npx playwright test --grep-invert "unapproved" --reporter=line` — **8 passed** (46.2s)
- `npx playwright test e2e/phase-8a-2-visual.spec.ts --grep "unapproved" --reporter=line` — **12 failed** because the snapshot files do not exist. No baseline was written.
- Live `npx playwright test -c playwright.api.config.ts` with `E2E_VITE_PORT=5174`, `E2E_API_PORT=8010`, and `E2E_BASE_URL=http://127.0.0.1:5174` against `transportpro_e2e` — **5 passed** (2.5m). Origin and Referer remain on the planned-feature request. `transportpro` was not wiped.

Phase 8B has not started.

### Final UI polish — stopped for human approval

Accepted screens were not redesigned. The sidebar scrollbar is thin and theme-colored. Truncated and collapsed menu labels show the full name on hover and keyboard focus. Plan preview is a summary card bound to the form. Create plan disables version history. Existing plans keep read-only history. No screen is PASS.

Commands from `super-admin/` on 2026-11-26:

- `npx tsc -b --pretty false` — pass
- `npx eslint . --max-warnings 0` — pass
- `npx vitest run` — 5 files, **12 passed**
- `npm run build` — pass
- `npx playwright test --grep-invert "unapproved"` — **8 passed** (43.3s). The visual spec was run again after the truncated-label check and **passed** (46.3s).
- `npx playwright test e2e/phase-8a-2-visual.spec.ts --grep "unapproved"` — **14 failed**. Each failure is a missing snapshot. No baseline was written.
- Live `npx playwright test -c playwright.api.config.ts` with `E2E_VITE_PORT=5174`, `E2E_API_PORT=8010`, and `E2E_BASE_URL=http://127.0.0.1:5174` against `transportpro_e2e` — **5 passed** (2.6m). Origin and Referer remain on the planned-feature request. `transportpro` was not wiped.

Phase 8B has not started.

### Design freeze gate — visual baselines still pending

No screenshot was approved by a human, so no Playwright baseline was written. `docs/ui-baseline-manifest.json` lists 14 candidates, all `pending`. `updateSnapshots` stayed `none`. V2.1 PNGs were not overwritten. No screen is PASS.

The sidebar tooltip now measures truncation when the item is hovered or focused, so a late-loading font does not hide the full label.

Commands from `super-admin/` on 2026-11-26:

- `npx tsc -b --pretty false` — pass, including the production build's `tsc -b`
- `npx eslint . --max-warnings 0` — pass. `npx eslint src/components/shell/AppShell.tsx --max-warnings 0` — pass after the tooltip measurement change
- `npx vitest run` — 5 files, **12 passed**
- `npm run build` — pass
- `npx playwright test --grep-invert "unapproved"` — **8 passed** (1.1m) after the tooltip fix
- `npx playwright test e2e/phase-8a-2-visual.spec.ts --grep "unapproved"` — **14 failed**. Each error is a missing `*-win32.png` snapshot. No snapshot directory was created
- Live Playwright on `transportpro_e2e` — the run that overlapped the tooltip edit was **4 passed, 1 failed** because Vite reloaded `/` before the dashboard heading settled. The rerun after the source was stable was **5 passed** (2.6m). Origin and Referer remain. `transportpro` was not wiped.

Phase 8B has not started.

### Phase 8A.2 complete — light baselines approved

The human approved all 14 light-theme 1440×900 candidates on 2026-11-26. Playwright wrote `super-admin/e2e/phase-8a-2-visual.spec.ts-snapshots/*-win32.png`. `playwright.config.ts` keeps `updateSnapshots: 'none'`. Dark and responsive PNGs were not turned into baselines. V2.1 reference images were not overwritten. Original-reference rows stay PARTIAL where intentional differences remain.

Commands from `super-admin/` on 2026-11-26:

- `npx playwright test e2e/phase-8a-2-visual.spec.ts --grep "approved light baseline" --update-snapshots=all --workers=1` — **14 passed** (33.3s), writing the missing snapshots
- Same command without `--update-snapshots` — **14 passed** (24.0s)
- `npx tsc -b --pretty false` — pass
- `npx eslint . --max-warnings 0` — pass
- `npx vitest run` — 5 files, **12 passed**
- `npm run build` — pass
- `npx playwright test --grep-invert "approved light baseline"` — **8 passed** (55.3s)
- Live `npx playwright test -c playwright.api.config.ts` with `E2E_VITE_PORT=5174`, `E2E_API_PORT=8010`, and `E2E_BASE_URL=http://127.0.0.1:5174` against `transportpro_e2e` — **5 passed** (3.7m). Origin and Referer remain. `transportpro` was not wiped.

### Phase 8B — subscriptions, billing, and audit at the visual gate

No new business route or migration. OpenAPI **0.19.3** (ADR-051) documents the existing company subscription, usage, lifecycle, billing, and audit responses. Structural Redocly lint passed. The recommended preset is separate: **115 errors and 239 warnings**, still led by missing `operation-summary` entries. Route coverage stayed inside the full PHPUnit suite.

`backend/phpunit.xml` now forces `DB_DATABASE=transportpro_testing`. A first full run in this session was invalid: the process inherited `transportpro_e2e` while that database was being rebuilt, and 8 tests returned 500. The rerun used `transportpro_testing`.

Commands on 2026-11-26:

- `php artisan test --compact` on `transportpro_testing` — **254 passed, 1755 assertions**
- `composer lint` — Pint passed
- `composer analyse` — PHPStan **0 errors**
- `npx --yes @redocly/cli lint docs/openapi.yaml --config docs/redocly.structural.yaml` — valid
- `npm run generate:api` in `super-admin/` — regenerated `packages/api-contract/schema.ts`
- Frontend typecheck, ESLint, Vitest **15 passed**, production build, mocked Playwright **12 passed**, approved visual baselines **14 passed**, live Playwright **6 passed**. Details are in `docs/FRONTEND_TESTING.md`.

`transportpro` was not wiped. Phase 8C started only after the later explicit instruction.

### Phase 8C — dashboard reads at the approval gate

OpenAPI **0.19.4** (ADR-052). Five read routes. Coverage test is inside the PHPUnit suite, so documented operations are **393/393**. No tenant accounting mutation and no live charge. `transportpro` was not wiped.

Commands on 2026-11-26:

- `php artisan test --compact` on `transportpro_testing` — **255 passed, 1809 assertions**
- `composer lint` (`vendor/bin/pint --test`) — passed
- `vendor/bin/phpstan analyse --memory-limit=1G` — **0 errors**
- `npx --yes @redocly/cli lint docs/openapi.yaml --config docs/redocly.structural.yaml` — valid
- `npm run generate:api` — regenerated `packages/api-contract/schema.ts`
- `npx tsc -b` — passed inside `npm run build`
- `npx eslint . --max-warnings 0` — passed
- `npx vitest run` — **15 passed**
- Mocked Playwright except approved baselines — **13 passed** after the dashboard evidence spec (the first combined run was 12 passed and 1 failed because the empty-history assertion stayed on Hindi)
- Approved light baselines — **3 passed** (login, MFA, access denied) and **11 failed** on sidebar pixels. Snapshots were not updated. Candidates are in `super-admin/e2e/screenshots/phase-8c/baseline-candidates/`. Dashboard evidence is in `super-admin/e2e/screenshots/phase-8c/`.
- Live Playwright on `transportpro_e2e` with `E2E_VITE_PORT=5174`, `E2E_API_PORT=8010`, and `E2E_BASE_URL=http://127.0.0.1:5174` — **6 passed** (3.3m). `transportpro` was not wiped.

### Phase 9 — mobile API handoff at the approval gate

OpenAPI **0.19.5** (ADR-053). Four read routes. FASTag reversal was not added. Documented operations are **397/397**. `transportpro` was not wiped. `phpunit.xml` still forces `transportpro_testing`.

Commands on 2026-11-26:

- `php artisan test --compact tests/Feature/Mobile/Phase9MobileReadinessTest.php` — **1 passed, 28 assertions**
- `php artisan test --compact --filter=test_trial_extension_suspend_and_reactivate_mutate_the_stored_trial` — **1 passed, 16 assertions**. The same stored trial id was extended by 9 days, suspended, and reactivated to `active`.
- `php artisan test --compact` on `transportpro_testing` — **257 passed, 1853 assertions**
- `composer lint` — Pint passed
- `phpstan analyse --memory-limit=1G` with one process — **0 errors**. The temporary config file was deleted.
- `npx --yes @redocly/cli lint docs/openapi.yaml --config docs/redocly.structural.yaml` — valid
- `tests/Feature/Contract/OpenApiRouteCoverageTest.php` — **2 passed, 11 assertions**
- `npm run generate:api` — regenerated `packages/api-contract/schema.ts`
- `php scripts/sync_postman.php` — added the missing requests. The four new GET requests were executed by PHPUnit, not in the Postman app.
- `npx eslint . --max-warnings 0` — passed
- `npx vitest run` — **15 passed**
- `npm run build` — passed
- Mocked Playwright except approved baselines — **13 passed**
- Approved light baselines — **3 passed** (login, MFA, access denied) and **11 failed**. `updateSnapshots` stayed `none`. The candidates were not promoted.
- Live Playwright on `transportpro_e2e`, ports 5174 and 8010 — first run **5 passed** and 1 failed: the plan-detail heading was absent after reload within 20 seconds. The same test passed on a retry (**1 passed**, 34.5s). `transportpro` was not wiped.

### Mobile Phase 1 — foundation at the approval gate

Expo app in `mobile/`. No backend migration and no business route. `transportpro` was not wiped. Native screenshots were not captured: no Android device and no AVD. Visual approval stays pending. The eleven Super Admin candidates were not overwritten.

Commands on 2026-11-26:

- `npx tsc --noEmit` — passed after React and react-dom were set to 19.3.0
- `npx eslint .` — passed
- `npx jest --ci` — **13 passed**
- `npx expo-doctor` — **18/18 passed** after `react` and `react-dom` 19.3.0. The earlier check was 17/18 on 19.3.1
- `php artisan test --compact tests/Feature/Auth/MobileAuthTest.php` — **5 passed, 30 assertions** on `transportpro_testing`
- `adb devices` — no device attached

Details: `docs/MOBILE_PROGRESS.md`.

### Mobile Phase 2 — masters at the approval gate

No backend file changed. `transportpro` was not wiped. Native screenshots were not captured: `adb devices` listed no device.

Commands on 2026-11-26:

- `npx tsc --noEmit` in `mobile/` — passed
- `npx eslint . --max-warnings 0` in `mobile/` — passed
- `npx jest --ci tests/masters.test.ts tests/shell.test.ts tests/foundation.test.ts` — **23 passed**
- `npx expo-doctor` — **20/20 passed**
- Existing Laravel master tests on `transportpro_testing`: `VehicleMasterTest`, `MasterDataTest`, and `VehicleGroupAndPartnershipTest` — **15 passed, 67 assertions**. The full suite was not re-run because no backend file changed.

### Mobile Phase 3 — trips, diesel, and expenses at the approval gate

One backend change: trip expense show and update reject a driver who is not assigned to that trip. No migration. `transportpro` was not wiped. OpenAPI stays 0.19.5.

Commands on 2026-11-26:

- `npx tsc --noEmit` in `mobile/` — passed
- `npx eslint . --max-warnings 0` in `mobile/` — passed
- `npx jest --ci` in `mobile/` — **33 passed**
- `npx expo-doctor` — **20/20 passed**
- `adb devices` — no device attached
- `php artisan test --compact` — **258 passed, 1857 assertions** on `transportpro_testing`

Details: `docs/MOBILE_PROGRESS.md`.

## Partial-screen batch 1 — 4 December 2026 (API 0.23.25, uncommitted)

- Party credit overdue figures and brought-forward statement; driver stop progress and evidence (ADR-065); yearly mileage months.
- Isolated MySQL: Operations 52, Fuel 12, Contract 2, LedgerCompletion 2 passed. Accounting 130: the 16 failures are the concurrency tests, which require the `transportpro_testing` name and were not re-run this batch. Full suite not run.
- Pint passed; PHPStan 26 (unchanged baseline); Mobile Jest 501, tsc clean, lint 0 errors; Super Admin tsc clean.

## Batch 2: vehicles, drivers and masters (4 December 2026, uncommitted)

- Salary advances and salary ledger (ADR-066); no forced 30-day party default.
- Fixed: `POST /vehicles` with `assign_driver_id` returned 500; the `driver_pay` report failed on any salary record (wrong column names) and now counts set-off advances as settled.
- Run on the isolated server: Accounting 131 tests, 16 failures that need the `transportpro_testing` database name; those files then passed there (PartnerPaymentBalance 1, TransferCancelRace 6, TransferConcurrency 4, SettlementConcurrency 5, MySqlConcurrency 5). Operations 52, Masters 23, Contract 2 passed. Mobile Jest 501 passed, TypeScript clean. PHPStan at its 26 baseline. Pint reports two Platform controllers not changed here. Full suite not run.


## Batch 8: final partial screens (4 December 2026, API 0.23.31, uncommitted)

- `GET /trips?search=`; driver profile rows; first-run introduction; Save busy while photos are read; `routes/console.php` formatting (schedule unchanged).
- Isolated MySQL: Operations 53 passed (includes new TripSearchTest), Contract 2 passed. Mobile Jest 501 passed, TypeScript and lint clean. PHPStan at its 26 baseline; Pint passed on the changed PHP files. Contract schema regenerated. Full suite not run.

## Phase 9: release-quality pass (6 December 2026, uncommitted)

Backend (confirmed)
- `php artisan test`: **403 tests, 4,846 assertions passed**. PHPStan **0 errors** (no ignores, baseline or strictness change). `pint --test` passes repo-wide. No PHP changed after these runs.

Mobile and build (confirmed)
- `tsc --noEmit` and `expo lint` clean; Jest **44 suites, 536 tests passed** (re-run after the changes below).
- Native `./gradlew app:assembleDebug` succeeded (7m 5s). The debug APK was installed over the existing app with `adb install -r` (no uninstall, data kept). Native splash (blue "T" on dark) and normal launch were seen on the phone; the signed-in session and data survived. The launcher icon is the same asset as the splash but the home-screen icon itself was not looked at in the app drawer. The animated in-app splash was not separately captured.

Corrections made
- Hindi and Gujarati "Choose your language" subtitle was left in English; now translated (`i18n/resources.ts`). Checked on the phone in Hindi.
- The offline queue row showed the planned date as `2026-12-06`; it now uses the same localized date as every other screen (`features/offline/entryPresentation.ts`).
- Raw server text was reviewed: `errorMessage()` already shows English server wording only for non-technical 4xx errors; Hindi/Gujarati, 5xx and technical text use translations. No change needed.

Checked on the vivo (720x1608, dev client on Metro 8081, API 8000, `transportpro`, QA Dashboard Transport)
- Roles: Owner (home, vehicles, trips, accounts, more, settings), Office Staff (home, trips), Driver (home with an in-progress trip, profile).
- Languages: English (all owner screens), Hindi (owner, staff, driver, dialogs, offline sync), Gujarati (trips, new-trip place selector, logout dialog).
- Themes: Light, Dark, and System following the OS (OS night mode toggled yes/no; app switched each time).
- Trips: route-first cards, a 4-leg round trip with "via 3 places", Gandhidham/Rajkot/Ahmedabad/Deesa/Amreli names wrapping, at normal size and at font scale 1.5 (tab labels, cards and the New trip button hold; the search placeholder truncates with an ellipsis).
- Dialogs/toasts: themed confirmation (Hindi and Gujarati), Hindi queued toast (warning tone) on a saved offline entry, Hindi refusal text when the QA plan lacks the feature.
- Driver dashboard shows route, trip number, vehicle and quick actions only: no freight, profit or balances.
- Phone settings changed for the test and restored: font scale 1.0 and OS night mode "yes" are as originally recorded; the app is back to English, Light, owner, QA Dashboard Transport. `adb reverse 8000/8081` are active.
- Screenshots: `docs/phase9-device-evidence/` (evidence only, not design baselines).

Not verified
- "Synced" toast on the phone: the QA plan refused the queued trip, so the entry stayed pending (covered only by `tests/feedback.test.tsx`). One pending offline trip (note `QA_Phase9_offline_test`) remains in the owner's queue on the phone.
- Processing and Information dialogs and the Warning dialog other than logout were not triggered on the phone (unit-tested only).
- Gujarati: Trips list, place selector and logout dialog only; owner screens beyond these, and Hindi driver screens other than home and profile, were not opened.
- Font scale 2.0, very narrow devices, and the Expo dev-menu button that overlaps header icons in the dev client (not part of the release app) were not assessed.
- Place names stay as entered (Latin); no translated name columns exist and none were invented.
- Super Admin was not touched. Phase 10, Git integration and VPS deployment were not started.

## Phase 10: release verification (6 December 2026, uncommitted)

- Backend 404 tests / 4,848 assertions passed, PHPStan 0 errors, Pint passed, 0 pending migrations. Mobile 536 tests, tsc and lint clean. Super Admin 52 tests, tsc, lint and build clean.
- Fixed: protected API routes returned 500 to guests without a JSON `Accept` header (now 401, test added); five stale Super Admin tests; company list Retry now reloads the totals; API contract `schema.ts` regenerated.
- QA plan WF_PLAN got a version with `sync.offline` (QA companies 10 and 11 only); the pending offline trip then synced. No plan in the database includes `sync.offline`.
- Release APK builds but is debug-signed and needs an HTTPS API. Recommendation: NO-GO until fixed. See `docs/UAT_READINESS.md`.

## Phase 11 — UAT release blocker resolution (6 December 2026)

Completed and verified:
- OpenAPI structural lint: 33 errors to 0. Duplicate show routes for party receipts and pump payments merged (numeric id or client UUID on one route). `packages/api-contract/schema.ts` regenerated.
- Android release signing: Expo config plugin `mobile/plugins/withReleaseSigning.js`, keystore script, build script `mobile/scripts/build-uat-apk.sh`; release builds fail safely without credentials; version 0.2.0 / versionCode 2. Procedure: `docs/ANDROID_RELEASE_SIGNING.md`.
- Database incident: read-only review recorded in `docs/admin-audit/DATABASE_INCIDENT.md` (status still open).
- VPS requirements: `docs/UAT_DEPLOYMENT_PLAN.md` (plan only, nothing run on a server).
- Git hygiene: local evidence and build output untracked; secrets, keystores, dumps and QA credentials ignored.

Not completed (do not treat as done): permanent keystore creation and signed-APK certificate verification; `sync.offline` plan configuration through Super Admin; Super Admin browser verification with MFA; signed-build accounting walkthrough; VPS deployment.

## Platform MFA policy

Owner decision of 7 December 2026, implemented in `PlatformMfaRequirement` and covered by `PlatformMfaPolicyTest`:

| Environment | MFA for platform accounts |
|---|---|
| `local` | Default required; `PLATFORM_MFA_REQUIRED=false` disables it. |
| `staging` | Default required; `PLATFORM_MFA_REQUIRED=false` disables it. |
| `production` | Always required. The flag is ignored. |
| `testing` and any other environment name | Always required (fail closed). |

Existing authenticator secrets, recovery codes, setup and verify routes, rate limits, permissions and audit logging are unchanged.
