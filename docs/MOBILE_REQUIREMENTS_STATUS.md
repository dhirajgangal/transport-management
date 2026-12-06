# TransportPro — Mobile requirements vs implementation status

First assessed 3 December 2026 and updated the same day after the master-data and trips batches; section 5 records the runs. Percentages are estimates from the stated method, not measurements.

> **Update 3 December:** all fixes below are in the working tree only (not committed, not deployed). Functionality and Android percentages were recalculated on 4 December after the SaaS, registration and support batch; backend and design percentages were not.

## 1. Headline

| Measure | Estimate | Method (out of 176 screens) |
|---|---:|---|
| Backend API readiness | **51%** | `mobile-screen-readiness.json`: 20 ready + half of 141 partial; 15 blocked. "Partial" often means not re-audited, so this is likely low |
| Mobile functionality | **89%** | 151 complete + half of 11 partial or unverified |
| UI design applied | **24%** | half of 86 complete or partial screens. **Approved visual match: 0%** (no baseline) |
| Android verification | **89%** | 151 complete + half of 10 partial. One emulator, synthetic data; Expo Go, plus an Android debug development build for offline sync |
| iOS, physical phone, release build | **0%** | never run |

> **Remaining-features batch, 4 December:** the seven missing screens are closed (six built, `stop-update` moved to blocked), eight unverified screens were exercised on the emulator and M22-FM-07 moved to partial. Evidence: `docs/mobile-audit/evidence/completion-batch/`. The V2.2 screens have no design PNG; `route-stops` is a list, not the V2.1 timeline, and no visual match is approved.

> **Partial-screen batch 1, 4 December:** party credit (due dates, overdue, partial payment, dated statement), driver stop arrival and delivery evidence (ADR-065), year view and monthly trend, and full-tank mileage were run through normal navigation on one emulator with synthetic data. Evidence: `docs/mobile-audit/evidence/partial-batch-1/`. `route-stops`, `stop-update`, `mileage-report`, M22-FM-05 and M22-FM-07 moved to complete (functional only; no visual match). Section 8 lists what each remaining partial screen lacks.

> **Batch 2, vehicles, drivers and masters, 4 December:** run through normal navigation on one emulator with synthetic data and the isolated API: vehicle and driver edit, archive and restore; assign and unassign; vehicle and driver documents from the camera, with a retry after a lost connection saved once; driver login creation; vehicle group membership; party, pump, partner, location, route, material, vehicle-type and expense-category create, edit and archive; team invite, acceptance, role change and removal; an office-managed trip for a driver without a login, recorded under the office user; salary advances (₹15,000 salary less ₹5,000 = ₹10,000 payable, ADR-066); party ledger search and Excel/PDF export. Evidence: `docs/mobile-audit/evidence/partial-batch-2/`. Restore for other masters was added in Batch 3. Completion is functional only; no visual match.

> **Batch 3, trips, expenses and driver accounting, 4 December:** run on one emulator with synthetic data and the isolated API: archive filter and restore (party, vehicle group, expense category, location); invitation decline; load add and delete; office stop edit and delete; trip assign; office diesel entry with a camera bill; expense with a custom name; pump credit due date (15-day terms) and part allocation; receivables search; statement date filter and load-more; two salary withdrawals and two partial salary payments; driver ledger filter, month balances and Excel export; party ledger load-more and filtered Excel export. Restore of the other five master types and the driver ledger carry-forward across months are covered by API tests only. Not opened: PDF content. Fixed: driver ledger month cards did not show; salary advance had no statement label. Evidence: `docs/mobile-audit/evidence/partial-batch-3/`. Functional only; no visual match.

> **Batch 4, accounting, loans and FASTag, 4 December:** run on one emulator with synthetic data and the isolated API: garage and other-expense shortcuts; party ledger posting order; FASTag wallet create, edit, close, reopen, vehicle mapping, provider balance with a camera photo (no journal posted), recharge, toll, refund; salaried driver type, monthly rate and daily allowance; salary advance set-off and October-to-December carry-forward; Cash Credit account creation; cash account creation and transfer. Excel and PDF contents were read for party, pump, driver, payment account and FASTag statements. Not repeated on device: loan creation and EMI, CSV/XLSX import and reconciliation (earlier batches). Fixed: same-day ledger lines sorted by reference text; an open statement did not refresh after an entry. Evidence: `docs/mobile-audit/evidence/partial-batch-4/`. Functional only; no visual match.

