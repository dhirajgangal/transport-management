# Mobile master issue register

> 3 December 2026: A-FUNC-01 and A-FUNC-02 are fixed in the working tree (see `MOBILE_PROGRESS.md`). The entries below record the original findings.

## 28 November 2026 · Final transfer verification

**Retry-After could be bypassed. Corrected and verified on `Medium_Phone`:** a one-hour cap and a clock-change shortcut allowed requests before the server permitted them.

**Mandatory release blockers (next batch; not started):**

| ID | Blocker |
|---|---|
| RB-1 | Party receipts and fuel pump payments are not restart-safe: a retry after an unconfirmed result can post again. |
| RB-2 | Allocation defects: a second equal receipt allocation reduces the receivable without a journal; pump allocation has no replay protection; negative or mixed-sign allocation amounts are accepted (details under "Transfer replay correction" below). |

RB-1 and RB-2 are found by code reading; reproduce them in tests first. Android's network layer was observed redelivering an identical POST with no user action, so each money mutation needs server-side replay protection.

**Non-critical, for later combined QA:**

| ID | Severity | Item |
|---|---|---|
| QA-T1 | Medium | The server's wait applies to the saved transfer only; other requests are not held back. |
| QA-T2 | Low | After an app restart, a device clock set forward can end a wait early. The server limits the request again. |
| QA-T3 | Low | The monotonic timer may not advance while the device sleeps, so a wait can last longer than asked until the app restarts. |
| QA-T4 | Low | A very long `Retry-After` blocks that transfer, and new transfers for the same user and company, until it ends. There is no override. |
| QA-T5 | Low | A wait is lost if it cannot be saved and the app then closes, or if the reply arrives after a company switch or sign-out. Obsolete HTTP date formats are ignored. |
| QA-T6 | Low | Android redelivers requests (408, 503 with `Retry-After: 0`, redirect, lost reply on a reused connection). Transfers stay single; the app cannot switch this off in Expo Go. |
| QA-T7 | Low | If the server held different terms under a saved UUID, the app could not clear the record. No way to produce this through the app is known. |

## 28 November 2026 · Saved-transfer response handling and screen tests

**Final-review M1 corrected:** a saved transfer is no longer dropped on 401, 409 or 429, and is removed only on a proven outcome (ADR-056). **M3 corrected:** screen tests cover the transfer form and saved-transfer card. Fields are now cleared after a successful resend. Verified on the emulator in the final round above.

## 28 November 2026 · Transfer cancellation and final review

**Discard could not stop a delayed transfer. Corrected (ADR-057); verified on `Medium_Phone`.**

Open from the final review of the transfer work:

- Android secure storage can delete an unreadable entry and report it as absent, and a failed disk write is not reported.
- Builds from before `1225c50` may omit `client_uuid`; there is no minimum-version check.
- The discard dialog's dismiss button reads "Cancel" (and its Hindi and Gujarati equivalents) while the dialog is about cancelling the transfer.
- An open form shows active buttons during a first send; record removal does not compare keys; an unreadable record is removed after one confirmation.

## 28 November 2026 · Emulator findings and restart-safe transfers

**Transfer re-entry after restart posted twice. Corrected (ADR-056) and verified on `Medium_Phone` against a throwaway database.**

Observed on the emulator and still open:

- Transfer account rows have no From or To labels, and the confirmation shows only amount and date (A-UI-01, A-FIN-05).
- Payment account statement shows only a title and Back; journal entries show only an id and status, with no detail (A-FUNC-10). The journal list subtitle is the idempotency-key confirmation text.
- Logout confirmation says the device is offline when it is online.
- Driver expense Save on an empty form shows its message off screen.
- Status bar icons are white on light screens after sign-in from the dark login screen.
- The API-unavailable banner is drawn under the status bar.
- Empty company: the transfer form has no accounts and no explanation.
- Wrong-password message stays in English on a Gujarati screen.
- Developer wording on Trips, an unlabelled record count, and a truncated company name on the dashboard.
- The saved-transfer card formats its send time with the runtime default locale.

## 28 November 2026 · Transfer replay correction

A-FIN-03 / TEST-01 remain partial. The A2.3 transfer defect is corrected in code and tests; native verification is pending and existing shared journals are B-23. Still open, found by code reading and not yet reproduced in tests:

- Receipt and pump payment retries do not return the original success; without `client_uuid` every retry posts again.
- Receipt `/allocate` keys its journal on receipt, receivable and amount, so a second equal allocation reduces the receivable without a journal.
- Pump `/allocate` has no replay protection.
- Pump payment create and allocate accept negative allocation amounts; receipt create appears to accept mixed positive and negative rows.

## 28 November 2026 · A2.3

A-FIN-03 / TEST-01 remain partial. Guarded mobile double confirmation produced one receipt, payment and transfer each with balanced journals. Laravel transfer replay remains unsafe: two distinct documents can share one journal even when two legitimate same-terms transfers carry different client keys. Receipt and payment create routes have document uniqueness without response replay. Ambiguous mobile submissions block further submissions of that type for the identity generation. Native CSV upload and compensation accrual remain open. [Contract and rollback evidence](MUTATION_ENDPOINT_MATRIX.md)

