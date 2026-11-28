# TransportPro · Codex checkpoint

## 28 November 2026 · A2.3 human approval gate

A2.2 accepted. Mobile receipt, pump payment and transfer confirmations now use the shared guard and stable operation request. Explicit allocations remain on the create request. An ambiguous result blocks that type across form remounts for the current identity generation. The three forms remount on a kind change after native verification exposed stale field values. The partially filled form was stopped before submission. General record-selection issues remain with A3.

**Native evidence.** Expo Go, Medium_Phone emulator-5554, synthetic QA_LOGISTICS owner, API health confirmed transportpro_testing. Two confirmation taps per transaction. Starting ledger had two fixture opening journals, zero settlements and zero allocations. The before/after data below came from MySQL.

| Posting | Bank / cash before → after (₹) | Allocation and outstanding (₹) | Documents / allocations / journals added | Journal debit = credit |
|---|---|---|---|---|
| Party receipt #1 | 0 / 0 → 31 / 0 | 7 applied, 24 unallocated. Receivable #1 100 → 93 | 1 / 1 / 1 | #3, 31 |
| Pump payment #1 | 31 / 0 → 19 / 0 | 7 applied, 5 unallocated. Payable #1 100 → 93 | 1 / 1 / 1 | #4, 12 |
| Transfer #1 | 19 / 0 → 14 / 5 | Both outstanding balances stayed at 93 | 1 / 0 / 1 | #5, 5 |

The synthetic postings were retained in the testing database for review. TypeScript and ESLint passed. Full Jest passed 95 tests in 12 suites. Focused Laravel LedgersReceiptsPaymentsTest passed 13 tests and 112 assertions on a separate isolated transportpro_testing instance. Coverage includes repeated and changed keys, legitimate new submissions, cross-tenant targets and transactional rollback. No backend application code changed.

**Open blocker.** The transfer endpoint can create multiple transfer rows linked to the same journal, including for distinct legitimate operations with identical terms. Receipt and pump payment routes reject duplicate document UUIDs without replaying success. [Exact endpoint findings](mobile-audit/MUTATION_ENDPOINT_MATRIX.md). Android CSV upload and native compensation accrual remain open. Next action is human review.

## 28 November 2026 · A2.2 approval gate

A2.1 accepted. A2.2 adds UUIDv4 submission intents to the existing mobile trip, advance, diesel, expense and keyed accounting forms. JSON replay uses stable wire bytes. An ambiguous response preserves the key. Manual replay is restricted to matching content on supported endpoints within the retry window. Statement upload uses its multipart key contract and compares the selected name and bytes. The previous header on FASTag approval had no server consumer and was removed. Application restart has no automatic replay or durable operation recovery. [Endpoint matrix and reconciliation procedure](mobile-audit/MUTATION_ENDPOINT_MATRIX.md)

Changed mobile code includes operationIntent, operationRequest, useOperationRequest, the four operational forms, accounting EntryForm, guardedActions and the operations contract. Tests cover production submission functions, the SDK multipart encoder and Laravel multipart replay. No Laravel runtime change.

Executed mobile typecheck, ESLint with zero warnings and Jest (89 tests, 11 suites). Focused Laravel IdempotencyTest and Phase62BFastagReconciliationTest passed 13 tests and 105 assertions on isolated transportpro_testing. Repeated trip creation and repeated keyed CSV upload each produced one corresponding database row.

The prior CSV failure is reproducible in the installed Expo fetch encoder: its URI-only part raises Unsupported FormDataPart implementation before network delivery. The corrected part supplies the selected bytes. Encoder coverage passed. Successful Android CSV upload and native compensation accrual remain explicitly open. A2.3 requires human approval.

## 28 November 2026 · Correction A2.1 approval gate

Driver Security Preflight is approved. A2.1 applies a shared mobile mutation guard to FASTag suggestion and approval, compensation accrual, and FASTag statement import. It acquires a synchronous lock per action scope and identity generation, reports submitting and error states, and releases the lock on cancellation or failure. The statement picker rechecks the identity before uploading. Stale completions cannot change the screen or invalidate the current company's queries. Each explicit submission makes at most one attempt.

- **Jest:** `npm test -- --runInBand --watchman=false` passed 81 tests across 10 suites. Seven new tests exercise production action functions with injected request and picker results.
- **TypeScript and ESLint:** `npm run typecheck` and `npm run lint -- --max-warnings 0` passed.
- **Android:** Expo Go on Medium_Phone, QA owner, API health verified `transportpro_testing`. Rapid suggestion and approval taps on a synthetic matched toll produced one approved reconciliation link. The database showed no journal reference on the manual toll, no staged journal, and no approval journal. The fixture rows were removed. Rapid statement import taps opened one picker. The CSV upload returned a network error and the database contained zero imports for its exact hash before and after. Android compensation posting was outside the safe native verification. [Native captures](mobile-audit/evidence/a2-1/04-link-approved.png) · [Import error](mobile-audit/evidence/a2-1/02-upload-error.png)

A2.2–A2.7 still need coverage for the remaining financial forms, trip lifecycle and load actions, receipt and attachment reuse, picker and mutation error handling, durable intent identifiers and lost-response behavior, and Android reproduction of successful statement upload. These are remaining work items for the next approved scope. TEST-01 and TEST-06 remain open. Stop at the A2.1 approval gate.

**28 November 2026 · Driver Security Preflight · Human approval gate**

The owner approved driver authorship for trip expense reads, read-only diesel history, current authorization for writes, and zero operational records for logins without an active linked driver profile. These rules are implemented. A1.2 was accepted for progression. A-SEC-01 and A-SEC-02 retain their prior verified status.

## Changes ready for review

- Laravel driver policy, tenant middleware, read scopes, operations controllers, idempotent replay checks, and diesel and expense sync checks apply the approved rules. Positive owner and staff access passed the route regression.
- Mobile diesel and expense lists and details revalidate on focus and app resume, discard data when leaving the screen, and clear a prior payload when revalidation fails. Tests cover both denied refreshes.
- The role matrix, business rules, API contract, progress docs, and issue register record the final scope. [Verification log and Android captures](mobile-audit/DRIVER_DATA_SCOPE_VERIFICATION.md)

## Executed evidence

- Focused PHPUnit passed 28 tests and 241 assertions. Full PHPUnit passed 259 tests and 1,927 assertions, with one skipped test requiring five unavailable accounting reference workbooks. Both runs used a dedicated socket-only MySQL instance containing only `transportpro_testing`. The existing emulator database was preserved.
- Full Pint passed after fixing the QA seeder's formatting. Full PHPStan reported zero errors. OpenAPI 3.1 parsed and the checks reported 397 operation IDs, zero duplicates, and zero undeclared path parameters.
- Jest passed 74 tests across 9 suites. TypeScript and ESLint with zero warnings passed.
- Expo Go 58.0.6 on Medium_Phone used the existing QA API. The linked QA driver saw their own expense and historical diesel. Office expense detail was denied. On resume after link revocation, the open expense removed its amount and displayed permission denial. Returning to the diesel list after profile revocation refreshed its count from one to zero. Both unlinked lists returned zero. The temporary QA records were removed.

## Next authorized action

Human review of the Driver Security Preflight. A-SEC-07 is verified for this scope. TEST-06 remains open and operational offline writes remain disabled. Correction A2 awaits explicit authorization.