> **Batch 5, reports and partner accounting, 4 December:** run on one emulator with synthetic data and the isolated API: payment-account ledger choices by type; investment record and new detail screen; capital contribution and withdrawal with a vehicle (journal balanced); group distribution scheme with two partners (60.5% / 39.5%), activation and preview of ₹1,00,000.01 with no journal; monthly closing review and preview with no journal; trip and vehicle report filters. Excel or PDF contents were read for distribution run, capital statement, partners, investments, profit sharing, trips, vehicles, trial balance, profit and loss and balance sheet. FASTag type translation is covered by a test only. `capital-allocation` and `partner-paid` moved to blocked, which lowers the functionality figure without removing anything. Evidence: `docs/mobile-audit/evidence/partial-batch-5/`. Functional only; no visual match.

> **Batch 6, SaaS, support and settings, 4 December:** run on one emulator with synthetic data and the isolated API: company registration, two-step onboarding, trial start from the app, one-vehicle plan limit refusal, expired trial with locked write and renewal request, manual (synthetic) paid activation with a paid invoice, support ticket with platform reply, notification and tenant reply, invitation of an existing login and acceptance, ledger creation and one-time classification (77 journals unchanged), device list and remote sign-out, owner, office and driver access, Hindi dark (driver) and Gujarati light (owner). The platform side was driven by a script, not the web console. Fixed: scheduled expiry never ran; driver settings and subscription offered actions the server refuses. Evidence: `docs/mobile-audit/evidence/partial-batch-6/`. Functional only: V2.1 SaaS and profile layouts differ (app uses cards and one subscription screen); no visual match.

> **Batch 7, offline and GPS, 4 December:** Android development build, one emulator, synthetic data, isolated API. Offline: new trip, diesel on that trip, expense with a camera receipt, restart while offline, reconnect with a dropped reply; one record each. A diesel entry with a camera receipt attached after waiting for the photo; entries saved before it was ready had none, so Save is now held while it is read. Added fleet mileage date filters and fuel movement filters; the vehicle estimated totals were never requested and now are. Location refusal, consent withdrawal and company switch ended sharing and the foreground service. Tank readings were not re-entered. Counts unchanged: what is left on the tracking screens waits for a map provider, consent text and retention. Evidence: `docs/mobile-audit/evidence/partial-batch-7/`.

> **Batch 8, final partial screens, 4 December:** added trip search (API 0.23.31, drivers search own trips only), driver type, licence and language rows on the driver profile, and the three first-run introduction pages. Every photo form now shows Save busy while the photo is read; observed on the Android development build with a temporary delay, then removed. Run on one emulator with synthetic data: those additions, and the freight calculator (25 × 1150 = ₹28,750, not saved). The other screens moved to complete were compared with their light design and the code, relying on earlier recorded runs; they were not all reopened. Known differences: success is a toast, not a full-screen card; expense categories are shortcuts on one form; trip lists offer all statuses. Complete 151, partial 10, unverified 1, blocked 14. Functional only; no visual match. Evidence: `docs/mobile-audit/evidence/partial-batch-8/`. Decisions: `docs/PENDING_BUSINESS_DECISIONS.md`.

> **Offline batch, 4 December:** Android debug development build with SQLCipher built and verified on one emulator (see section 13). iOS and release builds are still not built.

The app is **not release ready**: GPS uses a drawn map and draft consent text, money forms still need work, and several modules are not started.

## 2. Screen classification

Universe: 147 V2.1 screens + 29 new V2.2 specifications = 176 (14 updated V2.2 specifications are merged into their base screens).

- **COMPLETE**: works on the Android emulator with no recorded functional gap. It does *not* mean visually approved.
- **PARTIAL**: exists, has some device evidence, has known gaps.
- **UNVERIFIED**: exists in source, the screen or its action has no recorded device proof.
- **MISSING**: no mobile screen.
- **BLOCKED**: waits for a client decision, provider or Phase 5.1.

The classification is this assessment's judgement from the 29 November reference map, UI-07 to UI-10 records and route list. It was not re-checked screen by screen in the app. The 29 V2.2 screens have no design PNG and are the least certain.

| Module | Screens | Complete | Partial | Unverified | Missing | Blocked |
|---|---:|---:|---:|---:|---:|---:|
| 1. Authentication, dashboard, company switching | 17 | 12 | 4 | 1 | 0 | 0 |
| 2. Vehicles, drivers, assignments, documents | 10 | 10 | 0 | 0 | 0 | 0 |
| 3. Parties, pumps, partners, masters, team | 10 | 9 | 1 | 0 | 0 | 0 |
| 4. Trips, round trips, freight, advances | 23 | 21 | 0 | 0 | 0 | 2 |
| 5. Diesel, expenses, driver settlements | 16 | 16 | 0 | 0 | 0 | 0 |
| 6. Accounting, ledgers, receipts, payments, transfers | 14 | 14 | 0 | 0 | 0 | 0 |
| 7. Loans, EMI, Cash Credit | 7 | 7 | 0 | 0 | 0 | 0 |
| 8. FASTag and statement reconciliation | 15 | 13 | 0 | 0 | 0 | 2 |
| 9. Driver salary and allowances | 7 | 6 | 0 | 0 | 0 | 1 |
| 10. Partner capital and distribution | 14 | 10 | 0 | 0 | 0 | 4 |
| 11. Reports and monthly closing | 8 | 6 | 0 | 0 | 0 | 2 |
| 12. GPS, tracking, mileage | 15 | 11 | 4 | 0 | 0 | 0 |
| 13. Offline storage and synchronization | 2 | 2 | 0 | 0 | 0 | 0 |
| 14. Subscriptions, entitlements, support | 13 | 10 | 0 | 0 | 0 | 3 |
| 15. Notifications, settings, profile | 5 | 4 | 1 | 0 | 0 | 0 |
| **Total** | **176** | **151** | **10** | **1** | **0** | **14** |

