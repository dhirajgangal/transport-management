# Mobile Recovery Audit — progress checkpoint

## 28 November 2026 · Saved-transfer response handling at human review

Final-review findings M1 and M3 corrected and covered by Jest. No emulator run for these changes. [Checkpoint](../CODEX_HANDOFF.md)

## 28 November 2026 · Transfer cancellation at human review

The discard race found in the final review is corrected (ADR-057) and verified on the emulator against a throwaway database. [Checkpoint](../CODEX_HANDOFF.md)

## 28 November 2026 · Restart-safe transfers at human review

ADR-056 implemented. Backend, Jest and Android emulator checks passed on throwaway databases. [Checkpoint](../CODEX_HANDOFF.md)

## 28 November 2026 · Transfer replay correction at human review

Server transfer replay and same-terms journal collisions are corrected and covered by feature, multi-process and mobile tests. No native run. [Checkpoint](../CODEX_HANDOFF.md)

## 28 November 2026 · A2.3 at human approval

Native double-confirm tests posted ₹31 received, ₹12 paid and ₹5 transferred, one document and balanced journal per transaction. Each of the two explicit allocations applied ₹7. Final synthetic bank/cash balances were ₹14/₹5. TypeScript and ESLint passed, Jest passed 95 tests, and focused Laravel passed 13 tests with 112 assertions. Transfer server replay and same-terms journal collisions remain open, alongside successful Android CSV upload and native compensation accrual. [Before/after ledger evidence and gate](../CODEX_HANDOFF.md)

## 28 November 2026 · A2.2 at human approval

A2.1 accepted. A2.2 passed TypeScript, ESLint, 89 Jest tests across 11 suites and 13 Laravel tests with 105 assertions on isolated transportpro_testing. Verified trip and statement replay, key rotation, lost acknowledgements, identity boundaries and the multipart encoder failure. Successful Android CSV upload and native compensation posting remain unverified. [Endpoint matrix](MUTATION_ENDPOINT_MATRIX.md) · [Checkpoint](../CODEX_HANDOFF.md)

## A2.1 Shared Mutation Guard · at approval gate · 28 November 2026

Integrated FASTag suggestion and approval, compensation accrual, and FASTag statement import. Seven focused tests passed. Full Jest passed 81 tests across 10 suites. TypeScript and ESLint passed. On Android a matched synthetic FASTag record produced one approved link and zero journals after repeated taps. One picker opened for repeated import taps. The CSV upload showed a network error and zero rows matched its hash in `transportpro_testing`. Successful multipart upload and native compensation accrual remain unverified. [Handoff and integration gaps](../CODEX_HANDOFF.md) · [Approved link](evidence/a2-1/04-link-approved.png)

## Driver Security Preflight · 28 November 2026

A-SEC-07 is verified on the API and Android after applying both approved business decisions. Android confirmed permission denial on app resume after revocation. TEST-06 remains open. [Verification](DRIVER_DATA_SCOPE_VERIFICATION.md)

## Correction A1.2 — navigation, at the human approval gate (27 November 2026)

The thirteen destinations that stayed on Home now open from the visible control. Cause: Expo Router `href: null` redirected hidden tabs back to Home. The profile Log out bar was also covering lower rows; the scroll keeps a margin equal to that bar. Report: `CORRECTION_A1_2_NAVIGATION.md`. Matrix: `NATIVE_NAVIGATION_MATRIX.md`. Screenshots: `docs/mobile-audit/evidence/a1-2-navigation/`.

- A-SEC-01 stays **VERIFIED**. Identity, tenant keys, and driver financial denial were not relaxed.
- QA company TransportPro QA Logistics is on `transportpro_testing` only. Guide: `QA_FIXTURE_GUIDE.md`. No subscription row exists. `transportpro` was not wiped.
- Quality: `tsc` pass; `eslint --max-warnings 0` pass; Jest **9 suites / 72 passed**; Expo Doctor **20/20**.
- TEST-06 stays open. Expired-subscription and missing-entitlement passes were **NOT_EXECUTED**.
- **STOP.** Correction A2, A3, A4, Audit B approval, GPS, and offline sync were not started.

## Correction A1.1 — final identity closure, at the human approval gate (27 November 2026)

Attachment downloads are bound to user, company, and generation. A late download is not opened. Company switch pauses protected calls until the header and the visible company match. Native FASTag balances, driver denial of the same route, and an ordinary 422 are in `CORRECTION_A1_NATIVE_VERIFICATION.md`. Screenshots: `docs/mobile-audit/evidence/a1-final/`.

- A-SEC-01 **VERIFIED**.
- A-SEC-02 and client A-SEC-06 stay **VERIFIED**.
- A-FUNC-05 **VERIFIED** (native switch plus failed-select test).
- A-OFF-03 device pending-row proof stays deferred to Phase 5.1. Offline writes stay disabled.
- Quality: `tsc` pass; `eslint --max-warnings 0` pass; Jest **8 suites / 70 passed**; Expo Doctor **20/20**; backend auth and driver tests **9 passed / 49 assertions** on `transportpro_testing`.
- `transportpro` was not wiped.
- **STOP.** Correction A2, Audit B, Phase 5.1, GPS, and new feature work were not started.