## 28 November 2026 · A2.2

A-FIN-03 and TEST-01 remain partial. Stable UUIDv4 keys, explicit replay, changed-payload handling, identity isolation and expiry checks now cover the mobile paths listed in the [endpoint matrix](MUTATION_ENDPOINT_MATRIX.md). A-SEC-05 is addressed for operation keys. Device identification is outside this correction. A-FUNC-04 CSV transport cause reproduced with Expo's encoder and corrected in the mobile action. Successful native CSV upload and compensation accrual remain open. A-FUNC-06 attachment reuse remains open.

## A2.1 Shared Mutation Guard · 28 November 2026

**A-FIN-03 · PARTIAL · At approval gate.** FASTag suggestion and approval, compensation accrual, and statement import now share synchronous in-flight locking and identity checks. Android and MySQL verified one approved synthetic FASTag link and no journal. Focused tests verify one request per overlapping submission, lock release, and stale callback suppression. TEST-01 remains open for lost responses and server idempotency. A-FUNC-04 improved for the statement picker. Remaining financial forms and trip lifecycle paths, attachment reuse, and A-SEC-05 identifiers remain open. [Handoff and results](../CODEX_HANDOFF.md)

## Driver Security Preflight · 28 November 2026

**A-SEC-07 · High · VERIFIED.** Driver reads enforce expense authorship, diesel assignment history, and an active linked profile. Driver writes require current authorization. Android confirmed the stale expense amount disappeared on resume after profile revocation. Human approval pending. [Verification](DRIVER_DATA_SCOPE_VERIFICATION.md)

Audit A, 27 November 2026. Read-only source audit of `mobile/` at `main` `424d8e1`. Correction A1 applied 27 November 2026 (identity / session / statement guards). See `CORRECTION_A1_IDENTITY_SECURITY.md`.

**Evidence labels.** *Confirmed* means the defect is visible in source and needs no runtime assumption. *Suspected* means source makes it likely, but runtime or backend behavior must confirm it. Audit A had no device; Correction A1 recorded an attached emulator without Java (A-ENV-01 still blocks native VERIFIED).

**Correction statuses.** OPEN (unchanged) · FIX_IMPLEMENTED (code + automated tests; native/device proof missing) · VERIFIED · CLOSED.

**Severity.** Critical: cross-identity data exposure or wrong financial effect without user error. High: blocks a core workflow, risks a wrong or duplicate financial or operational write, or misstates a reported phase. Medium: wrong or confusing behavior with a workaround, or a maintainability problem that blocks correction. Low: copy, cosmetic, or dead code.

Earlier IDs `TEST-01` to `TEST-05` from `docs/MOBILE_TEST_COVERAGE_AUDIT.md` are kept and listed at the end.

## Summary