## 3. Modules

Original requirements come from `02_React_Native_Mobile_Cursor_Prompt.md`, `REQUIREMENTS.md` and the V2.2 inventory. "Design" is never an approved visual match for any module. "Android" means emulator only; iOS is untested everywhere. "Func." = (complete + half of partial and unverified) / screens.

### 1. Authentication, dashboard, company switching — func. 85%
- **Required:** onboarding, login, password reset, membership selection, role-guarded home, session expiry.
- **Done:** login, session, company select and switch, role homes, registration, two-step onboarding, forgot and reset password screens.
- **Missing:** email/SMS delivery of reset codes (blocked), a completed reset on the device; recognized income and preliminary profit stay unavailable.
- **Design:** the new screens were not compared with reference PNGs.

### 2. Vehicles, drivers, assignments, documents — func. 100%
- **Done (3 December):** create, edit (stored fields can be cleared, A-FUNC-07), assign, document upload, archive; vehicle groups and adding vehicles to a group; fuller vehicle and driver fields; searchable named selectors; format validation.
- **Emulator verified (synthetic data, isolated API):** vehicle create, edit and clear, assign, upload, archive; driver create, edit, archive; group create and add vehicle.
- **Batch 2 (4 December):** unassign, restore, driver document upload, driver login creation and upload retry run on the emulator. Fixed: creating a vehicle with a driver returned a server error; document upload now offers the camera.
- **Added 3 December (trips batch):** archived filter for vehicles and drivers with restore; ending a group membership keeps its history; a driver can read only their own driver profile (API test). Archive filters, restore and group end are not verified on the device.

### 3. Parties, fuel pumps, partners, masters, team — func. 95%
- **Done (3 December):** any number of partners per vehicle; team screen and member invite (owner only); A-FUNC-03 file-picker failures shown; A-FUNC-06 uploads are replay-safe.
- **Emulator verified:** three-partner save, partner create, party mobile validation, member invite. Staff and driver invite refused (isolated API).
- **Batch 2 (4 December):** edit and archive of party, pump, partner and supporting masters, pump rate, invite, acceptance, role change and removal run on the emulator. Fixed: the team list did not refresh after adding a member. Not run in that batch: declining an invitation.
- **Batch 3 (4 December):** invitation decline run. Archived filter and restore for every master (ADR-067); a restore is refused when a live record holds the same name or code.
- **Added 3 December (trips batch):** member list, role change and access removal (owner only, last owner protected); an existing login must accept an invitation first. Member list seen on the emulator; role change, removal and accept/decline are covered by API tests only.
- **Deferred:** custom permissions (V2.1 invite design shows a selector); predefined roles only.

### 4. Trips, round trips, freight, advances — func. 91%
- **Required:** one parent round trip with many loads and parties, stops, freight bases, lifecycle, advances, verification.
- **Done:** party, material, places, dates and freight basis per load; server freight calculator; load edit and delete; stops; searchable selectors; cash and online advances with totals by mode; assign, start, complete, verify; shared expenses counted once.
- **Emulator verified (synthetic, isolated API):** four loads, two parties, two materials; quantity and distance freight; load edit; one stop; cash and online advance; start, complete, verify; freight ₹53,000, expenses ₹28,200, contribution ₹24,800. One expense was entered on screen, three through the API.
- **Not verified on device:** driver's load form, Hindi. Load delete, office stop edit and delete and the assign sheet ran in Batch 3.
- **Gaps:** no expense approval screen (module 5); separate freight, advance-summary and route-stop design screens are not built.
- **4 December:** drivers record arrival, completion and delivery photos on their own trip in progress (ADR-065); verified on device. Design `route-stops` is a timeline; the app uses cards.
- **Blockers:** DR-A05/A06, B-12 and ADR-033: freight recognition and related accounting stay blocked.

