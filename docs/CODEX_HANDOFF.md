# TransportPro · Codex checkpoint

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