| ID | Sev | Area | Title | Evidence | Correction |
|---|---|---|---|---|---|
| A-SEC-01 | Critical | Session / cache | Query cache is never cleared or partitioned on logout, user change or company switch | Confirmed | **VERIFIED** (A1.1). Native FASTag balances, driver denial, and query-key isolation. |
| A-SEC-02 | High | Session | No global handling of 401 during normal use; screens hide the error | Confirmed | **VERIFIED** (A1 emulator revoke) |
| A-SEC-03 | Medium | Config | Production HTTPS assertion exists but is never called | Confirmed |
| A-SEC-04 | Medium | Driver scope | Driver may open driver and vehicle master lists; master strip is shallow | Suspected (backend decides) |
| A-SEC-05 | Medium | Identity | Device UUID and idempotency key fall back to time-based strings | Suspected (Hermes runtime) |
| A-SEC-06 | Medium | Driver scope | Statement, diesel and expense detail screens have no client permission or role guard | Confirmed (client); backend unverified | **VERIFIED** on emulator for statement and trip deep links. Server negatives still Audit D. |
| A-FIN-01 | High | FASTag recharge | Recharge posts to route wallet while an editable wallet field is shown | Confirmed |
| A-FIN-02 | High | Financial entry | Financial targets are typed raw record IDs | Confirmed |
| A-FIN-03 | High | Financial entry | Duplicate-submission gaps: approve, accrue, import, account creation | Confirmed |
| A-FIN-04 | High | Cash credit interest | Settlement mode is inferred from whether a payment-account chip is selected | Confirmed |
| A-FIN-05 | Medium | Financial entry | Confirmation shows only amount and date | Confirmed |
| A-FIN-06 | Medium | Trip advance / FASTag | Hardcoded `payment_mode: 'cash'`, `funding_source: 'wallet'`, `provider_name: 'Manual'` | Confirmed |
| A-FUNC-01 | High | Trip loads | Additional load body has no party | Confirmed (matches TEST-05) |
| A-FUNC-02 | High | Diesel / expense / settlement / compensation | Trip and load chosen by typing numeric IDs | Confirmed |
| A-FUNC-03 | Medium | Masters | Mutations fail silently; FASTag row is a button without a handler | Confirmed |
| A-FUNC-04 | Medium | Trip / documents | Unhandled promise rejections: mileage preview, share, file picker, logout, company choice | Confirmed |
| A-FUNC-05 | Medium | Company context | No in-app company switch; choose-company failure leaves inconsistent state | Confirmed | **VERIFIED** (A1.1). Native company switch plus a failed-select test. |
| A-FUNC-06 | Medium | Attachments | Receipt uploaded before entry without idempotency; retry duplicates attachments | Confirmed |
| A-FUNC-07 | Medium | Masters | Edit cannot clear a field | Confirmed |
| A-FUNC-08 | Medium | Masters | Records without a show route are found by scanning up to 10 list pages | Confirmed |
| A-FUNC-09 | Medium | Trip detail | Assign can send id 0; edit and add-load shown without role check | Confirmed / suspected |
| A-FUNC-10 | Medium | Accounts lists | Statement shows no transaction rows; lists load one page only | Confirmed |
| A-FUNC-11 | Low | Settlement | Request per keystroke on typed trip ID | Confirmed |
| A-FUNC-12 | Medium | Driver trips | Driver list and detail use owner routes, not `/driver/trips` | Suspected |
| A-OFF-01 | High | SQLCipher | Encryption gate is `PRAGMA cipher_version` only; no key is applied or managed | Confirmed |
| A-OFF-02 | High | Sync | No sync networking exists; protocol is pure functions only | Confirmed |
| A-OFF-03 | Medium | SQLite | Plaintext file created at launch; migration not transactional; quarantine lifecycle gaps | Confirmed | Partial A1 (reactivate only) |
| A-ARCH-01 | Medium | Structure | Large multi-purpose components | Confirmed |
| A-ARCH-02 | Medium | Design system | Shared primitives duplicated inline with hardcoded colors | Confirmed |
| A-ARCH-03 | Medium | Contract | Generated OpenAPI types unused; responses are untyped records | Confirmed |
| A-ARCH-04 | Medium | Stack | Prescribed form, motion, icon and loader stack largely absent | Confirmed |
| A-ARCH-05 | Low | Routes | Business logic in route files | Confirmed |
| A-I18N-01 | Medium | Localization | Raw API codes rendered as text | Confirmed |
| A-I18N-02 | Low | Copy | Wrong translation keys reused for unrelated messages | Confirmed |
| A-UI-01 | Medium | Forms | Free-text dates and unbounded chip lists instead of pickers | Confirmed |
| A-UI-02 | Low | Dates | Business timezone hardcoded to `Asia/Kolkata` | Confirmed |
| A-CQ-01 | Low | Dead code | Unused screens and helpers | Confirmed |
| A-CQ-02 | Low | Types | Unsafe casts and unchecked response casts | Confirmed |
| A-TEST-01 | High | Tests | All 46 tests are logic or utility; rule helpers tested but not wired | Confirmed | Improved by A1.2 (72 tests). Mounted RN component suite still blocked (TEST-06). |
| A-ENV-01 | High | Android | No buildable Android environment | Confirmed | Emulator attached; Java/JAVA_HOME still missing |
| A-NAV-01 | High | Navigation | Hidden tabs with `href: null` return to Home, and the profile logout bar covered lower rows | Confirmed | **FIXED, pending approval** (A1.2). Native taps in `NATIVE_NAVIGATION_MATRIX.md`. |

Counts (Audit A baseline): **1 Critical, 11 High, 22 Medium, 6 Low** plus TEST-01–TEST-06. After A1.1: A-SEC-01 is **VERIFIED**. After A1.2: A-NAV-01 is fixed on the emulator and awaits approval. It is not CLOSED. Correction A2.1 is at its approval gate.

## Issue details

### A-NAV-01 — High — Hidden tabs return to Home

- **Status after A1.2:** **FIXED, pending approval.** Tapping Drivers, Diesel, Expenses, Parties, Fuel pumps, Partners, Vehicle types, Expense categories, Locations, Routes, Materials, Document expiry, and Finance no longer leaves the user on Home. Evidence: `CORRECTION_A1_2_NAVIGATION.md` and `NATIVE_NAVIGATION_MATRIX.md`.
- **Where:** `mobile/app/(app)/_layout.tsx` had `href: null` on those tabs. Expo Router then replaced the focused hidden tab with Home. The profile logout bar in `AppScreen` also covered the lower rows.
- **Fix:** The screens stay declared with no `href`. The custom tab bar still shows only `tabsForRole`. The scroll view reserves the measured footer height. Owner finance explains that it is not in this version. Drivers still have no accounts tab, and the finance route shows permission denied.

### A-SEC-01 — Critical — Query cache never cleared or partitioned