### 5. Diesel, expenses, driver settlements — func. 100%
- **Required:** diesel with odometer and bill, repeated expense categories, camera, approval, settlement and reimbursement.
- **Done:** expense approval and rejection; pending, approved and rejected totals; only approved expenses settle; advance posting, unused return, settlement posting, reimbursement; diesel verification; odometer history and entry.
- **Done 3 December (loans batch):** receipt camera capture (`expo-image-picker`); several partial returns, also after posting; settlement reversal.
- **Partial/missing:** expenses cannot be added or changed after posting without reversing. A reversal is refused once reimbursement is paid.
- **Backend:** ready (migration `2026_12_03_100000_trip_expense_approval` must be applied). **Android:** driver claims, approve/reject, advance posting, settlement, reimbursement, diesel save and verify, odometer, two returns before and one after posting, reversal, camera photo uploaded with an expense. Diesel camera upload run in Batch 3. Expense category is required; a custom name and description are optional. **Design:** applied, not approved.

### 6. Accounting, ledgers, receipts, payments, transfers — func. 100% of screens
- **Party credit (4 December):** credit days are set per party with no default; overdue and undated amounts, due dates, days late, brought-forward balance and receipt from the ledger. Verified: ₹5,000 opening due 31 October, ₹2,000 receipt allocated, ₹3,000 overdue 34 days.
- **Freight does not yet become a receivable from the app** (DR-A05/A06). Only opening balances do, so 30-day due dates on new freight are not usable until the recognition rule is approved.
- **Required:** party and pump ledgers, receipts, payments, allocation, transfers, statements, ageing, opening balance, reversal.
- **Done:** opening balances, partial receipt and pump payment, later allocation, unallocated list, receipt and pump-payment reversal (originals kept), ageing, date/search/paging, brought-forward balance, Excel/PDF statement export, restart-safe resend. Evidence in `docs/mobile-audit/evidence/ledger-batch/`.
- **Batch 3:** pump due date and allocation, statement date filter, load-more and filtered party export run. Party and pump ledger exports follow the on-screen search.
- **Batch 4:** party and pump ledgers order same-day lines by posting sequence on screen and in exports.
- **Android:** emulator, synthetic data. **Design:** no approved visual match; the new screens have no baseline.

### 7. Loans, EMI, Cash Credit — func. 100%
- **Required:** loan, EMI with principal and interest, CC drawdown, repayment, interest, statement.
- **Done:** loan creation with reference, EMI amount, rate and instalments; loan detail with outstanding principal and history; disbursement; EMI with split or pending, split added later; CC detail, drawdown, principal repayment, interest (paid or added to facility), statement. Money entries are saved on the phone before sending.
- **Partial:** CC account creation not run on the emulator today. No instalment schedule screen, loan reversal or CC reversal.
- **Android:** loan created, disbursed, EMI ₹10,000 split, EMI pending then split; drawdown with dropped reply, app restart, resend, one posting; repayment and interest. **Design:** existing components, not approved. **Profit:** only interest is expensed (server test). **Blockers:** B-15, B-19.

### 8. FASTag and reconciliation — func. 87%
- **Required:** wallets, vehicle mapping, recharge, toll, refund; CSV/XLSX import with mapping, preview and validation; matching, allocation, differences; wallet balance and vehicle-wise tolls. A recharge is not an expense; an actual toll deduction is.
- **Done:** wallet detail with vehicle mapping and balance check; refund and aggregate entry from a wallet; column mapping, preview, dry-run check, import; suggest, record toll expense once, allocate to a trip or day entry, confirm difference, reject; tolls by vehicle (new report route). Wallet, toll, refund and aggregate entries are saved on the phone before sending (also loan and Cash Credit creation). Server refuses duplicate files and rows, double matching, over-allocation and non-toll posting.
- **Batch 4:** wallet edit/close, provider balance with photo evidence and online toll record exist (the earlier "no API" note was out of date).
- **Blocked:** toll reversal (B-FASTAG-04); adjusting a difference (B-FASTAG-05); live bank sync.
- **Android:** synthetic CSV (6 rows, 1 repeat) imported: 5 staged; one match approved without a new expense, one toll recorded once, a ₹80 difference confirmed, over-allocation refused, same file refused again; balance ₹2,565 as expected. Aggregate toll with a dropped reply survived restart and posted once. Second run: wallet creation, recharge, toll and recharge refunds, trip-total toll and an XLSX import (2 rows, 1 repeat refused); loan, Cash Credit and aggregate resends each kept one record. Fixed there: recharge refund raised the wallet balance and the app sent no payment account for it; wallet confirmation omitted type and opening balance. Hindi and Gujarati dark, English light. Evidence `mobile-audit/evidence/fastag-batch/`.
- **Blockers:** B-FASTAG-01 to 05.

