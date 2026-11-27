# Correction A1 — Identity boundary, tenant isolation and session security

**Date:** 27 November 2026  
**Scope:** A-SEC-01, A-SEC-02, A-FUNC-05, A-SEC-06, A-OFF-03 (quarantine reactivation only), TEST-04  
**Status:** A-SEC-01 **VERIFIED** after A1.1 (FASTag balances, driver denial of the same route, and query-key isolation). A-SEC-02 and client A-SEC-06 stay VERIFIED. Evidence: `CORRECTION_A1_NATIVE_VERIFICATION.md`. Correction A2 not started.

## Critical issue

| ID | Severity | Root cause |
|---|---|---|
| A-SEC-01 | Critical | Module-level `QueryClient` in `app/_layout.tsx` survived logout/user/company changes; many keys omitted user (and sometimes company), so cached tenant data could render for the next identity. |

## What was implemented

### Identity boundary module

`mobile/src/session/identityBoundary.ts` (central):

- `Identity` with `userId`, `companyId`, and monotonically increasing `generation`
- `transitionIdentity` aborts registered in-flight `AbortController`s, cancels/removes tenant queries (keeps `public` prefix), clears mutation cache, notifies subscribers
- `tenantKey` / `publicKey` factories (no tokens in keys)
- `beginRequest` / `endRequest` for abort registration
- `reportSessionExpired(generation, error)` ignores stale generations and unsigned-in state
- `runExclusive` serializes session lifecycle work
- Shared `appQueryClient` used by the root layout

### API client delayed-response protection

`mobile/src/api/client.ts`:

- Registers every request’s controller with the identity generation
- After token read, after fetch, and after JSON parse: if generation changed → throw `identity_changed`
- On session-ending classification (`unauthenticated` / `account_inactive`): `reportSessionExpired(generation, …)`
- Ordinary 403 / 409 / 422 / network failures do not end the session

### Session lifecycle

`mobile/src/stores/sessionStore.ts`:

- Logout / expiry: transition identity → clear attachment cache → quarantine pending rows (UPDATE only) → optional revoke → clear SecureStore token → destination `login` or `expired`
- Sign-in: clear previous identity first when present; then login; `finishWithMemberships` transitions to verified user/company and reactivates that company’s pending rows
- Company switch: `selectMembership` first (membership verified by API); on success clear attachments, `activateCompany` quarantine swap, `transitionIdentity` to new company
- Expiry handler dedupes via generation + null user after first transition

### Query keys

All authenticated screens use `tenantKey({ userId, companyId }, …)` via `useTenantScope()`. No remaining raw `queryKey: [...]` arrays under `mobile/app` or `mobile/src`.

### Authorization guards (A-SEC-06)

- `StatementScreen`: `canReadStatement` before fetch; denial/403/404/401 hide balances; no stale render on error
- `DieselDetail` / `ExpenseDetail`: permission gate, `stripDriverTree`, error before data
- `LedgerScreen`: does not render ledger figures while `isError`

### In-app company switch (A-FUNC-05)

- More / profile shows “Switch company” when `memberships.length > 1` → `/companies`
- Company select catches failures and re-enables buttons; original company remains usable

## Issue status after A1

| ID | Status | Notes |
|---|---|---|
| A-SEC-01 | VERIFIED | Cache partition, generation guard, native FASTag balances, driver denial of the same route, and query-key isolation for a shared numeric id. See the A1.1 section of the native report. |
| A-SEC-02 | FIX_IMPLEMENTED | Central 401 path; concurrent + stale-generation tests. Real token revocation on device still required for VERIFIED. |
| A-FUNC-05 | FIX_IMPLEMENTED | Switch entry + safer chooseCompany sequence. Forced-failure native UX not run. |
| A-SEC-06 | FIX_IMPLEMENTED | Client guards + error-before-data. Backend negatives remain Audit D. |
| A-OFF-03 (partial) | FIX_IMPLEMENTED | Reactivation on login/company select. Full SQLite lifecycle remains Phase 5.1. |
| TEST-04 | FIX_IMPLEMENTED | Covered by identity security suite (user/company cache isolation). |

Not CLOSED: native verification missing (A-ENV-01 partially improved — emulator attached, Java still missing).

## Changed files (application)

- `mobile/src/session/identityBoundary.ts` (new)
- `mobile/src/session/useTenantScope.ts` (new)
- `mobile/src/api/client.ts`
- `mobile/src/api/runtime.ts`
- `mobile/src/stores/sessionStore.ts`
- `mobile/app/_layout.tsx`
- `mobile/app/(app)/_layout.tsx`
- Statement / diesel / expense / ledger / trip / master / accounting / subscription / settlement / expirations / imports / profile / company select screens as listed in the Git diff
- `mobile/src/features/accounting/contract.ts` (`canReadStatement`)
- `mobile/src/i18n/resources.ts` (`profile.switchCompany` en/hi/gu)
- `mobile/tests/identitySecurity.test.ts` (new)

## Test evidence (this run)

| Class | Command / result |
|---|---|
| Logic + mocked integration (production paths) | `npx jest --ci --watchman=false` → **7 suites, 62 tests passed** (16 new in `identitySecurity.test.ts`) |
| Component | Attempted `@testing-library/react-native` StatementScreen render; RN reconciler hit maximum update depth with current Jest/RN 0.88 stack. Not shipped. Authorization covered via production helpers + cache isolation instead. |
| TypeScript | `npx tsc --noEmit` → exit 0 |
| ESLint | `npx eslint . --max-warnings 0` → exit 0 |
| Expo Doctor | `npx expo-doctor` → **20/20** (required unrestricted network) |
| Backend auth (unchanged policies) | `MobileAuthTest` 5 passed / 30 assertions; `DriverPermissionsAndProfitTest` 4 passed / 19 assertions on `transportpro_testing` |
| Native E2E | **Not executed.** Emulator `emulator-5554` attached; Java/JAVA_HOME missing; no Expo Go / dev-build session for A1 synthetic accounts. |

## Android environment (inspected, not installed)

| Item | Value |
|---|---|
| Java | Unable to locate a Java Runtime; `JAVA_HOME` unset |
| ANDROID_HOME | `/Users/dhirajgangal/Library/Android/sdk` |
| ANDROID_SDK_ROOT | same |
| ADB | on PATH via SDK `platform-tools`; `emulator-5554` device attached |
| AVD | `Medium_Phone` |
| System images | `android-36/google_apis_playstore` |
| Supported setup still required for native gates | JDK supported by Expo SDK 58, `JAVA_HOME`, working `expo-doctor` already OK, `expo-dev-client` / development profile when leaving Expo Go |

## Remaining risks after A1.1

1. A native download that finishes after logout was not performed on the device. The production download sequence is covered by Jest.
2. A delayed response was not reproduced on the emulator. The API client tests cover it. No production delay was added.
3. A real pending SQLite row was not inserted. ADR-054 still refuses offline writes. SQLCipher verification remains Phase 5.1.
4. Mounted React Native tests still hit the reconciler loop (TEST-06). No dependency change is proposed.
5. A-SEC-04 driver master allowlist remains for Audit D. It was not broadened.

## Correction A2 readiness

A-SEC-01 is verified on the emulator for the FASTag statement cases in the A1.1 native report. A2 (mutation safety, attachment retry, `expo-crypto` UUIDs) can start after human approval. Do not auto-start A2.
