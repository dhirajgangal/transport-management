# TransportPro: client UAT readiness report

Phase 10, 6 December 2026. Nothing was committed, pushed, merged, deployed or distributed. Evidence comes from commands and device checks run in this phase; anything not listed as verified was not verified.

## Recommendation: NO-GO for client UAT with a standalone APK today

The product is functionally sound in the QA company and every automated gate is green. The release path is not ready. Three things block handing an APK to the client:

1. **The release APK is signed with the Android debug keystore** (`mobile/android/app/build.gradle`, `release` uses `signingConfigs.debug`). A production keystore must be created and kept outside Git by the owner. An APK signed with the debug key cannot be updated later by a properly signed build.
2. **No HTTPS API exists to test against.** A release build deliberately refuses a non-HTTPS API (`assertSecureProductionUrl`, and Android blocks cleartext in release). The release APK I built launched, showed no Expo Tools button or dev menu, and then reported "The server cannot be reached" because it only had the local HTTP API. Login, sync and every workflow are therefore **unverified in a release build**.
3. **`sync.offline` is in no plan.** Offline entries are saved safely on the phone but never sync unless the company's plan includes `sync.offline`. A commercial decision is needed about which plan carries it. I added it to the QA test plan only (see below).

GO becomes reasonable once: the keystore exists, the VPS serves the API over HTTPS, a release APK built against that URL passes a short device smoke (login, trip, offline entry and sync, report, logout), and the plan decision above is made. Details are in "Release-blocking issues".

## Latest results (all run in this phase unless noted)

| Check | Result |
|-------|--------|
| Backend `php artisan test` (isolated `transportpro_testing`) | **404 tests, 4,848 assertions passed** (403 plus one new regression test) |
| PHPStan | **0 errors**, no baseline change |
| Pint, repository-wide | **passed** |
| Migrations on `transportpro` | 41 migration files, all ran, **0 pending** |
| OpenAPI route coverage and contract tests | included in the PHPUnit run (`Feature/Contract`), passed |
| OpenAPI structural lint (Redocly 2.83.0, `docs/redocly.structural.yaml`) | **33 errors, unchanged from `HEAD`** (missing `bearerAuth` scheme on four operations, `nullable` keys, two duplicate-path pairs). Earlier notes called it "valid"; that is out of date. Not caused by this phase. |
| `packages/api-contract/schema.ts` | was out of date after Phase 8.2; regenerated and now matches `docs/openapi.yaml` |
| Mobile Jest (includes EN/HI/GU parity) | **44 suites, 536 tests passed** |
| Mobile `tsc --noEmit`, `expo lint` | clean |
| Android debug build (`assembleDebug`) | successful (earlier this session) |
| Android release build (`assembleRelease`) | successful, 16m 25s, 137 MB APK; debug-signed (see blocker 1) |
| Super Admin `vitest` | **14 files, 52 tests passed** (5 were failing, see below) |
| Super Admin `tsc -b`, `eslint`, production build | clean / clean / built |

## Corrections made in Phase 10

- **Guest API calls returned a 500.** A request without `Accept: application/json` to any protected route threw "Route [login] not defined" and returned a stack trace in debug mode. It now returns 401 JSON (`bootstrap/app.php`, `redirectGuestsTo`); regression test `GuestApiResponseTest`.
- **Super Admin suite had 5 failing tests** (stale fixtures after later screen changes, not product defects): the subscription detail stubs lacked `/plans` and `entitlements.limits`; one billing test assumed the search box does not narrow payments. Fixtures updated. One small behaviour change: **Retry on the company list now also reloads the status counts**, so the totals card no longer stays "Unavailable" after a successful retry (`CompanyListPage.tsx`).
- **Offline QA verification.** The pending `QA_Phase9_offline_test` trip stayed on the phone, untouched, while the plan refused it (the entry was never discarded). I published a new version of the QA test plan WF_PLAN (version 3) with `sync.offline` through the platform plan service, and pointed QA companies 10 and 11 (both trial subscriptions of WF_PLAN) at it by updating their entitlement snapshots directly, because trial subscriptions cannot use the plan-change request ("no billing cycle"). The next sync sent the entry, which became trip T2026120009 (Synced). A second offline entry made and synced the same way became T2026120010. Both are Draft QA trips with a note starting `QA_Phase9`. No other company was changed.
- `packages/api-contract/schema.ts` regenerated.

