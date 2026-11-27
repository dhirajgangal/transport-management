# Mobile test coverage matrix

Updated after Correction A1.2, 27 November 2026. Run: `npx jest --ci --watchman=false` from `mobile/`. Result: **9 suites, 72 tests passed**, 0 snapshots. No coverage percentage was measured. `npx tsc --noEmit`, `npx eslint . --max-warnings 0`, and `npx expo-doctor` (20/20) also passed.

**Classes:** logic (pure function), utility (formatting or path building), component (mounted React Native render), mocked integration (real module with a fake store or SQL executor / fetch), real API, native database, native E2E.

| Suite | Tests | Class | What it proves | What it does not prove |
|---|---:|---|---|---|
| `tests/foundation.test.ts` | 13 | logic, utility, mocked integration | Theme, locale, session decisions, token store, SQL no DELETE, error classification, INR | Real SecureStore / SQLite / device |
| `tests/masters.test.ts` | 8 | logic, utility | Locale parity, list paths, page meta, decimals, offline flag, driver strip helper, 403/422 | Master screens |
| `tests/operations.test.ts` | 10 | logic, utility | Transitions, loads, strip, quote, mileage, advances, idempotency pattern, cache names | TripDetail wiring of every helper |
| `tests/accounting.test.ts` | 8 | logic | Report string, allocation, EMI, wallet, closed flags, driver tab | Financial form bodies |
| `tests/sync.test.ts` | 5 | logic | Ordering, acks, cursor, conflicts, encryption refusal | Transport / SQLCipher |
| `tests/shell.test.ts` | 2 | logic | Tabs and modules per role | Deep-link guards |
| `tests/navigation.test.ts` | 2 | logic | Module screens are not declared with `href: null`; driver modules exclude parties, fuel, and accounts | A native tap. See `NATIVE_NAVIGATION_MATRIX.md` |
| `tests/identitySecurity.test.ts` | 21 | mocked integration on **production** `identityBoundary`, `createApiClient`, `appQueryClient`, `runAttachmentDownload`, quarantine SQL | User/company cache isolation for the same numeric id; delayed response after logout, switch, and mutation; stale 401 after a new login; 403/422 keep the session; paused work and a mismatched company header are refused; a late attachment download is not shared and its temp file is removed; company change cancels the download; pending rows are quarantined and restored without DELETE | Mounted screens (TEST-06); a real device download; encrypted SQLite |
| `.maestro/login.yaml` | 1 flow | native E2E (not executed) | — | Maestro is not installed |
| `tests/companySwitch.test.ts` | 3 | mocked integration on production `chooseCompany` | Header stays on the old company until selection succeeds; a failed select restores the original company; overlapping switches finish on the last company; a mutation during the switch does not reach the network | A forced membership failure injected on the emulator |
| Emulator A1.1 | FASTag, driver, 422 | native UI via adb + Expo Go 58.0.6 | Alpha ₹4,181.50, Beta ₹7,264.25, cross-tenant denial, driver denial after logout, validation 422 keeps the session | Delayed responses, a real attachment download, a pending SQLite row. See `CORRECTION_A1_NATIVE_VERIFICATION.md` |

## Totals by class

| Class | Tests |
|---|---:|
| Logic or utility | 46 (prior suites) |
| Mocked integration on production identity, attachment, and company-switch paths | 24 |
| Component (mounted) | 0 shipped (TEST-06) |
| Real API from the mobile app | 0 automated; emulator used the testing API |
| Native database | 0 |
| Native E2E executed | A1 gate, A1.1 FASTag, driver, and 422, plus A1.2 visible-control navigation. Not Maestro. Delayed responses and pending rows were not run on device. |

## A1 requirement mapping

| # | Scenario | Covered by |
|---|---|---|
| 1 | User A loads protected data, logs out, User B logs in | identitySecurity cache isolation |
| 2–3 | Company A→B with similar resource ids | identitySecurity |
| 4–6 | Old request / mutation after logout or switch | createApiClient + generation |
| 7–9 | Revoked 401, concurrent 401, stale 401 after new login | reportSessionExpired + client |
| 10–11 | 403 / 422 do not log out | identitySecurity |
| 12–13 | Unauthorized statement / driver | canReadStatement + cache clear |
| 14 | Failed detail reload hides stale data | screen `isError` gates (source); helper coverage |
| 15–16 | Pending SQLite preserved; attachment names | activateCompanyNamespaceSql + privateAttachmentCacheNames |

## Remaining gaps

Native, real-API and encrypted-database coverage stay with Audit C, Audit D and Phase 5.1 once A-ENV-01 (Java/dev-client) is resolved. Mounted component tests need a stable RN Testing Library setup before Correction gates require them.