- **Status after A1.1:** **VERIFIED**. Owner Alpha statement showed ₹4,181.50. Logout, then the Alpha driver on the same route, showed "Permission not available" and no balance. Beta showed ₹7,264.25 only. Opening Alpha's account id while Beta was active showed denial and no amount. Switch back restored ₹4,181.50. Screenshots: `docs/mobile-audit/evidence/a1-final/`.
- **Equal numeric ids:** `fastag_accounts.id` is a global primary key, so two companies cannot share it. The production `tenantKey` test keeps company A and company B data for the same id 7 apart, and `transitionIdentity` removes both. The emulator check was the real cross-tenant id, which the API answered with 404 and no balance.
- **Where (Audit A):** `mobile/app/_layout.tsx` module-level `QueryClient`; session store never cleared queries.
- **A1 fix:** Shared `appQueryClient`; `transitionIdentity` removes tenant queries and aborts in-flight requests; `tenantKey(userId, companyId, …)` on authenticated queries; generation guard in `api/client.ts` rejects delayed responses. A1.1 also pauses protected calls until the company header and the visible company match, and rejects a private download that finishes for an old identity.

### A-SEC-02 — High — No global 401 handling during use

- **Status after native gate:** **VERIFIED** on the emulator. A synthetic driver token was deleted on `transportpro_testing`. The next refresh showed one "Session ended" screen and no protected rows. Sign-in again restored the driver home. Jest still covers concurrent and stale 401s.

### A-SEC-03 — Medium — HTTPS assertion unused

- **Where:** `mobile/src/config/env.ts:21-25` defines `assertSecureProductionUrl`; nothing calls it.
- **Expected:** A production build with an `http://` base URL fails fast.
- **Fix:** Call it at runtime creation in `api/runtime.ts`. **Acceptance:** Unit test with `production` plus `http://` throws. **Depends on:** release profiles (Phase 9).

### A-SEC-04 — Medium — Driver master access and shallow strip (suspected)

- **Where:** `mobile/src/features/masters/contract.ts:36` lets drivers open `vehicles`, `drivers`, `fuel-pumps`. Masters use the shallow `stripDriverRestricted` (`masterApi.ts:18,41`), while trips use the deep `stripDriverTree` (`operationsApi.ts:23`).
- **Expected:** Drivers see only their assigned vehicle and own profile, and nested objects are also stripped.
- **Actual:** The client relies entirely on backend scoping for the driver list and nested fields.
- **Fix:** Confirm backend scope (Audit D). Remove `drivers` from the driver allowlist unless own-profile scope is proven. Use the deep strip everywhere.
- **Acceptance:** A driver login lists only its own driver row and assigned vehicle; nested restricted keys are absent.

### A-SEC-05 — Medium — Time-based identifier fallbacks (suspected)

- **Where:** `mobile/src/security/deviceIdentity.ts:8`, `features/operations/contract.ts:67-70`, `api/client.ts:170-175`.
- **Actual:** If `crypto.randomUUID` is absent on the Hermes runtime, the device ID becomes `device-<ms>` and idempotency keys fail `uuidPattern`, so `client_uuid` is silently omitted (`contract.ts:72-74`).
- **Fix:** Use `expo-crypto` `randomUUID`. **Acceptance:** On device, generated keys match the UUID pattern and `client_uuid` is sent. **Verify:** Native run (Audit C).

### A-SEC-06 — Medium — Detail screens without client guard

- **Status after native gate:** **VERIFIED** for the client deep link. A driver opening the FASTag statement route and `/trips/5` saw "Permission not available" and no figures, and stayed signed in. Backend policy negatives remain Audit D.

### A-FIN-01 — High — FASTag recharge target mismatch

- **Where:** `mobile/src/features/accounting/EntryForm.tsx:121` posts to `` `/accounting/fastag-accounts/${accountId}/recharges` ``. Line 225 shows an editable `targetId` field for `recharge`, initialized from `accountId` (line 66). Toll uses `targetId` (line 196).
- **Expected:** The wallet shown is the wallet posted.
- **Actual:** Editing the field changes nothing for recharge. Without a route param, the path becomes `/fastag-accounts/undefined/recharges`.
- **Fix:** One bound wallet selection, by name, read-only when opened from a statement. **Acceptance:** Recharge on wallet B changes only B's statement; no `undefined` path is possible. **Verify:** Mocked request capture, then Audit D.

### A-FIN-02 — High — Raw record IDs for financial targets

- **Where:** `EntryForm.tsx:225` (`accounts.targetId`, "Record id") for EMI loan, salary entry, cash-credit facility, wallet, aggregate, refund and toll. Lines 230-231 take receivable or payable IDs as typed numbers. `fastag-reconciliation.tsx:41` takes a staged row ID. `EntryForm.tsx:240` and `settlement.tsx:41` take typed trip IDs.
- **Expected:** Users select the business entity by name and see its balance before posting.
- **Actual:** A typo posts to another valid record in the same company.
- **Fix:** Entity pickers backed by list endpoints; show the selected entity in the confirmation. **Acceptance:** No financial form accepts a free-typed ID. **Depends on:** list endpoints exist for all targets (check `FRONTEND_API_GAP_BACKLOG.md`).

### A-FIN-03 — High — Duplicate-submission gaps

- **Where:**
  - FASTag approve and suggest have no in-flight guard; approve makes a new idempotency key on every tap (`fastag-reconciliation.tsx:42-44,83-88`).
  - Accrue has no guard and no key (`EntryForm.tsx:245-253`).
  - Statement import has no guard (`fastag-imports.tsx:37,61`).
  - Loan, cash-credit facility and FASTag account creation send no idempotency key (`EntryForm.tsx:102,105,117`).
  - The trip lifecycle and add-load calls send no key (`TripDetail.tsx:140-182`).