### 9. Driver salary and allowances — func. 86%
- **Required:** 900 / 1400 configurable rates, inclusive days, accrual, payment, history, driver's own view.
- **Done:** rates, quote, one trip pay per trip, accrual, payment, salary history, monthly salary accrual and payment, driver's own read-only view.
- **Batch 3:** separate driver salary ledger with date and type filters, monthly balances with carry-forward and Excel/PDF export. Salary-advance reversal stays blocked.
- **Backend:** ready; payments replay on retry. **Android:** daily-rate trip pay (3 days × ₹1,400) recorded, accrued, paid, seen by the driver. Salaried: ₹15,000 monthly salary accrued and paid; 3 days × ₹900 trip allowance recorded, accrued and paid. Salary rate and driver setup were made through the API. **Blockers:** none for driver visibility (decided, ADR-071). The design-only earnings figure (`compensation`) is deferred, not a mandatory release requirement; it stays counted as blocked. Accounting dependencies are separate and unresolved.

### 10. Partner capital and distribution — func. 71%
- **Required:** capital ledger, contributions, withdrawals, acquisitions, schemes, preview, loss handling.
- **Done:** capital and current accounts with statements and exports; current opening balance and payment; investment records; vehicle or group schemes with stages, multiple partners, effective dates and versions; saved previews with export; partner, investment and profit-sharing reports.
- **Batch 5:** investment detail screen; capital contribution and withdrawal with vehicle and group scheme run on device.
- **Gaps:** current-account credit and debit entries not offered (no approved rule).
- **Blocked:** capitalization, capital allocation, partner-paid expense, loss settlement, distribution posting.
- **Android:** `docs/mobile-audit/evidence/partner-batch/`. **Blockers:** B-03, B-08, B-13, B-14, B-16.

### 11. Reports and monthly closing — func. 75%
- **Required:** trip, vehicle, group, company, annual, cash flow, exports, closing, Excel import.
- **Done:** reports hub and report views with filters, charts and Excel/PDF export; money not tagged to a vehicle shown apart with the company total counted once; non-trip expenses; monthly review with calculated figures and no finalization.
- **Gaps:** posted trip costs from settlements and driver pay carry no vehicle, so they show as untagged; no approved visual match.
- **Blockers:** B-01, B-02, B-04, B-17, B-18. Final closing, revenue recognition and distribution posting stay blocked.

### 12. GPS, live tracking, mileage — func. 87%
- **Required:** consent-based tracking, maps, history, tank readings, mileage reports and warnings.
- **Done:** consent, foreground and background tracking, encrypted queue, stop rules, route history, tank readings with photo, fuel transfer and drain, per-vehicle mileage settings, trip mileage preview and record, vehicle and driver reports, low-mileage warnings.
- **GPS distance:** excludes poor accuracy, impossible speed, bad timestamps, jumps, long gaps and small noise (`config/gps.php`, technical limits). Odometer distance is separate.
- **Android:** consent withdrawal and company switch while sharing verified on one emulator with synthetic positions. The switch left the server session open until fixed here.
- **4 December:** year view with monthly trend; full-tank selection run on device (200 km ÷ 40 L = 5.000 km/L; year 300 km ÷ 120 L = 2.500).
- **Partial:** the map is a drawing; consent text is a draft.
- **Blockers:** B-GPS-01 to 03, B-MILE-01/02.

### 13. Offline storage and synchronization — func. 100% of screens
- **Seen on the Android emulator:** SQLCipher; offline diesel, expense with receipt, trip creation, load, start, completion and odometer; restart; reconnect; no duplicates; conflict, "Send again" and delete; offline "New trip" form; route from a failed list to offline entry; company isolation.
- **Not done:** iOS and release builds. Offline diesel on a trip created on the phone ran in Batch 7.
- Evidence: `docs/mobile-audit/evidence/offline-batch/`, `.../gps-batch/`.

### 14. Subscriptions, entitlements, support — func. 77%
- **Done:** plans, free trial, status, days left, usage and limits, invoice list, locked and limit states, renewal and plan requests through support, tenant tickets with replies and history.
- **Batch 6:** trial/plan ending state on the subscription screen (last 7 days); paid active plan and invoice seen. Support has no separate screen IDs in this inventory.
- **Blockers:** B-SaaS-01 to 05; live payment gateway. **Design:** not compared with reference PNGs.

### 15. Notifications, settings, profile (languages and themes below) — func. 90%
- **Done:** settings, profile, logout, language, theme, in-app notifications.
- **Done 4 December:** locked-period screen and password change; signed-in devices.
- **Missing:** push, privacy page.

### Languages (cross-cutting, not counted in screen totals except `language`)
- English, Hindi, Gujarati selectable and persisted. Accounting and some master screens show raw or English values (A-I18N-01, V-13). Native-speaker review not done. UI-11 is complete and approved (3 December).

### Themes and design fidelity (cross-cutting)
- Light, dark, system work. UI-10 approved 2 December: 45 owner and 11 driver screens reviewed by eye, contrast faults fixed. **No screen is a visual PASS and no baseline exists.** Remaining: faint borders, white Android date dialog in Expo Go, old accounting forms.

