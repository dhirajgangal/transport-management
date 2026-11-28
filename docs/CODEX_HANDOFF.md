# TransportPro · Codex checkpoint

## 28 November 2026 · Transfer replay correction · human review

Fixes the A2.3 transfer blocker (ADR-055), the double posting after an app restart (ADR-056), and the discard race found in the final review (ADR-057). The journal key is the transfer's `client_uuid`. The mobile app saves each transfer before sending it and keeps an unconfirmed one until its owner resends it, finds it posted, or discards it. Discard cancels the key on the server, so a delayed request can never post. Receipts and pump payments are unchanged.

**Deploy order.** Migration `2026_11_28_120000_a2_transfer_client_uuid` and the backend first, then mobile. Do not ship the app against an older backend: every transfer would stay unconfirmed, each Send again would add a transfer row, and the app could neither check nor discard it. Do not roll the backend back once the app is out. App builds from before `1225c50` may omit `client_uuid` and be rejected.

**Executed.** Backend: full PHPUnit 307 passed, 1 skipped, 2,824 assertions on a throwaway `transportpro_testing` instance; Pint and PHPStan passed; the concurrency and cancellation race tests passed two further runs. Mobile: TypeScript, ESLint with zero warnings, Jest 386 tests in 14 suites, including rendered screen tests with replaced network and storage. Super Admin TypeScript passed. The final verification changed mobile only, so the backend runs were not repeated.

**Response handling.** The saved transfer is removed only when an answer proves it posted, was cancelled, or can never post. 401, 429, unconfirmed 409s and all other answers keep it, and `Retry-After` is honoured in full (ADR-056).

**Android emulator, cancellation round.** Expo Go on `Medium_Phone`, a new throwaway database, a local proxy that cut, held or delayed requests.

| Case | Result |
|---|---|
| Request held, Check status, Discard, then the request delivered | Delivery answered `409 transfer_cancelled`; nothing posted; a new transfer then posted once |
| Request held and delivered before Discard | Reported as already posted; one posting |
| Cancel reply lost, app restarted, Check status | Reported cancelled; nothing posted |
| Cancel reply lost, Send again | Refused as cancelled; nothing posted |
| Response lost, restart, Send again | One posting |
| Hindi and Gujarati not-found text, discard dialog and result | Displayed |

Final data: 3 transfers, 3 journals, 4 cancellations; no journal unbalanced or mismatched. No crash or JavaScript error lines in the device log.

**Android emulator, earlier rounds (before cancellation).** Restart and resend, force-stop while sending, company switch, logout and sign-in, revoked session, form checks, two identical transfers, and a normal party receipt passed; these were not repeated except restart and resend. An uncertain receipt was not exercised on the device. Owner, Staff and Driver screens were exercised earlier still and defects recorded in the [issue register](mobile-audit/MASTER_ISSUE_REGISTER.md).

**Final emulator verification.** `Medium_Phone`, Expo Go, a new throwaway MySQL on port 33995, test API on 8022, fault proxy on 8021. Ports 3306 and 8001 were not used. It found that a one-hour cap and a clock-change shortcut let requests go earlier than `Retry-After` allowed; both are removed.

| Case | Result |
|---|---|
| Success; lost reply or lost request, then restart, then Send again or Check status | One posting each; nothing sent on restart |
| 401 (revoked token) on first send, Send again, Check status, Discard | Session ended; record kept and restored after sign-in; same key posted once |
| 409: cancelled, key conflict with a posted transfer, unknown, unconfirmed | Cleared only on a proven outcome |
| `Retry-After`: seconds, HTTP date with a skewed server date, repeated header, cut-off body, across a restart | Every action refused until the wait ended |
| `Retry-After: 7200`, tried 62 minutes later (3,723 to 3,749 s) | Send again, Check status and Discard refused with the remaining time; one request ever sent |
| 500 after posting, HTML 200, empty 201, wrong amount, cut-off 201, 403, 404, real locked period | Record kept; later Send again posted once |
| 408, 503 with `Retry-After: 0`, 307, lost reply on a reused connection | Android redelivered the same POST (2 or 3 times) with one tap; one posting each |

Database: 17 transfers in the first company, 17 journals, 34 lines, none unbalanced or mismatched. 429, 503, 408, 307 and the bad replies were produced by the proxy; 401, 409 cancellation, key conflict and the locked period came from the API.

**Release blockers.** Receipt and pump-payment restart duplication and allocation defects (RB-1, RB-2 in the mobile issue register). Not started. TEST-06 stays open.

**Not verified.** No iOS or physical device, no development or release build, no 20-second timeout on the device, no second device, no upgrade from an older build, no device clock change on the emulator. The Hindi and Gujarati strings need human review. The development database was later migrated and queried (below). The retained `transportpro_testing` database on port 3306 was not migrated.

**Incident: development database migrated.** The instruction and the approved plan kept this migration off `transportpro`. The completion report then directed the owner to run `php artisan migrate` against it, and the owner ran it at 16:30:32 IST on 28 November (11:00:32 UTC).

- Changes: `payment_account_transfers` gained nullable `client_uuid` and unique key `payment_account_transfers_client_uuid_unique (company_id, client_uuid)`. `migrations` gained id 31, batch 2.
- Data: no business data was modified or deleted. Read-only counts show no companies, users, trips, payment accounts, journals or transfers. The binary log from the 14:49:11 server start through the review shows only those two `ALTER` statements and the one migration row.
- The empty shared-journal check on this database reflects an empty table. It says nothing about B-23 elsewhere.
- Owner decision, 28 November 2026: keep the column on `transportpro`. No rollback.
- `backend/.env.a1` points to the unmigrated port 3306 `transportpro_testing`, where transfers fail with this code. PHPUnit's default settings target the same database and would erase its retained records. Run tests against a separate instance.

**Retry rule.** Only deadlocks and unique-index collisions are retried. A lock wait timeout fails after one attempt.

**Open.** B-23 existing shared journals. Receipts and pump payments still lose their hold on restart, and their routes cannot replay. Remaining final-review findings are in the [issue register](mobile-audit/MASTER_ISSUE_REGISTER.md); ADR-056 and ADR-057 list the transfer limits. [Endpoint matrix](mobile-audit/MUTATION_ENDPOINT_MATRIX.md)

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
