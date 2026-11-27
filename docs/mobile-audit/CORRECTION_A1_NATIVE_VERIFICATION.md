# Correction A1 — native verification

**A1.1 update (27 November 2026):** FASTag statement isolation, driver denial of that same route, and an ordinary 422 are now recorded below. A-SEC-01 is **VERIFIED**. The earlier rows in this file stay as the first gate.

## A1.1 final closure

**Device:** same emulator `emulator-5554`, AVD `Medium_Phone`, Expo Go 58.0.6, Metro port 8082.  
**API:** the already running Laravel process on port 8001. Health reported database `transportpro_testing` before any fixture write. `transportpro` was not modified.  
**Emulator URL:** `http://10.0.2.2:8001/api/v1` (`mobile/.env` public API base, local only).  
**Fixtures:** recreated on `transportpro_testing` only, through `Company` / `CompanyMembership` factories, `ChartOfAccountsSeeder`, and `FastagAccountService`. Companies: A1 Company Alpha (id 9), A1 Company Beta (id 10). FASTag accounts: Alpha id 1 balance `4181.50`, Beta id 2 balance `7264.25`. Owner `a1-owner@example.test` belongs to both. Driver `a1-driver@example.test` belongs to Alpha only. Passwords and tokens were not recorded.  
**Later PHPUnit** `RefreshDatabase` on `transportpro_testing` clears those rows. That is the test database.

Screenshots: `docs/mobile-audit/evidence/a1-final/`.

| ID | Role | Expected | Actual | Screenshot | Result |
|---|---|---|---|---|---|
| A1.1-N-FASTAG | Owner of Alpha and Beta | Each company shows only its FASTag balance; opening the other company's account id shows no figures | Alpha statement showed Calculated balance ₹4,181.50. After switch, Beta showed ₹7,264.25 and not ₹4,181.50. Opening Alpha account id 1 while Beta was active showed "Permission not available" and neither balance. Switch back showed ₹4,181.50 and not ₹7,264.25. | `05`, `06`, `07`, `08`, `09`, `10` | **PASS** |
| A1.1-N-DRIVER | Driver on Alpha, after owner logout | Same FASTag route shows denial and no figures; session stays signed in | Logout returned to Log in. Driver home had Home, Trips, More only. Statement route showed "Permission not available" and neither balance. | `14`, `15`, `16`, `17` | **PASS** |
| A1.1-N-422 | Owner | An ordinary validation failure does not end the session | Toll save with account id 1, amount 10.00, and date `not-a-date` showed "The transaction date field must be a valid date." Home, Vehicles, Trips, Accounts, and More stayed visible. No "Session ended". | `11`, `12`, `13` | **PASS** |
| A1.1-N-DELAY | — | Delayed old-identity response on device | Not reproduced on the emulator. No production delay was added. Covered by `tests/identitySecurity.test.ts`. | — | **NOT_EXECUTED** (native) |
| A1.1-N-ATTACH | — | A private file download that finishes after logout is not opened | Not downloaded on the device. Production `runAttachmentDownload` tests reject the late file, delete the temp path, and cancel the in-flight download on company change. | — | **NOT_EXECUTED** (native) |
| A1.1-N-PENDING | — | A real quarantined SQLite row survives logout and is hidden from the next user | Not inserted. Offline writes stay disabled (ADR-054). SQLCipher is still unverified, so this stays dependent on Phase 5.1. The repository test uses an in-memory executor and a non-financial marker. | — | **NOT_EXECUTED** (native). In-memory quarantine **PASS**. |

### Why equal numeric ids were not inserted

`fastag_accounts.id` is a global autoincrement primary key (`$table->id()`), with `company_id` as a separate foreign key. Two companies cannot hold the same primary key. Alpha's account is id 1 and Beta's is id 2. Creating a duplicate primary key would break the schema, so that was not done.

The same numeric id across identities is covered by the production `tenantKey` and `appQueryClient`: keys `['tenant', user, companyA, 'statement', 'fastag', 7]` and `['tenant', user, companyB, 'statement', 'fastag', 7]` are different, and a transition removes both. On the emulator, the real cross-tenant check was Beta requesting Alpha's account id. The API returned 404 with no balance, and the screen showed denial with no amount.

### Statement screen render loop