- **Expected:** Workspace rule: idempotency keys for financial or operational writes that may be retried.
- **Fix:** One mutation hook that disables during flight and keeps one key per intended operation. Reset the key when the payload changes. **Acceptance:** Double tap and a lost response produce one server record (TEST-01 scenario).

### A-FIN-04 — High — Interest settlement inferred from UI state

- **Where:** `EntryForm.tsx:155`, `settlement_mode: paymentAccountId ? 'pay_cash' : 'charge_to_facility'`. The payment-account chips (line 226) have no label explaining the effect.
- **Expected:** The user explicitly chooses "pay now" or "charge to facility"; these have different journal effects.
- **Fix:** An explicit, labelled choice; the payment account is required only for pay now. **Acceptance:** Both modes post the documented journals in Audit D. **Depends on:** B-19 unchanged.

### A-FIN-05 — Medium — Weak financial confirmation

- **Where:** `EntryForm.tsx:272-281`, body `` `${amount} ${date}` ``.
- **Fix:** Show the operation, entity name, account, amount (formatted) and date. **Acceptance:** Confirmation lists all five for every financial kind.

### A-FIN-06 — Medium — Hidden hardcoded financial values

- **Where:** `TripDetail.tsx:195` (`payment_mode: 'cash'` for advances), `EntryForm.tsx:166` (`funding_source: 'wallet'`), `:117` (`provider_name: 'Manual'`).
- **Fix:** Make these visible choices or documented fixed values in the UI. Confirm allowed values against OpenAPI. **Acceptance:** A bank-paid advance can be recorded as such, if the contract allows it.

### A-FUNC-01 — High — Additional load without party

- **Where:** `TripDetail.tsx:163-182`. The body has sequence, origin, destination, empty flag and optional freight, but no `party_id`.
- **Evidence:** The earlier probe in `docs/MOBILE_TEST_COVERAGE_AUDIT.md` reproduced a 422 `party_required` on recognizing such a load.
- **Fix:** A party picker per load, plus material and weight where the contract supports them. **Acceptance:** A four-load trip with two parties recognizes each load against its own party (TEST-05).

### A-FUNC-02 — High — Typed trip and load IDs

- **Where:** `ExpenseScreens.tsx:151` (trip), `:160` (load); `EntryForm.tsx:235,240` (trip for toll, aggregate, compensation); `settlement.tsx:41`.
- **Expected:** A driver records a parked expense against the current trip in a few taps.
- **Fix:** Prefill from the trip context, or pick from the active or assigned trips list and the trip's loads. **Acceptance:** A driver adds an expense from trip detail without typing any ID.

### A-FUNC-03 — Medium — Silent mutation failures in masters

- **Where:** `MasterDetail.tsx:47-60` (archive, restore), `:220-233` (assign, unassign), `:304-310` (create login), `:442-454` (upload) have no error output. `:264` is a pressable FASTag row with no `onPress`. `:133` restore uses the archive confirmation text. Restore is offered regardless of status (`:121`). Unassign has no confirmation (`:254`).
- **Fix:** Shared mutation feedback, and a disabled or unavailable style for the FASTag row. **Acceptance:** Each failure shows the server message and keeps the session.

### A-FUNC-04 — Medium — Unhandled promise rejections

- **Where:** Mileage preview has no `catch` and no offline check (`TripDetail.tsx:320-325`). `sharePrivateAttachment` has no catch (`DieselScreens.tsx:225`, `ExpenseScreens.tsx:202`). The picker has no catch (`MasterDetail.tsx:470`, `DieselScreens.tsx:183`, `ExpenseScreens.tsx:162`). `signOut().then` has no catch (`ProfileScreen.tsx:64`). `chooseCompany(...).then` has no catch (`CompanySelectScreen.tsx:35-38`).
- **Fix:** Catch and show `ErrorState` or a notice. **Acceptance:** Offline mileage preview and failed download show a message; no red-box warning in a development build.

### A-FUNC-05 — Medium — Company switching

- **Status after A1.1:** **VERIFIED**. Native switch Alpha → Beta → Alpha changed the FASTag balance with the company. `tests/companySwitch.test.ts` keeps the previous company and header when selection throws, and serializes two overlapping switches. Protected mutations are refused while the switch is in progress.

### A-FUNC-06 — Medium — Attachment upload ordering

- **Where:** `DieselScreens.tsx:127-135`, `ExpenseScreens.tsx:113-121`. `/attachments` is posted without an idempotency key before the entry; a failed entry and a retry upload again.
- **Fix:** Reuse the uploaded attachment ID across retries of the same intent, or use the contract's attach-after-create flow. **Acceptance:** Entry failure, then retry, leaves one attachment.

### A-FUNC-07 — Medium — Master edit cannot clear a field