## Verified functionality

Evidence is the automated suites (404 backend, 536 mobile, 52 Super Admin tests) plus the device and API checks below. Backend tests cover the workflow areas by file count: Accounting 20 files / 124 tests, Operations 53, Platform 38, Masters 34, Fastag 23, Auth 22, SaaS 19, Sync 18, Gps 17, Tenancy 13, Fuel 12.

On the vivo (Owner, Office Staff, Driver; English, Hindi, Gujarati; light, dark, system; font scale 1.0, 1.5 and 2.0):
- Login, company selection, logout (with confirmation) and re-login for all three roles.
- Owner: home dashboard, vehicles, trips, accounts landing, more, settings, language and appearance.
- Trips: single-route, multi-stop and round-trip cards (route first, "Round trip, via 3 places"); new trip creation through the offline form; Gujarati place selector with recent and all places.
- Driver: current-trip dashboard with route, trip number, vehicle and quick actions, and no freight, profit or balances.
- Offline: queued toast ("Saved on this device. It is not on the server yet."), entry kept through a plan refusal, then synced on its own after the plan allowed it; queue row date is localized.
- Theme: the app follows the phone's night mode both ways when set to System.
- Font scale 2.0: Home and Trips wrap without clipping or overlap; the New trip button and tab labels stay usable.
- Release build: launches, no Expo Tools button, no dev menu, keeps the signed-in session after install over the debug build (data not cleared).

## Security and data integrity checks

Live checks against the running API (QA company 10, three real logins, no data written):
- **Roles.** 48 read endpoints per role. The driver gets 403 on every accounting, party, partner, report, location, notification, support and subscription-usage route, and 200 only on its own trips, compensation, diesel, expense, vehicle, driver and fuel-pump reads. Office staff is refused reconciliation, team and report exports; the owner is allowed all of them. Owner and staff get 403 on the `/driver/*` routes.
- **Driver scoping.** The driver's `/vehicles` shows 1 vehicle (its own), `/drivers` 1 (itself), `/trips` 3 of the company's 10. No freight, profit, balance, payable or receivable fields appear in these responses.
- **Tenant isolation.** A valid token with `X-Company-Id` of a company the user does not belong to gets 403 for owner, staff and driver, as does a request with no company header.
- **Authentication.** A wrong password gives 422 without a token; login is throttled (10 a minute, seen when logging in repeatedly).
- **Guests.** Protected routes return 401 JSON (after the fix above). `/.env` returns 404.
- **Safe errors.** Mobile maps server messages through `errorMessage()`; technical text, 5xx and non-English locales use translations.
- **Secrets.** `git ls-files` contains no `.env`, key, keystore, database dump or credential file. The QA credentials file (`backend/storage/app/qa/qa-dashboard-credentials.json`) and `mobile/android/` including the debug keystore are Git-ignored.
- Idempotency, duplicate submission, archived records, private documents, offline queue identity isolation, subscription enforcement and financial immutability rest on the passing automated tests (for example 29 test files mention idempotency, 63 tenancy). They were **not** re-exercised by hand in this phase.

## Partially verified