## 4. Unresolved financial and security items

| Priority | ID | Item | Evidence today |
|---|---|---|---|
| Fixed 3 Dec | RB-1 | Receipt and pump payment retry could post twice | Tests; Android: dropped reply, restart, one posting |
| Fixed 3 Dec | RB-2 | Allocation without journal, no replay protection, negative amounts, allocation journals left after reversal | Reproduced then passing in tests. Data already posted is not checked or repaired |
| Fixed 3 Dec | S-01 | Driver read (and could add fuel readings to) another driver's trip | Test; isolated API 403 |
| Fixed 3 Dec | A-FIN-01 | Recharge ignored the wallet field | Named wallet picker; Android posted to the selected wallet |
| Fixed 3 Dec | A-FIN-02 | Money forms accepted typed record IDs | Named searchable pickers |
| Fixed 3 Dec | A-FIN-03 / TEST-01 | Account creation and recharge now keyed; concurrent tests added. EMI, drawdown, repayment, interest, disbursement, settlement and salary payments are saved on the phone and resolved by key (3 December) | Tests; Android: dropped drawdown reply, restart, one posting |
| Fixed 3 Dec | A-FIN-04 | Interest settlement mode inferred | The user chooses it; Android confirmation shows it |
| Fixed 3 Dec | A-FUNC-01 | Load has no party | Four-load, two-party trip run on the emulator |
| Fixed 3 Dec | A-FUNC-02 | Trip and load typed as IDs | Named pickers in expense, entry and settlement screens |
| High | A-OFF-01/02 | Encryption gate insufficient; no sync transport | Register |
| High (data) | B-23 | Older transfers may share one journal | Needs query and accountant per database |
| Open incident | 28 November | Development database was reached by a test server; integrity unverified | `BLOCKERS.md`; do not access until the owner decides |
| Fixed 3 Dec | A-FIN-05/06 | Weak confirmation, hidden values | Confirmation lists names, account, amount, date; advance mode and provider are chosen; aggregate toll shows wallet funding |
| Medium | A-SEC-03/04/05 | HTTPS check unused, driver master scope, fallback IDs | Register (A-SEC-05 addressed for operation keys only) |
| High (quality) | TEST-02/03/06 | No real end-to-end or sync tests; component testing limited | Register |

## 5. Git status, tests, active task

**Git:** branch `main`, HEAD `4e0d331`. All work since is uncommitted, in `backend/`, `mobile/`, `super-admin/` and `docs/`.

**Earlier recorded results**

| Check | Result | When / source |
|---|---|---|
| Mobile Jest | 451 passed, 20 suites | 2 December, UI-10 |
| Mobile TypeScript, ESLint | passed | 2 December, UI-10 |
| `expo install --check` | newer patch releases of `expo`, `expo-file-system`, `expo-router` reported | 2 December |
| Backend full PHPUnit | 307 passed, 1 skipped, 2,824 assertions; Pint and PHPStan passed | 28 November, `CODEX_HANDOFF.md`; later backend work records focused runs only |
| Expo Doctor | last 20/20 on 28 November or earlier; not run in the UI programme | |

**3 December, money-safety batch:**

| Check | Result |
|---|---|
| Mobile Jest | 459 passed, 22 suites; TypeScript and ESLint passed |
| PHPUnit, Accounting / Fuel / Operations / Fastag | 116 / 11 / 48 / 22 passed, on `transportpro_testing` on a disposable MySQL (port 33417). Full backend suite not run |
| PHPStan, Pint | No new findings; errors remain in untouched Platform files |

UI-11 is complete and approved (3 December). UI-12 is partial: only the keyboard check ran. Android covers part of a footer button when the keyboard is open; the attempted fix did not work and was removed.

**Not verified or still open:** parallel duplicate requests were not load-tested; FASTag recharge is restart-safe through its saved-transfer record; older rows affected by RB-2 need a check per database, with approval; clients must now send `client_uuid` on receipt, payment and allocation calls, so API and app must ship together.

**Stale documents:** the checkpoint in prompt 02 (27 November) and `CODEX_HANDOFF.md` (28 November) predate the UI programme.

**3 December, financial forms batch:**

| Check | Result |
|---|---|
| Mobile Jest | 461 passed, 23 suites; TypeScript and ESLint passed |
| PHPUnit Accounting (includes 5 concurrent tests) / Fastag / Fuel / Operations | 121 / 22 / 11 / 48 passed on `transportpro_testing`. Full suite not run |
| Pint; PHPStan | Pint passed on changed files; PHPStan 27 findings, all in Platform code and tests not changed here |
| Android emulator, isolated server | Recharge with dropped reply survived restart and posted once; keyboard leaves Save visible (UI-12 fixed); receipt, statement, pickers; English, Gujarati, Hindi; light and dark |
| Not checked on device | Expense, settlement, reconciliation and salary pickers; advance payment mode; loan and wallet creation; FASTag and capital statements; iOS |