- **Where:** `MasterForm.tsx:143` sends `compactPayload(values)`; `masters/contract.ts:112-121` drops empty strings, so PATCH never clears notes, expiry dates or model.
- **Fix:** In edit mode, send `null` for fields the user cleared (where the contract allows it). **Acceptance:** Clearing insurance expiry removes it from detail after save.

### A-FUNC-08 — Medium — List scan for show-less masters

- **Where:** `masterApi.ts:44-55`. Kinds with `hasShow: false` are listed at `catalog.ts:270,295,325,354,381` (vehicle types, expense categories, locations, routes, materials).
- **Actual:** Up to 10 sequential list requests to open one record. Records beyond page 10 show the error state.
- **Fix:** Pass the row from the list into detail or edit, or request a show route via `MOBILE_API_BLOCKERS.md`. **Acceptance:** One request to open any record.

### A-FUNC-09 — Medium — Trip detail actions

- **Where:**
  - Assign posts `Number('')`, which is 0, when nothing is selected (`TripDetail.tsx:143`).
  - Edit is shown on `manage` without loading state (`:245-247`).
  - The add-load form shows for every role on editable trips (`:286-305`) and posts to the owner route `/trips/{id}/loads` (`:174`). Whether drivers may post there is backend-dependent (suspected).
  - Start and complete send empty odometer strings without client validation (`:152`).
- **Fix:** Validate selections; role-specific load form per ADR-033. **Acceptance:** Assign is disabled until both are chosen; a driver add-load succeeds or is hidden per backend policy.

### A-FUNC-10 — Medium — Account lists and statements

- **Where:** `StatementScreen.tsx:38-53` renders balance, opening or closing only, with no transaction rows. `RecordList.tsx:44-49` loads one page (`accountingApi.ts:9-12`); journals are capped at `per_page=50` (`journals.tsx:14`). Row titles fall back to `#id` for journals and receipts (`RecordList.tsx:73`).
- **Fix:** Paged lists with type-specific rows (number, date, party, amount, status). **Acceptance:** A wallet with 60 transactions shows all rows by paging.

### A-FUNC-11 — Low — Settlement request per keystroke

- **Where:** `settlement.tsx:27-31`. The key is the raw typed text, with no debounce and no company.
- **Fix:** Folds into A-FUNC-02 (pick a trip).

### A-FUNC-12 — Medium — Driver uses owner trip routes (suspected)

- **Where:** `operations/contract.ts:57-65` and `operationsApi.ts:30-35` always call `/trips`, while `backend/routes/api.php:304-305` provides `/driver/trips` and `/driver/trips/{trip}`.
- **Fix:** Use the driver routes for the driver role if the contract designates them. **Acceptance:** Audit C confirms the driver list is the assigned set via the designated route.

### A-OFF-01 — High — Encryption gate insufficient

- **Where:** `database/client.ts:31-33` opens `transportpro.db` with no key. `:37-44` and `sync/encryption.ts:2-4` treat any `cipher_version` string as verified. There is no `PRAGMA key`, no key generation and no SecureStore key in `src/`. `app.json:38` has the `expo-sqlite` plugin without SQLCipher configuration.
- **Expected:** Prompt Phase 5.1: "Verify SQLCipher availability AND key application before schema access … A cipher version alone is insufficient."
- **Actual:** On a SQLCipher-linked build, an unkeyed plaintext database would pass the gate, and `enqueuePending` would store rows in plaintext. In Expo Go the gate currently refuses, so ADR-054 holds today.
- **Fix:** Phase 5.1 scope. Use a random key in SecureStore and apply `PRAGMA key` before any schema access. Verify with a keyed reopen and wrong-key rejection. Migrate the existing plaintext file. **Acceptance:** Phase 5.1 native evidence. **Depends on:** A-ENV-01.

### A-OFF-02 — High — No sync networking

- **Where:** No file in `app/` or `src/` calls `/sync/*`, sends `X-Sync-Device-Id`, stores a cursor or registers a device. `orderForPush`, `applyAcknowledgements` and `nextCursorAfterCommit` are called only by `tests/sync.test.ts`. `enqueuePending` (`database/repository.ts:18-34`) has no caller.
- **Expected:** `docs/MOBILE_PROGRESS.md` says "Phase 5 implements protocol 1.0 ordering, acknowledgements, cursor commit, conflict review".
- **Actual:** Phase 5 is protocol helper logic plus a disabled status screen. That is *partial*, not implemented.
- **Fix:** Correct the status wording now; deliver the wiring in Phase 5.1. **Acceptance:** Phase 5.1 airplane-mode evidence.

### A-OFF-03 — Medium — SQLite lifecycle

- **Where:**
  - The plaintext file is opened and migrated at app start, before login (`app/_layout.tsx:53`).
  - Migration V1 and its version insert are not in a transaction (`migrate.ts:18-23`; `withTransaction` is used only by tests).
  - Logout quarantines only the current company (`sessionStore.ts:160-167`).
  - Login never calls `activateCompany`, so rows quarantined at logout are not restored on the same user's next login (`sessionStore.ts:35-61`).
  - `closeAppDatabase` is unused.