- **Business workflows end to end.** Not run by hand through the apps in this phase. Coverage is the automated suites; the live QA company has a driver, vehicle, party, fuel pump, locations, and trips up to in-progress, but receipts, payments, allocations, transfers, loans, EMI, Cash Credit, partner capital, FASTag, advances and settlements were not driven through the mobile UI today.
- **Reports and exports.** Report endpoints respond for owner and staff; Excel and PDF files were not opened. `/reports/cash-flow` needs date parameters (422 without).
- **Notifications, support, subscription.** The endpoints respond for owner and staff; the screens were opened for the owner only in earlier phases.
- **Gujarati and Hindi.** Trips, place selector, dialogs, dashboards and the offline screen only. Many other screens were not opened in those languages.
- **Super Admin.** Test suite, typecheck, lint and build pass. I did not sign in to Super Admin (platform admins require MFA) or click through company management, plans, trials, manual billing, support tickets and analytics in a browser. No other session owns Super Admin (all linked sessions are idle backend sessions), so nothing was coordinated.
- **Animated splash and launcher icon.** The native splash was seen; the animated in-app splash and the app-drawer icon were not checked separately.
- **Narrow screens.** `wm size` changes were not authorised, so a narrower physical size was not tested; font scale 2.0 was used as the stress case.

## Verification gaps that cannot be closed without new code or approval

- **Processing, Information and Warning dialogs:** the components exist and pass unit tests, but no screen uses them (only the danger/primary confirmation is used, for example Logout). They cannot be shown on a phone without wiring them in, which would be a new feature.
- **Release build against a real server:** needs the HTTPS VPS.
- **Full e2e of FASTag, GPS tracking, payment gateway:** external providers not configured.

## Outstanding business decisions (from `docs/BLOCKERS.md` and `CLIENT_ACCOUNTING_DECISIONS_PENDING.md`)

- Which plan includes offline sync (`sync.offline`); new in this phase.
- Revenue recognition and cross-month assignment: rules confirmed (ADR-070), implementation open (B-12; DR-A05, DR-A06).
- Final monthly profit formula and expense classification (B-02), the ₹10,750 profit discrepancy on the Sep-2025 sheet (B-01), partner rounding, negative profit and mid-month share changes (B-03, B-08; DR-A01, A04, A09, A17, A18), month finalisation (DR-A16), unknown EMI principal/interest (DR-A08), acquisition capitalisation (DR-A11).
- Original Excel/PDF monthly template for export parity (B-04).
- GPS: map provider, retention and consent wording (B-GPS-01 to 03), filter thresholds.
- Office staff custom permissions.

## Blocked accounting features (kept blocked on purpose)

Final monthly closing (`closing_policy_blocked`), profit distribution posting, acquisition capitalisation (`capitalization_policy_blocked`), EMI interest expense (`loan_breakdown_pending`), partner current-account credit and debit entries, automatic revenue recognition, FASTag toll reversal against a linked trip expense (B-FASTAG-04). None was enabled for testing.

## External integrations not configured

Outgoing email (invitations, password reset; no email or SMS codes are delivered), push notifications (the app says "shown in the app only"), card or bank payment for subscriptions (manual billing only), FASTag provider, map provider for GPS, and any HTTPS domain or certificate for the VPS.

## Known limitations

- The Trips search placeholder is truncated with an ellipsis at large font sizes.
- A queued offline entry shows only the date when no route or amounts were entered.
- Place names stay as entered; the location table has no Hindi or Gujarati name or district columns.
- Place and trip screens in the dev client show the Expo Tools button; the release build does not.
- Phone screenshots were unreliable now and then (needed an app relaunch); this is a device quirk, not an app fault.
- OpenAPI structural lint has 33 pre-existing errors (see above).

## Release-blocking issues

1. Release APK signed with the debug keystore. Needs a production keystore (owner action; keep it and its password outside Git, with a backup).
2. No HTTPS API for the release build; release login and workflows unverified. Needs the VPS, a domain and a certificate, then a release build with `EXPO_PUBLIC_API_BASE_URL` set to that URL.
3. Offline sync is not in any plan; decide before the client's plan is created.
4. The open database incident of 28 November (`docs/admin-audit/DATABASE_INCIDENT.md`) is still recorded as unresolved for the development database. It does not affect a fresh VPS database, but the owner should close it formally.
5. VPS production configuration is unverified: `APP_DEBUG=false`, a real `APP_KEY`, a production database user, mail settings, HTTPS and a backup routine.