**Open owner question:** which funding sources besides the wallet may an aggregate toll use, and may a trip advance be non-cash? The app offers the server's advance modes (cash, online, other) and wallet funding only. New Hindi and Gujarati wording needs native review. API and app must ship together.

**3 December, trips and team batch (current):**

| Check | Result |
|---|---|
| Mobile Jest | 469 passed, 25 suites; TypeScript and ESLint passed |
| PHPUnit Operations / Masters / Contract / Tenancy / Fuel / Mobile / Sync | 48 / 22 / 2 / 13 / 11 / 1 / 16 passed on `transportpro_testing` |
| PHPUnit Platform and SaaS | 5 failures (plan change and report export) in code this batch did not edit; not proven to predate it |
| Android emulator, isolated server | Four-load round trip as listed in module 4; Gujarati dark and English light |

**3 December, diesel, expenses and driver pay batch (current):**

| Check | Result |
|---|---|
| Mobile Jest | 473 passed, 26 suites; TypeScript and ESLint passed |
| PHPUnit Operations / Accounting | 51 / 121 passed on `transportpro_testing` (disposable MySQL). Full suite not run |
| Pint; PHPStan | Pint passed on changed files; 27 PHPStan findings, all in Platform/SaaS code and tests not changed here |
| Android emulator, isolated server | Trip QA-T03: ₹1,000 advance, three driver claims, two approved and one rejected, advance and settlement posted, ₹600 reimbursed, trip pay ₹4,200 paid, diesel saved and verified, odometer added; English light, expense list dark, settlement Gujarati |
| Set up through the API, not the app | Driver compensation type, company daily rate, driver-vehicle assignment |

**3 December, loans, EMI and Cash Credit batch (current):**

| Check | Result |
|---|---|
| Mobile Jest | 476 passed, 27 suites; TypeScript and ESLint passed. Expo Doctor: only newer patch releases of `expo`, `expo-file-system`, `expo-router` |
| PHPUnit Accounting / Operations / Fastag / Fuel / Masters / Contract / Sync / Tenancy | 125 / 51 / 22 / 11 / 22 / 2 / 16 / 13 passed on `transportpro_testing` (disposable MySQL). Full suite not run |
| Pint; PHPStan | Pint passed on changed files; 27 PHPStan findings, all in Platform/SaaS code and tests not changed here |
| Android emulator, isolated server | Items in modules 5, 7 and 9; loan detail Gujarati dark, Cash Credit Hindi dark, entries English light. Evidence `mobile-audit/evidence/loans-batch/` |
| Jest, TypeScript, ESLint | 478 passed (28 suites); both clean (FASTag batch) |
| PHPUnit, `transportpro_testing` | Accounting 125, Operations 51, Fastag 23, Contract 2 passed; Pint passed; PHPStan 27 findings, none in FASTag files |
| Android emulator, isolated server | Module 8 flows; evidence `mobile-audit/evidence/fastag-batch/` |

Aggregate toll, loan creation and Cash Credit account creation are still protected only while the screen stays open. New Hindi and Gujarati wording needs native review. Apply both 3 December migrations and ship API and app together; the camera needs a new build outside Expo Go.

## 6. Prioritized roadmap

Each item is a business capability or a defect that blocks one. Every item needs your approval under the phase rules.

| # | Work | Done when | Depends on |
|---|---|---|---|
| 0 | Commit the working tree; finish UI-12 | Commits made on your instruction | Your approval |
| 1 | Money safety: RB-1, RB-2, S-01 (done 3 December) | Deployed together with the app | 0 |
| 2 | Money forms: named pickers, A-FIN-04/05/06, statement rows | No typed IDs; confirmation names account and amount; verified on device | 1; some list APIs |
| 3 | Complete round trip (done 3 December; recognition still blocked) | Four-load, two-party trip run end to end on a device | DR-A05/06 for recognition |
| 4 | Driver pay and settlement: accrual, salary list, own compensation, reimbursement, camera | Settlement closes for a real trip; driver sees only own data | Permission decision; package approval |
| 5 | FASTag: wallet edit/close and provider balance APIs; real bank formats | Authorized sample statement reconciles with no duplicate expense | B-FASTAG-03, B-FASTAG-05 |
| 6 | Reports and exports: trip, vehicle, cash flow, ageing; closing review (no finalize) | Figures match the API; export opens | B-02, B-04 for final profit and close |
| 7 | Android development build, SQLCipher, real sync | Airplane-mode create, restart, exactly-once result | Toolchain approval |
| 8 | Account and SaaS: password reset, team invite, support, plan usage and invoices, notifications | Screens work against the API | Tenant notification API; B-SaaS |
| 9 | GPS and mileage reports | Consent and revocation verified | B-GPS, B-MILE |
| 10 | Partner distribution and monthly close posting | Accountant-signed rules | B-01, B-03, B-08, B-16 |
| 11 | Release: physical Android, iOS, accessibility, visual approval, signing | Evidence on devices; baselines you approve | All above |