- **Fix:** Phase 5.1 design; record the quarantine lifecycle in `MOBILE_OFFLINE_ARCHITECTURE.md`. **Acceptance:** Logout, then re-login as the same user, shows the same pending rows; another user never sees them.

### A-ARCH-01 — Medium — Large components

- **Where:** `MasterDetail.tsx` (534 lines, 8 inner components), `TripDetail.tsx` (432 lines: lifecycle, loads, history, mileage, quote, advances, report), `EntryForm.tsx` (299 lines, 18 kinds in one form with a chain of `kind ===` conditions), `OwnerDashboard.tsx` (312).
- **Fix:** Split by section or operation behind shared hooks. This is part of the roadmap's bounded refactor. **Acceptance:** Each financial kind has its own typed form; no file exceeds about 250 lines.

### A-ARCH-02 — Medium — Duplicated primitives

- **Where:** Inline header, back button and tile in `MasterList.tsx:89-99`, `MasterForm.tsx:96-108` and `MasterDetail.tsx:93-104`. Local `Action`, `ChoiceRow` and `tile` (`MasterDetail.tsx:498-534`) duplicate `AppButton` and `ChoiceChips`. Hardcoded `#FFFFFF` and other colors appear in `MasterDetail` (6), `MasterForm` (4), `MasterList` (4) and `OwnerDashboard` (4) instead of `colors.onPrimary`.
- **Fix:** Reuse `AppHeader`, `AppButton` and `ChoiceChips`; add a back-header component. **Acceptance:** No hex color literals outside `theme/tokens.ts`.

### A-ARCH-03 — Medium — Contract types unused

- **Where:** Only `MobileLoginRequest` is imported from `packages/api-contract/schema` (`api/client.ts:1,6`). `client.ts:121` casts `record.data` to `T` unchecked. Feature code reads `Record<string, unknown>` through `textOf`, so renamed fields fail silently as blanks.
- **Fix:** Use generated response types per endpoint, or a Zod parse at the feature API boundary. **Acceptance:** A renamed field fails typecheck or a parse test.

### A-ARCH-04 — Medium — Prescribed stack not used

- **Where:** React Hook Form and Zod are used only in `LoginScreen.tsx`. There is no Lottie, Reanimated, Lucide or haptics dependency (`package.json`). There are no Lottie JSON files in `mobile/assets`. `LoadingState.tsx:12` is an `ActivityIndicator`. `KeyboardAvoidingView` exists only in `AppScreen.tsx:25`, with behavior `undefined` on Android. Most forms are plain `ScrollView`s.
- **Fix:** Adopt form validation in the refactored forms; Lottie loaders and motion in Correction B. Install packages via `npx expo install` only after approval. **Acceptance:** Forms validate before submit; loaders match the kit.

### A-ARCH-05 — Low — Logic in route files

- **Where:** `app/(app)/accounts/fastag-reconciliation.tsx` (95 lines with API calls), `fastag-imports.tsx` (68), `settlement.tsx` (53), `masters/expirations.tsx` (69).
- **Fix:** Move to `src/features/accounting`. **Acceptance:** Route files only import and render.

### A-I18N-01 — Medium — Raw API codes as text

- **Where:**
  - Report totals as `key: value` (`TripDetail.tsx:399-401`).
  - Status history codes (`:309`).
  - `measurement_method` and `calculation_status` (`:426-427`).
  - Payment mode (`DieselScreens.tsx:71,223`).
  - Document types (`MasterDetail.tsx:459,468`; `expirations.tsx:59`).
  - Vehicle status (`MasterDetail.tsx:174`).
  - Compensation type (`:290`).
  - Share type (`:407`).
  - Classification, account type and status (`RecordList.tsx:74-76`).
  - Unit `L` (`DieselScreens.tsx:69,220`).
- **Fix:** Translation maps per enum. **Acceptance:** In Gujarati, no English enum code is visible on these screens.

### A-I18N-02 — Low — Misused copy keys

- **Where:**
  - Logout confirmation uses `offline.banner` ("You are offline…") (`ProfileScreen.tsx:60`).
  - The journals subtitle is `accounts.confirmBody`, an idempotency sentence (`journals.tsx:16`).
  - Reconciliation approve success uses `accounts.accrued` (`fastag-reconciliation.tsx:89`).
  - Success notices render in error color (`fastag-reconciliation.tsx:40`, `EntryForm.tsx:219`).
  - The offline banner promises that pending entries stay, while ADR-054 refuses all pending entries.
- **Fix:** Dedicated keys in all three languages.

### A-UI-01 — Medium — Pickers

- **Where:** Dates are free text with a `YYYY-MM-DD` hint across trip, diesel, expense, advance, master, partnership and accounting forms. All vehicles, drivers, parties (up to 500 from `SupportingMasterController.php:379`) and pumps render as chip walls (`TripForm.tsx:162`, `DieselScreens.tsx:173-175`, `EntryForm.tsx:220-226`) with no search and no field labels on several chip rows.
- **Fix:** Shared date and searchable select components (Correction B). **Acceptance:** Audit B screenshots on a small phone.

### A-UI-02 — Low — Hardcoded timezone