Opening the statement with `useQuery` threw "The result of getSnapshot should be cached" from `useTenantScope` and then "Maximum update depth exceeded" on the device. The same screen's home, company list, toll form, and profile rendered. `StatementScreen` now loads with `fetchQuery` on `appQueryClient`, still keyed by `tenantKey`, and drops a snapshot whose user, company, kind, or id no longer match. The empty permission list used by `useTenantScope` is a stable constant. React, React Native, and Expo were not changed. Mounted component tests remain blocked; that is recorded as TEST-06.

# First native gate (unchanged record)

**Date:** 27 November 2026  
**Device:** Android emulator `emulator-5554`, AVD `Medium_Phone`, `sdk_gphone64_arm64`  
**Client:** Expo Go 58.0.6 loading this repo (Expo SDK 58.1.0) from Metro on port 8082  
**API:** Laravel on this Mac, `php artisan serve --host=0.0.0.0 --port=8001 --no-reload` with `DB_DATABASE=transportpro_testing`  
**Emulator base URL:** `http://10.0.2.2:8001/api/v1`  
**Development database `transportpro`:** not modified and not wiped. The already-running server on port 8000 stayed on `transportpro`.  
**Maestro:** not installed. UI steps used `adb` taps and `uiautomator`.  
**Passwords and bearer tokens:** not recorded.

Synthetic companies and users were inserted only into `transportpro_testing` (0 companies before the seed). Names used on screen: A1 Company Alpha, A1 Company Beta, A1 Company Gamma; vehicles `A1ALPHA01`, `A1BETA001`, `A1GAMMA01`; trips `A1-ALPHA-TRIP`, `A1-BETA-TRIP`, `A1-GAMMA-TRIP`. A later PHPUnit run uses `RefreshDatabase` on `transportpro_testing` and clears that database. That is the test database, not `transportpro`.

Screenshots: `docs/mobile-audit/evidence/a1-native/`.

## Environment

| Check | Result |
|---|---|
| OS | Darwin arm64 (Mac) |
| Node / npm | v26.13.1 / 11.20.0 |
| Java / JAVA_HOME | No JRE. `JAVA_HOME` unset. Expo Go was used, so native compilation was not required. |
| ANDROID_HOME | `/Users/dhirajgangal/Library/Android/sdk` |
| ADB | 36.0.0; `emulator-5554` device |
| SDK platforms | android-34, 35, 36, 36.1 |
| System image | android-36 / google_apis_playstore |
| Expo Go | `host.exp.exponent` versionName 58.0.6, installed |
| API health | Port 8001 reported database `transportpro_testing`, status ok. Emulator `nc` to `10.0.2.2:8001` succeeded. |
| App launch | Login screen rendered (`01-launch.png`) |

## Scenario results

| ID | Role | Expected | Actual | Screenshot | Result |
|---|---|---|---|---|---|
| A1-N-A | Owner of Alpha and Beta | Switch hides the other company's vehicles and trips, then restores them | Alpha showed `A1ALPHA01` and `A1-ALPHA-TRIP`. After switch, Beta showed `A1BETA001` and `A1-BETA-TRIP` with no Alpha strings. Switch back showed `A1 Company Alpha` and `A1ALPHA01`. | `03`–`13` | **PASS** |
| A1-N-B | Owner then independent User B (Gamma) | Logout then User B sees only Gamma; back does not reopen the previous user's screens | After logout, login form. User B home is `A1 Company Gamma`. Vehicles `A1GAMMA01`. Trips `A1-GAMMA-TRIP`. No Alpha/Beta strings. Back from trips returned to User B home. | `14`–`17` | **PASS** |
| A1-N-C | Driver on Alpha | No Accounts tab; no company profit/ledgers; no other company's trips; direct statement/trip routes deny without figures | Tabs were Home, Trips, More. No Accounts. Home had no outstanding/profit figures. Trip list count 0, empty state, no `A1-ALPHA-TRIP`. Statement deep link and trip `/trips/5` showed "Permission not available" and no amounts. Session stayed signed in. | `18`–`20`, `23` | **PASS** |
| A1-N-D | Driver | Revoked token shows one expired screen, hides records, sign-in again works | Testing-DB device token row deleted (count 1 → 0). Pull-to-refresh replaced the UI with "Session ended" and the English body. No trip or statement figures. Sign-in again returned to the driver home. One expired screen, not a stack of them. | `21`, `22` | **PASS** |
| A1-N-E | — | Delayed old-identity response must not fill the new session | Not reproduced on the emulator. Covered by `tests/identitySecurity.test.ts` only. | — | **NOT_EXECUTED** (native) |
| A1-N-F | Driver | Failed protected open does not show stale figures; 403/422 do not sign out | Statement and trip deep links showed denial and left the driver shell in place (still Home/Trips/More). A crafted 422 on a financial form was not executed. | `20`, `23` | **PASS** for denial-without-data and session kept. **NOT_EXECUTED** for a live 422. |
| A1-N-G | — | Logout/switch keep quarantined pending rows and do not show them to the next user | No pending operational writes were inserted. Offline writes stay disabled (ADR-054). The next user did not see the previous user's vehicles or trips. On-device SQLite rows were not read out of Expo Go. | `14`–`17` | **NOT_EXECUTED** for a real pending row. **PASS** that the next identity did not see the previous identity's records. |