## Non-blocking improvements

- Fix or regenerate the OpenAPI structural lint errors and the old "valid" claim in progress notes.
- Add device-level smoke tests for Super Admin screens and a release-build smoke script.
- Shorten the Trips search placeholder.
- Show the shared Processing and Information dialogs where a long action runs, once the owner wants them.
- Let trial subscriptions change plan without a billing cycle, so plan feature changes reach them through the supported path rather than a snapshot update.

## Database migration status

All 41 migrations have run on `transportpro`; none are pending. The testing database `transportpro_testing` is migrated by the test run. No `migrate:fresh`, wipe, reseed or restore was run. Nothing was changed in business data except the QA plan and the two QA subscriptions and the two QA draft trips described above.

## Android release build readiness

Built, not releasable: see blockers 1 and 2. The release APK is at `mobile/android/app/build/outputs/apk/release/app-release.apk` (Git-ignored build output, 137 MB, built with the local API URL and `production` mode, so it must be **rebuilt** with the final HTTPS URL and signing key before any distribution). Install over an existing debug install works without clearing data because both use the same key; a properly signed APK will **not** install over a debug-signed one without uninstalling, so testers must uninstall the debug app first.

## VPS deployment readiness

Not started and not approved. Needed first: server, PHP 8.5 with extensions and a queue/scheduler setup (`saas:process-subscription-states` hourly, `gps:purge-locations` daily), MySQL with InnoDB, HTTPS, `.env` set for production, `php artisan migrate --force`, a database backup schedule, Super Admin built (`npm run build`, output ignored by Git) and served separately, and the first super admins enrolled with MFA recovery codes (keep two).

## Git status review

