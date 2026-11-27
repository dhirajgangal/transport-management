# Mobile test coverage matrix

Audit A, 27 November 2026. Run: `npx jest --ci` from `mobile/`. Result: 6 suites, 46 tests passed, 0 snapshots. No coverage percentage was measured. Earlier detail and the backend probes are in `docs/MOBILE_TEST_COVERAGE_AUDIT.md`.

**Classes:** logic (pure function), utility (formatting or path building), component (mounted React Native render), mocked integration (real module with a fake store or SQL executor), real API, native database, native E2E.

| Suite | Tests | Class | What it proves | What it does not prove |
|---|---:|---|---|---|
| `tests/foundation.test.ts` | 13 | logic, utility, mocked integration (memory store, recording SQL double) | Theme resolution, locale strings, session decisions, token store contract, SQL text has no DELETE, error classification, INR formatting | Real SecureStore, SQLite, `/me` responses, mounted session transitions (TEST-04) |
| `tests/masters.test.ts` | 8 | logic, utility | Locale key parity, list paths, page meta, decimal strings, 100.00 shares, offline refusal flag, driver strip helper, 403/422 classification | Any master screen, upload, download, archive or edit behavior (A-FUNC-03, A-FUNC-07) |
| `tests/operations.test.ts` | 10 | logic, utility | Transition table, assignment pairing, total reading, load ordering, driver strip, quote body, mileage separation, advance classification, idempotency pattern, cache names | That `TripDetail` uses these helpers; three of them are not called by any screen (A-TEST-01); the load party gap (A-FUNC-01) |
| `tests/accounting.test.ts` | 8 | logic | Report string, unallocated counts, allocation decision, pending EMI, wallet effects, closed flags, driver tab | Any request body, the recharge target (A-FIN-01), duplicate submission (TEST-01) |
| `tests/sync.test.ts` | 5 | logic | Ordering, acknowledgement mapping, cursor gating, review-only financial conflicts, encryption refusal | Any transport, encrypted database or persistence (A-OFF-01, A-OFF-02, TEST-03) |
| `tests/shell.test.ts` | 2 | logic | Tabs and modules per role | Router access by path, screen guards |
| `.maestro/login.yaml` | 1 flow | native E2E (not executed) | — | Not runnable: no device or Maestro (A-ENV-01) |

## Totals by class

| Class | Tests |
|---|---:|
| Logic or utility | 46 (some foundation tests use mocked integration doubles) |
| Component | 0 |
| Real API from the mobile app | 0 |
| Native database | 0 |
| Native E2E executed | 0 |

## Helpers tested but not used by any screen

`emiBreakdownPending`, `walletEffect`, `explicitAllocation`, `driverMaySee`, `mileageCardsStaySeparate`, `advanceIsCashMovement`, `sharedCostCountedOnce`, `privateAttachmentCacheNames`. Passing tests for these say nothing about app behavior.

## Minimum coverage to add with corrections

Each Critical and High correction needs at least one mounted test that fails before the fix:

1. Identity transition: two users and two companies, with a cached detail screen (A-SEC-01).
2. 401 during a mutation goes to the expired screen once (A-SEC-02).
3. Recharge request path equals the selected wallet (A-FIN-01).
4. Double tap and lost response give one request key and one server effect (A-FIN-03, TEST-01).
5. Interest mode is explicit (A-FIN-04).
6. Load body includes the party (A-FUNC-01).
7. Expense from trip detail needs no typed ID (A-FUNC-02).

Native, real-API and encrypted-database coverage stays with Audit C, Audit D and Phase 5.1 once A-ENV-01 is resolved.