Decisions that unblock the most work: revenue recognition (DR-A05/06), final profit formula (B-02), and the Android build toolchain.

## 7. Screen lists

IDs are from `mobile-screen-readiness.json` and the reference map.


**1. Authentication, dashboard, company switching**
- COMPLETE: login language company-switch access-denied error-state registration welcome onboarding-offline onboarding-operations empty-state success-state loading-state
- PARTIAL: owner-dashboard staff-dashboard dashboard forgot-password
- UNVERIFIED: reset-password

**2. Vehicles, drivers, assignments, documents**
- COMPLETE: vehicle-form driver-form vehicles vehicle-detail drivers driver-detail documents document-upload vehicle-groups group-form

**3. Parties, pumps, partners, masters, team**
- COMPLETE: ownership parties party-form pumps pump-form partners partner-form masters team
- PARTIAL: team-invite

**4. Trips, round trips, freight, advances**
- COMPLETE: load-form add-load advance-issue trip-verify start-trip trip-completion advance-settle advance-summary M22-DA-02 route-stops stop-update create-trip trip-detail trip-stops stop-form trips assigned-trips active-trip trip-history driver-advance freight-calc
- BLOCKED: freight-recognition optional-freight

**5. Diesel, expenses, driver settlements**
- COMPLETE: M22-VE-02 expenses expense-form expense-repeat travel-fare greasing fuel-entry (driver) receipt-photo photo-preview fuel-entry fuel-history expense-entry expense-categories expense-more garage-expense other-expense

**6. Accounting, ledgers, receipts, payments, transfers**
- COMPLETE: opening-balance receipt-form receipt-allocation pump-payment unallocated-payments payment-reversal payment-accounts party-ledger receivables pump-ledger pump-allocation bank-statement account-transfer ageing

**7. Loans, EMI, Cash Credit**
- COMPLETE: loans loan-form emi-payment M22-CC-01 M22-CC-03 M22-CC-04 M22-CC-02

**8. FASTag and statement reconciliation**
- COMPLETE: M22-FT-02 M22-FT-04 M22-FT-09 M22-FT-10 M22-FT-11 M22-FT-12 M22-FT-13 M22-FT-14 M22-FT-06 fastag M22-FT-03 fastag-entry M22-FT-15
- BLOCKED: M22-FT-07 M22-FT-08

**9. Driver salary and allowances**
- COMPLETE: compensation-approval M22-DC-04 salary salary-entry M22-DC-01 M22-DC-02
- BLOCKED: compensation

**10. Partner capital and distribution**
- COMPLETE: capital-ledger acquisitions partner-current acquisition-form distribution-schemes distribution-config distribution-preview capital-contribution capital-withdrawal acquisition-detail
- BLOCKED: acquisition-cost loss-preview capital-allocation partner-paid

**11. Reports and monthly closing**
- COMPLETE: reports vehicle-profit annual-report report-export monthly-closing round-trip-report
- BLOCKED: excel-import import-preview

**12. GPS, tracking, mileage**
- COMPLETE: location-denied tracking-offline own-route M22-FM-03 M22-FM-04 M22-FM-08 M22-FM-09 M22-FM-10 mileage-report M22-FM-05 M22-FM-07
- PARTIAL: live-tracking fleet-live-map location-sharing tracking-history

**13. Offline storage and synchronization**
- COMPLETE: offline-sync sync-conflict

**14. Subscriptions, entitlements, support**
- COMPLETE: subscription feature-locked trial-start plan-selection subscription-expired plan-usage tenant-access-restricted trial-ending subscription-active subscription-invoices
- BLOCKED: subscription-checkout subscription-payment-pending subscription-change

**15. Notifications, settings, profile**
- COMPLETE: settings notifications period-locked profile
- PARTIAL: driver-profile

## 8. What each partial screen still lacks (10)

All wait for a decision or an outside service; see `docs/PENDING_BUSINESS_DECISIONS.md`.

| Screens | Remaining |
|---|---|
| owner-dashboard, staff-dashboard, dashboard | Recognised income and preliminary profit blocked (B-02, DR-A05/06) |
| forgot-password | Email/SMS delivery blocked |
| team-invite | Custom permissions deferred |
| live-tracking, fleet-live-map, tracking-history, location-sharing | Map is a drawing (provider blocked); consent text draft; GPS retention blocked |
| driver-profile | The design's office-contact help row: no company contact is stored for drivers to read |