## Issue status after this gate

| ID | Status | Why |
|---|---|---|
| A-SEC-01 | **FIX_IMPLEMENTED** (not VERIFIED) | Company and user list isolation passed on device. The written acceptance also requires an owner FASTag statement with figures, logout, and the same route as a driver, plus two companies with the same numeric resource id. No FASTag wallet with a distinctive balance was seeded, and Alpha/Beta vehicle identifiers differed. |
| A-SEC-02 | **VERIFIED** | Revoked synthetic token → one expired screen → reauthentication on the emulator. |
| A-SEC-06 | **VERIFIED** (client) | Driver deep links to a statement and a trip rendered denial and no protected figures. Server-side negatives remain Audit D. |
| A-FUNC-05 | **FIX_IMPLEMENTED** | In-app switch Alpha ↔ Beta passed. Forced select failure was not run. |
| A-OFF-03 reactivation | **FIX_IMPLEMENTED** | No pending rows existed to reactivate. |
| TEST-04 | **FIX_IMPLEMENTED** | Native user/company isolation passed for vehicles and trips. Statement-figure acceptance still open with A-SEC-01. |

## Source review (no extra code changes)

- `chooseCompany` calls `selectMembership` before `transitionIdentity` and `applyActive` (`sessionStore.ts`). `runExclusive` serializes overlapping switches. The company header is updated in `applyActive` before `set`, so screens re-render after the header matches the new company. A request that started before the switch still carries the old generation and is rejected.
- Protected 401s go through `reportSessionExpired` in `client.ts`. Login with no authenticated identity does not expire (generation/user check).
- `transitionIdentity` clears the mutation cache, so a late `onSuccess` does not run against a removed mutation. Late HTTP bodies throw `identity_changed` before data is returned.
- Query keys include user and company, not a permission version. A same-company permission change does not by itself drop cache until an error or a new identity. Detail screens hide data when the query errors.
- `clearPrivateAttachmentCache` deletes every cache file named `attachment-*`, not one user's subset. That is the shared-device behavior. A download that finishes after cleanup could write a new file; downloads are not generation-gated in `privateFile.ts`. No attachment was downloaded in this run.

## Jest component-test loop

Installed: React 19.3.0, React Native 0.88.1, Jest ~30.5.2, jest-expo ~58.0.16, `@testing-library/react-native` 14.1.0.

Rendering `StatementScreen` inside `QueryClientProvider` threw `Maximum update depth exceeded` in `react-reconciler` (`useSyncExternalStore` / `forceStoreRerender` during passive mount). The same screens rendered in Expo Go, so this is the Jest renderer, not the production query loop. No package was upgraded or downgraded. No dependency change is proposed. The component test file was not kept. Production-path coverage remains `tests/identitySecurity.test.ts` (16 tests).

## Quality gates this run

| Command | Result |
|---|---|
| `npx tsc --noEmit` | Pass |
| `npx eslint . --max-warnings 0` | Pass |
| `npx jest --ci --watchman=false` | 7 suites, 62 passed |
| `npx expo-doctor` | 20/20 |
| `MobileAuthTest` + `DriverPermissionsAndProfitTest` | 9 passed, 49 assertions on `transportpro_testing` |

**STOP.** Correction A2 was not started.