## Correction A1 native gate — complete, still at the human approval gate (27 November 2026)

Emulator verification of A1 only. Report: `CORRECTION_A1_NATIVE_VERIFICATION.md`. Screenshots: `docs/mobile-audit/evidence/a1-native/`. Setup: `ANDROID_EMULATOR_SETUP.md`.

- A-SEC-02 **VERIFIED** (revoked synthetic token → one expired screen → reauth).
- A-SEC-06 **VERIFIED** on device for statement and trip deep links (client).
- A-SEC-01 stays **FIX_IMPLEMENTED**. Vehicle and trip isolation passed. Distinctive FASTag statement figures and equal numeric ids were not exercised.
- `transportpro` was not wiped. Fixtures lived on `transportpro_testing`. PHPUnit `RefreshDatabase` later clears that test database.
- **STOP.** Correction A2, Audit B, Phase 5.1, and GPS were not started.

## Correction A1 — FIX_IMPLEMENTED, native gate recorded (27 November 2026)

Authorized batch only: A-SEC-01, A-SEC-02, A-FUNC-05, A-SEC-06, A-OFF-03 (quarantine reactivation), TEST-04.

- Application changes in `mobile/` only (plus audit/docs). No Super Admin, schema, or accounting policy changes.
- Working tree already had untracked `identityBoundary.ts` and dirty lockfiles; those were preserved and incorporated.
- Evidence: `docs/mobile-audit/CORRECTION_A1_IDENTITY_SECURITY.md`.
- Quality: `tsc` pass; `eslint --max-warnings 0` pass; `jest --ci` **62 passed / 7 suites**; `expo-doctor` **20/20**; backend `MobileAuthTest` 5/30 and `DriverPermissionsAndProfitTest` 4/19 on `transportpro_testing`.
- Native: emulator attached; Java missing; no A1 synthetic-account device run.
- **STOP.** Do not start Correction A2, Audit B, Phase 5.1 or Phase 6.

## Audit A — COMPLETE, at the human approval gate (27 November 2026)

Read-only audit of `mobile/` at `main` `424d8e1`. The working tree was clean at start. No application, backend or admin source changed during Audit A. No dependency was installed into the project. Nothing was committed, rebuilt or migrated. Audit B, Phase 5.1 and Phase 6 were not started.

### Starting state

- No earlier `docs/mobile-audit/` folder, Audit A checkpoint or Codex handoff existed.
- Reused: `docs/MOBILE_TEST_COVERAGE_AUDIT.md` (TEST-01 to TEST-05) and `docs/MOBILE_CORRECTION_ROADMAP.md`. The screen, functional, security and code-quality reports they cite are not in the repository and were not recreated.

### Checklist

| Step | Item | Status |
|---|---|---|
| 1 | Prompts, AGENTS.md, rules, progress, testing, fidelity, roadmap, encryption and offline docs | Done |
| 2 | Map routes, features, components, API, state, auth, i18n, theme, attachments, SQLite, sync | Done — `AUDIT_A_ARCHITECTURE.md` |
| 3 | Module trace, auth through FASTag and sync (45 modules) | Done — `MODULE_IMPLEMENTATION_MATRIX.md` |
| 4 | Navigation, authorization, driver restrictions, cache and attachment isolation | Done — A-SEC-01 to A-SEC-06; backend items listed for Audit D |
| 5 | SQLCipher, keys, migrations, repository wiring, sync, quarantine | Done — A-OFF-01 to A-OFF-03 |
| 6 | tsc, eslint, jest, expo-doctor; Java, SDK, ADB, AVD, dev build | Done — all four gates exit 0; no device, no AVD, Java 8 |
| 7 | Issue register, code quality, coverage, roadmap | Done |

### Outputs

`AUDIT_A_ARCHITECTURE.md`, `AUDIT_A_CODE_QUALITY.md`, `MODULE_IMPLEMENTATION_MATRIX.md`, `TEST_COVERAGE_MATRIX.md`, `MASTER_ISSUE_REGISTER.md`, `CORRECTION_ROADMAP.md`, `CORRECTION_A1_IDENTITY_SECURITY.md` (all in `docs/mobile-audit/`). Progress also in `docs/MOBILE_PROGRESS.md`.

### Issues

40 new at Audit A: **1 Critical, 11 High, 22 Medium, 6 Low**. Plus 5 carried-over High test issues (TEST-01 to TEST-05). A1 marked A-SEC-01/02/06, A-FUNC-05, TEST-04 and partial A-OFF-03 as FIX_IMPLEMENTED.

### Resume point

Next action requires human approval: accept Correction A1, then authorize **Correction A2** or Env / Audit B. Do not auto-start the next batch.