- Branch `checkpoint/mobile-batch-8`; the last commits are the Phase 8-era checkpoints. Everything from Phases 8 to 10 is **uncommitted**: modified tracked files in `backend/`, `mobile/`, `docs/`, `super-admin/` and `packages/api-contract/`, plus new files: `backend/app/Support/BusinessDate.php`, five new backend tests, new mobile components and tests, `docs/phase9-device-evidence/` and this report.
- `onenivesh-banner/` is untracked and unrelated to TransportPro; decide whether it belongs in this repository.
- `docs/phase9-device-evidence/` holds 11 phone screenshots of the QA company (status bar shows the owner's notification icons). They are evidence, not design baselines; keep or drop before committing. No screenshot shows credentials. One screenshot taken mid-login briefly showed the QA password typed into the wrong field; it was not saved to the repo.
- Nothing secret is tracked. Database backups, QA credentials, the debug keystore and the Android project are ignored; no keystore for production exists yet.
- Other agents' work: the five Git worktrees under `.claude/worktrees/` belong to idle sessions and were not touched. The Super Admin tracked files had no uncommitted changes before this phase; my edits there are three test/fixture changes and the one-line Retry change described above.
- No commit, push, merge or deployment was done.

## Phase 11 update (6 December 2026)

Status: **still NO-GO for client distribution** until the owner completes the items below. Results from commands actually run:

| Gate | Result |
|---|---|
| Backend full suite (`php artisan test`) | 404 tests, 4,848 assertions, passed |
| PHPStan (`composer analyse`) | 0 errors |
| Pint (`--test`, repo-wide) | pass |
| OpenAPI lint (`docs/redocly.structural.yaml`) | 0 errors (was 33). Causes: 3.0-style `nullable` in a 3.1 spec (converted to `type: [x, 'null']`), unquoted YAML description, `bearerAuth` instead of `sanctumBearer`, and two duplicate path pairs. The pairs were merged into one route each (`/accounting/party-receipts/{partyReceipt}`, `/accounting/pump-payments/{pumpPayment}`), accepting a numeric id or a client UUID; behaviour is unchanged. |
| API contract | `packages/api-contract/schema.ts` regenerated |
| Mobile | jest 536 passed, tsc clean, expo lint clean |
| Super Admin | vitest passed, production build succeeded |
| Release signing | Gradle plugin and scripts done; release builds fail safely without a keystore (verified). **Keystore not yet created** (needs the owner), so no signed APK and no certificate verification yet. |
| Database incident | Read-only review done, no loss found, **not closed**; see `docs/admin-audit/DATABASE_INCIDENT.md` section 3 |
| VPS | Plan written (`docs/UAT_DEPLOYMENT_PLAN.md`); nothing run on the server |

Not done in Phase 11: offline-sync plan configuration through Super Admin (needs MFA sign-in by the owner), signed APK build (needs keystore and the real HTTPS URL), Super Admin browser verification (MFA), and the manual accounting-flow checks on a signed build.

Git: commit `7d4563c` (made outside this session) already contains `onenivesh-banner/`, `docs/phase9-device-evidence/` and generated `mobile/modules/system-bars/android/build/` files. `.gitignore` now ignores them, but untracking needs `git rm --cached` and an owner decision.

## Pre-merge verification (6 December 2026, after merging `origin/main` and the attachment-authorization fix)

| Gate | Result |
|---|---|
| Backend PHPUnit (full) | 408 tests, 4,896 assertions, passed |
| PHPStan | 0 errors |
| Pint (repo-wide, `--test`) | pass |
| OpenAPI lint | 0 errors |
| API contract | `schema.ts` regenerated after the merge; matches `docs/openapi.yaml` |
| Mobile | Jest 536 passed (44 suites); `tsc --noEmit` clean; `expo lint` clean |
| Super Admin | Vitest 52 passed (14 files); `tsc` clean; ESLint clean; production build succeeded |

**Platform MFA policy:** local and staging may opt out with `PLATFORM_MFA_REQUIRED=false`; production always requires it (see `docs/API_PROGRESS.md`).

**Remaining UAT release blockers (unchanged, none resolved by the merge):**
1. Permanent release keystore not yet created or backed up; no signed APK; certificate not verified.
2. `sync.offline` not yet configured on the UAT plan through Super Admin (needs MFA sign-in).
3. Database incident `docs/admin-audit/DATABASE_INCIDENT.md` still open.
4. VPS: domain, server inspection, HTTPS, clean database and mail are not decided (`docs/UAT_DEPLOYMENT_PLAN.md`).
5. Super Admin browser verification and the signed-build accounting walkthrough are not done.

## Signed staging APK (7 December 2026)

| Item | Value |
|---|---|
| Version / versionCode | 0.2.0 / 2 (`com.transportpro.mobile`) |
| Size | 69,971,212 bytes (arm64-v8a + armeabi-v7a) |
| APK SHA-256 | `ca030901de975a62dce4eaa7879d07cf0294a9b652bf28293d8376f250952efd` |
| Signer | `CN=Dhiraj Gangal, OU=Software Development, O=TransportPro, L=Ahmedabad, ST=Gujarat, C=IN` |
| Certificate SHA-256 | `d693c1cc46b213c9a6fd34f646592035092f81d86e5b7a2abccfd5fda7436df0` |
| Embedded API | `https://transport-api.dealmint.co.in/api/v1` (no emulator or localhost URL found) |
| Checks | JS bundle embedded, not debuggable, SQLCipher present in `libexpo-sqlite.so` |

**Not yet verified:** install and run on a phone, login and workflows against staging, Wi-Fi and mobile data. Staging also has no subscription plans, so a self-registered company cannot record data until a platform admin creates a plan and a trial is started.