- **Where:** `OwnerDashboard.tsx:36-40`, `utils/money.ts:44-48` use `Asia/Kolkata`, while `active.company.timezone` is available (`api/types.ts:23`).
- **Fix:** Use the company timezone, defaulting to Asia/Kolkata.

### A-CQ-01 — Low — Dead code

- **Where:** `ModuleScreen.tsx` (unused), `homeSegment` (`roles.ts:73-84`), `assertSecureProductionUrl`, `closeAppDatabase`, `enqueuePending`. Also helpers exercised only by tests: `emiBreakdownPending`, `walletEffect`, `explicitAllocation`, `driverMaySee`, `mileageCardsStaySeparate`, `advanceIsCashMovement`, `sharedCostCountedOnce`, `privateAttachmentCacheNames`. `stripDriverRestricted(row, 'owner')` is a no-op (`MasterDetail.tsx:376`). `ExpenseDetail` hardcodes "counted once" instead of using `sharedCostCountedOnce` (`ExpenseScreens.tsx:201`).
- **Fix:** Wire or delete each item during the related correction. See A-TEST-01.

### A-CQ-02 — Low — Unsafe casts

- **Where:** `as unknown as ClassifiedError` (`MasterDetail.tsx:292,354,420`); `error as ClassifiedError` on any thrown value (`LoginScreen.tsx:49`, `MasterForm.tsx:64,91`); unchecked `as T` (`client.ts:121`). `FormData` `as unknown as Blob` (`privateFile.ts:34`, `fastag-imports.tsx:59`) is the usual React Native idiom and acceptable.
- **Fix:** Use `readClassified` consistently.

### A-TEST-01 — High — Test suite does not cover screens

- **Where:** `mobile/tests/*.test.ts`: 46 tests, all pure logic or utility, with an in-memory store and a recording SQL double. There are no `@testing-library/react-native` renders, although the package is installed (`package.json:40`). Eight rule helpers asserted by tests are not called by any screen (A-CQ-01). For example, `sharedCostCountedOnce` is tested, but the expense screen prints "counted once" unconditionally.
- **Expected:** Correction gates need mounted-screen tests for permissions, financial forms and identity transitions.
- **Fix:** Add component tests for each corrected issue; delete or wire the orphan helpers. **Acceptance:** Every Critical and High correction has at least one mounted test that fails before the fix.

### A-ENV-01 — High — No buildable Android environment

- **Evidence (27 Nov 2026):**
  - `java -version` reports 1.8.0_351; `JAVA_HOME`, `ANDROID_HOME` and `ANDROID_SDK_ROOT` are unset.
  - SDK at `%LOCALAPPDATA%\Android\Sdk`: platform android-36, build-tools 35.0.0 and 36.0.0, system image `android-36/google_apis_playstore/x86_64`.
  - `emulator -list-avds` is empty; `adb devices -l` is empty; `adb` and `maestro` are not on PATH.
  - There is no `eas.json`, no `expo-dev-client` and no `android/` folder.
- **Impact:** No native screenshots (Audit B), no device journeys (Audit C), no SQLCipher build (Phase 5.1).
- **Fix (needs approval; not done in Audit A):** Install a JDK version supported by Expo SDK 58 (verify in the versioned Expo docs), set `JAVA_HOME` and `ANDROID_HOME`, create an AVD from the installed image, add `expo-dev-client` and a development profile. **Acceptance:** `adb devices` lists the emulator and Expo Go or a dev build launches the login screen.

## Carried over from the previous audit

| ID | Severity | Status after Audit A |
|---|---|---|
| TEST-01 | High | Still open for ambiguous server outcomes and lost responses. A2.1 now covers overlapping submissions and failure recovery for representative production actions in `tests/mutationGuard.test.ts`. Related to A-FIN-03. |
| TEST-02 | High | Still open. `.maestro/login.yaml` is the only native flow (5 lines). Blocked by A-ENV-01. |
| TEST-03 | High | Still open. Related to A-OFF-01 and A-OFF-02. |
| TEST-04 | High | **VERIFIED** with A-SEC-01. Native FASTag figures and driver denial of the same route. |
| TEST-06 | High | Open. Jest cannot mount React Native screens: `useSyncExternalStore` / maximum update depth with React 19.3.0, RN 0.88.1, Jest 30.5.2, jest-expo 58.0.16, Testing Library 14.1.0. No package change is proposed. 28 November: the transfer form and saved-transfer card now mount in Jest; application-wide component testing remains open. |
| TEST-05 | High | Still open. Root cause identified as A-FUNC-01. |

## Items for Audit D (backend verification, not mobile defects)

- Driver scope of `GET /drivers`, `GET /vehicles`, `GET /trips` versus `/driver/trips`, and `POST /trips/{id}/loads` for drivers (A-SEC-04, A-FUNC-09, A-FUNC-12).
- Driver visibility of the compensation quote amount (`TripDetail.tsx:332-361`). `ROLE_MATRIX.md:82` allows own trip entries; the quote response fields need confirmation.
- Driver visibility of diesel amounts in lists and detail (`DieselScreens.tsx:70,222`).
- Idempotency behavior when the same key is reused with a changed payload.
