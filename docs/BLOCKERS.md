# Blockers & open questions

Ask the product owner / accountant only for items that block correct behavior.  
Detailed register: `docs/ACCOUNTING_DECISION_REGISTER.md`.

## UAT-015 partner owner login — open items, 9 December 2026

- An owner has no way to change their registered mobile number. With owner access on, the partner screen refuses it (so no other owner can take the account). To move a number today, support would need a decision and a tool.
- Release 0.4.1 (versionCode 5) has these screens. The server needs this API and migration `2026_12_09_110000` first. The APK has not been installed on any device.
- Add member lists the first 100 partners or drivers.

## UAT-021 / release 0.4.0 — open items, 9 December 2026

- The cause of the client's "Permission not available" is not confirmed: screenshot, signed-in role and what was tapped are needed.
- The public API has the new routes (checked 9 December, unauthenticated). Not checked there: migrations, signing in, the Super Admin card, Forgot PIN (`AUTH_MIGRATION.md` section 8).
- Mail goes to a Mailtrap Sandbox: Forgot PIN does not reach the client; recovery is the temporary PIN until real SMTP and a verified email.
- Three backend tests fail between 00:00 and 05:30 IST (UTC date differs from the India date): `PumpWithoutRateDieselTest` (2) and `FeatureEnforcementTest` offline entries (1). Not caused by this change. Worth checking whether a driver at night can record a diesel bill dated the previous UTC day.

## Release 0.3.0 — open items, 8 December 2026

- Deploy order: the API (commit `b570a4e`) must be deployed before the APK is used. `AUTH_MIGRATION.md`.
- Mail goes to a Mailtrap Sandbox: migrated owners cannot recover a forgotten PIN, and a new phone needs a code only the developer sees, until real SMTP is set.
- Installing 0.3.0 over 0.2.0 was verified on the emulator while signed out only. Not verified: a signed-in session or offline entries through the update, a physical phone, the client's subscription features on the server.
- Opening the app from a deep link before it has started once shows an empty dashboard (seen on the emulator; the session is restored only from the start screen). Not changed in this release.

## GPS (Phase 6) — open items, 4 December 2026

- Map is a drawing: no map provider is approved (B-GPS-03). Retention is not set (B-GPS-01).
- Consent wording is a marked draft (B-GPS-02).
- GPS distance is now filtered; the limits (50 m accuracy, 55 m/s, 600 s gap, 10 m noise) are technical defaults awaiting client confirmation.
- Not exercised: reboot, battery saver, a physical phone, iOS. Company switch while sharing and consent withdrawal were verified on the emulator on 4 December.

## Remaining-features batch — open items, 4 December 2026

- `stop-update`: ADR-065 (4 December). Drivers record arrival, completion and delivery evidence on their own trip in progress; adding and editing stops stays with the office.
- Driver salary advances (4 December, ADR-066): journals need accountant confirmation; no reversal exists for salary advances, allocations or salary payments; recovery of excess salary advances is manual and office-controlled (ADR-070).
- Party credit days (4 December): no default is applied; whether any company or party should default to 30 days needs approval.
- Party 30-day credit (4 December): due dates apply when freight is recognised, but recognition stays blocked (DR-A05/A06). Today only posted opening balances create receivables in the app.
- `reset-password`: no email or SMS delivery of codes, so a full reset was not run on the device.
- `subscription-invoices`: no invoice data, only the empty state was seen.
- Existing `FuelTankMovement`, tank-reading and driver-rate rows were not checked for references to another company (ids are validated from now on).
- Tank readings, fuel transfer and mileage settings screens are not built (M22-FM-03, 04, 09).
- Driver home showed "Something went wrong" after an app restart while API calls returned 200; cause not investigated.

## Offline sync (Phase 5.1) — open items, 4 December 2026

- iOS development build not built or verified (no Xcode). No release build.
- Receipts of deleted entries are soft-deleted on the server; the file is kept until a retention rule exists. Orphans from failed online saves are not cleaned up.
- All five migrations `2026_12_03_100000` to `2026_12_04_110000` are applied to local `transportpro` (6 December 2026, see `DATABASE.md`). Other environments still need them.

## Business / accounting

| ID | Severity | Item | Needed from stakeholder |
|----|----------|------|-------------------------|
| B-01 | High (4G/4F) | Profit discrepancy ₹10,750 on Sep-2025 sheet (calc 20709 vs stated 9959) | Accountant explanation / adjustment policy |
| B-02 | High (4A/4F) | Final monthly P&amp;L formula & expense classification vs workbook contribution | Written rules (BR-02 / FASTag / cash-exp) |
| B-03 | Medium (4F+/CA) | Partner rounding beneficiary, negative profit settlement, mid-month share changes — 4D calc uses provisional last-member remainder | Policy DR-A01, DR-A04, DR-A17 |
| B-04 | Medium (4F) | Original Excel/PDF monthly template for export parity | Source template confirmation |
| B-05 | ~~Resolved~~ | Driver visibility decided (Q14, ADR-071): unchanged; no earnings calculation. The design-only earnings figure is deferred, not a mandatory release requirement. Office staff custom permissions are a separate pending decision; accounting dependencies are unaffected | — |
| B-06 | ~~Resolved~~ | Login identifier | ADR-009 |
| B-07 | ~~Partial~~ | GPS backend implemented (6.1); mobile go-live still blocked | See B-GPS-* |
| B-08 | Medium (4D) | Partner **loss** settlement; rented vehicle partnerships (ownership vs profit config resolved — DR-A03) | Remaining: DR-A01, DR-A02, DR-A04 |
| B-09 | ~~Resolved~~ | Overlapping active parent trips | ADR-029 / DR-A19 — hard-block `in_progress` |
| B-10 | ~~Resolved~~ | Vehicle identity Z vs AT 4680 | ADR-030 / DR-A15 — different vehicles |
| B-11 | Partial (4G) | સિલક = driver advance; **4E journals implemented**; historical settlement evidence still pending | DR-A07-H |
| B-DRV-01 | ~~Resolved~~ | No 7-day compensation max; inclusive trip days (ADR-037 + ADR-040) | — |
| B-18 | High (4G+) | Excel import financial apply blocked — no journals from staging | Explicit production apply approval after reconciliation |
| B-19 | Medium (4G.1) | CC shared multi-vehicle interest allocation | Client allocation rule |
| B-20 | Medium (4G.1) | Exact online toll banking/UPI product mechanism | Client confirmation |
| B-21 | Medium (4G.1) | Annual insurance / road-tax recognition timing | Policy pending |
| B-22 | Low (4G.1) | mPDF Noto GPOS Lookup Type 5 unsupported — fonts embed without full OTL | Accept fallback or alternate shaping engine later |
| B-23 | High (before production data) | Transfers posted before ADR-055 may share one journal: either a real second transfer is missing from the ledger, or a retry left an extra document | Run the query below on each database, then an accountant decides per row. No automatic repair |
| B-DRV-02 | ~~Resolved~~ | ટિકિટ ભાડું = home-to-truck travel fare (`ticket_fare`) — ADR-037 | — |
| B-DRV-03 | Reduced (verify in prod cutover) | Source-level accrue/pay to 2110 implemented + tests; keep monitoring expense-category dual entry | ADR-038 |
| B-12 | High (4A) | Revenue recognition & cross-month assignment: rules confirmed (ADR-070), implementation and accounting date open | DR-A05, DR-A06 |
| B-13 | Medium (4D) | Partner remuneration statutory treatment; joint-account internal split | DR-A09, DR-A10 |
| B-14 | Medium (4D+/mapping) | What portion of workbook investment basis is capitalized asset — 4C captures basis only | DR-A11 |
| B-15 | Medium (4E) | Loan principal/interest/outstanding not present in sheets | Provide schedules or accept unclassified EMI (DR-A08) |
| B-16 | Medium (4D/4F) | Group vs individual vehicle distribution exclusivity | DR-A18 |
| B-17 | Medium (4F) | When is a monthly worksheet finalized vs incomplete | DR-A16 |

### B-23 read-only check

```sql
SELECT company_id, journal_entry_id, COUNT(*) AS transfers, GROUP_CONCAT(id) AS ids
FROM payment_account_transfers
WHERE journal_entry_id IS NOT NULL
GROUP BY company_id, journal_entry_id
HAVING COUNT(*) > 1;
```

## Technical

| ID | Item | Notes |
|----|------|-------|
| T-01 | WAMP MySQL defaults to MyISAM | Mitigated via InnoDB force |
| T-02 | Prefer dedicated MySQL app user | Optional local hardening |
| T-03 | Nested design-kit Gujarati label errors | Correct in i18n; do not copy mock numbers |
| T-04 | ~~`Money` uses float internally~~ | **Resolved in Phase 4A** — BCMath (`docs/ACCOUNTING_PRECISION.md`) |
| T-05 | Customer xlsx must stay gitignored | `/references/` in `.gitignore` |
| T-06 | Phase 5 multi-process sync stress | Sequential `lockForUpdate` + unique proven; Windows PHPUnit has no pcntl workers — do not claim multi-process |
| T-07 | Phase 6 multi-process quota stress | Sequential usage locks proven; multi-process not claimed |
| B-SaaS-01 | Grace period after expiry | Commercial decision required |
| B-SaaS-02 | Live payment gateway / app store | Explicit approval + credentials |
| B-SaaS-03 | Proration / automatic renewal charges | Policy pending |
| B-SaaS-04 | Repeat trial eligibility | Policy pending (`repeat_trial_allowed=false`) |
| B-SaaS-05 | Downgrade over-limit ops beyond block-creates | Policy pending |
| B-GPS-01 | Production GPS retention duration | Commercial/privacy approval (`GPS_RETENTION_DAYS`) |
| B-GPS-02 | Background tracking consent copy / OS policy text | Legal/product approval |
| B-GPS-03 | Map provider / ETA / map-matching | Approved provider or validated method |
| T-08 | Phase 6.1 multi-process GPS ingest stress | Sequential `lockForUpdate` proven; multi-process not claimed |
| T-09 | Phase 6.2B multi-process sync/allocation stress | Sequential locks + unique allocation proven; multi-process not claimed |
| B-FASTAG-01 | Official bank FASTag API access / contracts | Pending issuer/partner credentials |
| B-FASTAG-02 | Commercial packaging of auto-sync features | Plan allocation / pricing pending |
| B-FASTAG-03 | Real bank statement formats + production reconcile UX | 6.2B shipped generic import/recon; authorized formats still pending |
| B-MILE-01 | Client preferred fuel measurement method (tank vs full-tank vs estimate) | Product confirmation — no default imposed. Fleet read requires an explicit `basis` and does not choose one |
| B-MILE-02 | Cross-month fuel allocation for calendar-period mileage | Policy pending. Fleet and vehicle reports return `cross_month_allocation_policy: pending` |
| B-FASTAG-04 | FASTag toll reversal when the toll is linked to a trip expense | No reversal route (ADR-053). Refunds exist. A void of the linked expense is not approved while B-02 is open |
| B-FASTAG-05 | Adjusting a FASTag difference | A provider balance can be recorded with a text reference as evidence (0.23.19); no photo upload in the app, and no approved rule for a journal adjustment |

## Resolved

| ID | Resolution |
|----|------------|
| R-01..R-03 | Phase 0 DB/Laravel/InnoDB |
| R-04 / B-06 | Email or mobile login |
| R-05 | Cross-tenant isolation tested |
| R-06 | Driver commercial field stripping |
| R-07 | Phase 3 ops API + ADR-019..021 |
| R-08 | Phase 3.1A workbook formula verification for distribution reference cases |
| R-09 / B-09 | Overlapping active round trips hard-blocked (`in_progress` only) — ADR-029 |
| R-10 / B-10 | `GJ-14-Z-4680` and `GJ-14-AT-4680` are different vehicles — ADR-030 |
| R-11 / B-11 class. | સિલક = driver advance, not automatic expense — ADR-031 (journals/historical recon still open) |
| R-12 / DR-A03 | Ownership, capital, profit-sharing, remuneration remain separate configs — ADR-032 |
| R-13 / B-DRV-01 | No seven-day compensation cap; days × rate — ADR-037 (day-counting inclusivity still open) |
| R-14 / B-DRV-02 | Ticket fare = driver home-to-truck travel; greasing GU ગ્રીસ ફોડાય; daily-rate default ₹1400 — ADR-037 |

## Driver Security Preflight decisions resolved · 28 November 2026

- **B-DRV-SCOPE-01 resolved.** Driver trip expense reads require driver authorship and trip assignment.
- **B-DRV-SCOPE-02 resolved.** Drivers may read their own diesel fills from a verified historical vehicle assignment. Edits require the assignment that covered the fill to remain current.

[Verification](mobile-audit/DRIVER_DATA_SCOPE_VERIFICATION.md)

## Open database incident · 28 November 2026

**Business-data integrity remains unverified.** From 22:33:44 to 22:34:11 IST a C3.1 `artisan serve` was connected to `transportpro` on 3306, with possible session and cache writes. A separate migration of that database is also recorded. Do not access or clean the development database until the owner decides how to verify it. [Record](admin-audit/DATABASE_INCIDENT.md)

## Platform access · open after C3.2

| ID | Item | Needed |
|----|------|--------|
| C32-B1 | ~~No MFA reset or recovery~~ Addressed in C3.3 (awaiting approval). A sole super admin without authenticator and codes still needs database work. | Keep two enrolled super admins; have each generate recovery codes after release |
| C32-B2 | Real invitation email is not tested. The local `.env` names the `smtp` mailer since 28 November 23:50 IST. | Mail provider, sender domain, public `SUPER_ADMIN_URL` and a delivery test |

## Funding sources and advance modes · open 3 December 2026

May an aggregate toll be funded from a payment account or a liability, and may a trip advance be non-cash? The app posts aggregate tolls from the wallet only and asks the user for the advance mode the server already accepts (cash, online, other). Owner decision needed.

## Partner capital and distribution · open 3 December 2026

- Report date rules (planned date else creation date; salary by period end; April–March year; a vehicle may appear in several groups, company counted once) were confirmed by the owner on 3 December.
- Resolved 3 December: a partner payment above the payable balance is refused. Resolved 4 December: debits and reversals are guarded too. Rows already negative are unchanged.
- Current-account credit and debit entries post against opening balance equity; not offered in the app until DR-A09 is decided.
- Preview amounts are typed by the user. Taking them from a month result waits for DR-A05/A06 and the final profit formula (B-02).
- Resolved 3 December: new trip advance, settlement and trip compensation journals carry the trip vehicle; older journals are not rewritten. Monthly salary stays unallocated until its vehicle allocation policy is approved.
- Loss settlement, capitalization, distribution posting and monthly closing remain blocked.
- Workbook check: every percentage and equal-split stage in the original workbooks matched the engine within one paisa. Two single 50% cells are not full share groups and were not compared. Rounding stays provisional (DR-A17).

## Reports and closing · open 3 December 2026

- Final closing, revenue recognition and distribution posting remain blocked (DR-A05, A06, A16).
- Balance sheet is not statutory: capitalization and depreciation undecided.

## Accounting and ledgers · open 3 December 2026

- Payment accounts: anyone with `accounting.manage` chooses the ledger account when creating one; confirm.
- Credit terms are optional per party and pump. Entries created before terms were entered keep no due date.
- No bank integration.

## Team, trips and master data · 3 December 2026

Resolved in the working tree: member list, role change and removal; existing logins accept an invitation; archived restore; group membership end; A-FUNC-01 and A-FUNC-02.

Still open:

- Custom permissions are deferred; predefined roles only.
- Freight recognition and related accounting stay blocked (ADR-033, DR-A05/A06, B-12).
- Resolved 4 December (see Batch 6): the Platform/SaaS feature test failures recorded here are fixed.

## Expense approval, settlement and driver pay · open 3 December 2026

Behaviour chosen in code; owner or accountant to confirm.

- Expenses recorded before this change count as approved.
- After a settlement is posted, no expense can be added, changed or approved for that trip. No supplementary settlement rule exists; the owner can reverse the whole settlement and post again.
- Reversal is refused once a reimbursement has been paid. No rule exists for undoing a paid reimbursement.
- No reversal exists for loan disbursement, EMI or Cash Credit entries. A wrong entry needs an accountant's rule.
- Disbursement is offered once per loan in the app; tranche disbursement is undecided.
- New guards: one compensation entry per trip and driver; a driver's salary periods cannot overlap.
- Diesel is not part of driver advance settlement; diesel verification is separate.
- Revenue recognition remains blocked (ADR-033, B-12).
- Deploy: apply the five migrations listed in `DATABASE.md` and ship API and app together.

## SaaS, registration and support · open 4 December 2026

- Email, SMS and push delivery are blocked, so a user cannot receive a password reset code. Someone must approve a delivery provider.
- Live payment gateway is blocked. The app does not call checkout or renew; renewal and plan questions go to support tickets. The checkout API itself still cancels a running trial when called: confirm whether to refuse it while no gateway is live.
- A paid subscription may record a plan-change request. A trial has no billing cycle, so it cannot; the app opens a support ticket.
- Resolved 4 December: new registrations are subscription-enforced; without a trial or paid plan no business record can be created. Companies already `compatibility_open` are unchanged.
- Self-registration has no email or mobile verification; it is rate limited only.
- Resolved 4 December: company settings are owner only. Partner balances can no longer be pushed below zero by a debit, payment or reversal; historical rows are unchanged.
- Repeat trials, proration, grace period and automatic renewal stay disabled.
- Resolved 4 December (see Batch 6): those Platform/SaaS tests now pass.

## Batch 3 · open 4 December 2026

- Salary-advance reversal: no approved rule; stays blocked.
- Freight recognition (DR-A05/A06, B-12, ADR-033): stays blocked, so new freight does not become a receivable from the app.
- Custom permissions stay deferred; predefined roles only.

## Batch 4 · open 4 December 2026

- Loan and Cash Credit reversal, salary reversals, freight recognition, FASTag toll reversal (B-FASTAG-04), difference adjustment (B-FASTAG-05) and external bank integrations stay blocked.
- Resolved in Batch 5 (ADR-068): payment account ledger choices are restricted.
- Capital allocation, partner-paid and acquisition detail: see Batch 5.

## Batch 5 · open 4 December 2026

- `capital-allocation` (B-14): no approved rule for splitting one investment across vehicles. No API; not built.
- `partner-paid`: no approved accounting treatment for an expense a partner paid (reimbursable, capital, loan or pending). No API; not built.
- Partner current-account credit and debit entries stay not offered: they would post against 3000 Opening balance offset without an approved rule.
- No Petty Cash system ledger is seeded. A custom one needs `cash_kind` through the API; the app cannot create ledger accounts, and no route marks an existing custom account.
- Existing payment accounts mapped to other ledgers were not checked or changed.
- Still blocked: capitalization, loss settlement, freight recognition, financial reversals, distribution posting, final monthly closing.

## Batch 6 · open 4 December 2026

- Still blocked: email, SMS and push delivery (so password-reset codes do not arrive), live payment gateway and in-app checkout, paid plan change and proration, custom team permissions.
- Ledger classification cannot be corrected once set (ADR-069).
- Resolved 4 December: the 7 Platform and SaaS test failures (also noted above). `tests/Feature/SaaS` 19/19 and `tests/Feature/Platform` 38/38 pass on the isolated database (re-run in Batch 7). A trial still cannot record a plan change, from the app or the platform.
- Environments must run the scheduler for trial expiry; rows already past expiry change on the first successful run. No database was repaired.
- Supersedes the Batch 5 notes that the app cannot create ledger accounts or mark an existing custom one.

## Batch 7 · open 4 December 2026

- Map provider (drawn map only), approved consent text, GPS retention period (purge stays off), email/SMS/push and accounting policies stay blocked.
- iOS, a physical phone and a release build have not been run.
- Resolved in Batch 8: all photo forms show Save busy while a photo is read; observed on the expense form on the Android development build.
- Mileage date filters use the date a trip's mileage was calculated, not the trip date. The driver mileage report has no filters.

## Batch 8 · open 4 December 2026

- All open decisions are consolidated in `docs/PENDING_BUSINESS_DECISIONS.md`.
- Driver help: no office contact is stored, so the design's row is not offered.
- Trip search and the new driver rows need API and app shipped together; no new migration.
- The test emulator has about 300 MB free; Android purged the app cache and some camera captures returned no photo. Not checked on a physical phone.

## Scheduler and pending migrations

- Each server needs `php artisan schedule:run` every minute. It runs `saas:process-subscription-states` hourly and `gps:purge-locations` daily; the purge does nothing until `GPS_RETENTION_PURGE_ENABLED=true` and an approved `GPS_RETENTION_DAYS` are set.
- All five migrations `2026_12_03_100000` to `2026_12_04_110000` are applied to local `transportpro` (6 December 2026, see `DATABASE.md`). Other environments need these uncommitted migrations, with the matching API and app, in order: `2026_12_03_100000_trip_expense_approval`, `2026_12_03_110000_advance_return_journals`, `2026_12_03_120000_terms_due_dates_and_fastag_balance_checks`, `2026_12_04_100000_driver_salary_advances`, `2026_12_04_110000_account_cash_kind`.

## Complimentary access — owner decisions, 7 December 2026

- Unpaid invoices left on a subscription that free access replaces stay `issued`. Whether to void them is not decided, and no void action exists.
- Converting to paid without a received payment pauses the company until payment is recorded. Keeping free access until then would need a grace rule that is not approved.
- Resolved 7 December 2026 (ADR-075): the API now enforces the plan's features. Check before deploying: a subscription keeps its own feature list, so a company whose list is empty or short loses the matching actions. The local `DEV_DEMO`, `WF_BROWSER` and `WF_TRIAL` subscriptions have empty lists.
- GPS history reads are still refused when `gps.tracking` is off (behaviour unchanged), unlike other historical records.
- Mobile still shows some secondary forms (pump rates, documents, partnerships, vehicle groups) when their feature is off; the API refuses them with a translated message.
- Offline entry needs a development or release build: Expo Go has no encrypted database, so the app does not keep entries there.
- Fixed 7 December 2026: a second invoice for one subscription in the same second now takes a `-2`, `-3` … suffix. Existing invoice numbers are unchanged.
- Mocked Super Admin Playwright tests, 7 December 2026: 14 need macOS screenshot baselines (only `win32` ones are committed and they predate the current plan editor). Review copies are generated locally in `super-admin/visual-review/macos/` (ignored by Git); they become baselines only with human approval. The installed Playwright browser is older than the package expects, so runs used a temporary config.

## Client UAT corrections — open 8 December 2026

Safeguards are kept until the owner decides. No rule was invented.

- Posted diesel is now corrected by reversal (ADR-077). Four cases are refused until decided: (1) the original month is closed: post the correction in the current open month instead? (2) cash ↔ credit change; (3) new amount below what was already paid to the pump: record a pump refund or credit? (4) pump change on a bill that is partly or fully paid.
- Posted or settled trip expenses stay locked (`expense_locked`). Decide whether a similar reversal is allowed, especially when settled against a driver advance.
- Driver allowance and pay entries are recorded once. A correction needs a reversal or adjustment rule.
- Verified trips stay locked. Decide whether an owner may reopen one.
- Optional: owner approval of a new phone before a staff or driver PIN works on it.
- The physical phone was locked during verification and the client APK points at the production API, so neither was tested here.
- Closed. Exact bill amount (UAT-018, replaces the same-day litres × rate decision): amount-based entry keeps the entered amount (ADR-082).
- Final UAT round: offline correction was checked on the Android emulator development build only (not possible in Expo Go). Later on 8 December the physical vivo V2521 (Expo Go, about 384dp) was connected: driver created with app login (mismatched PIN refused first), Change PIN, Disable and Enable; that driver then signed in on the phone with the PIN; QA office staff signed in with PIN and saw the posted diesel read-only; owner saved a bill at ₹94.25 against a pump rate of ₹92.50 with no reason asked (pump rate unchanged) and saw the ₹5,001 note (since removed); Gujarati and Hindi, and both in dark mode at 1.3× text. Offline correction is not possible in Expo Go (emulator only).

## UAT-017 sign-in — open items (8 December 2026)

- Production SMTP and a public HTTPS address are required before deployment (`docs/AUTH_MIGRATION.md`). Real email delivery has not been verified; locally only the development mail catcher on port 2525 was used.
- UAT-016 is built (ADR-083) from its title only. To confirm: owners only (staff cannot see it); old → new values for diesel corrections only; no export or search.
- UAT-015 is covered for sign-in, shared records and attribution; any further partner requirements are not specified.
- An owner of several companies chooses one at login and signs in again to switch.
- Installed-APK compatibility was checked through its API requests in tests, not by running the old APK.

## UAT-018 — open before release (8 December 2026)

- The vivo phone was not connected for the final screen checks: Activity log, History, the plan-limited dashboard and the exact bill amount are verified on the emulator only.
- Real email delivery and the public HTTPS reset page are not verified (owner approval and SMTP needed).
- The client's installed APK was not run against the new API.

## UAT-020 — owner decisions (8 December 2026)

- Should creating a trip link a vehicle and driver automatically when neither is linked to anyone? It would let the installed APK save such trips after a server-only deploy. Not done: it changes the linking rule.
- UAT-019 (freight cash or credit): no specification in the project. Needed: the field's values and default for old apps, and what each does in the party ledger.
- Until the new APK: link the driver on the vehicle (Vehicles → the vehicle → Driver and history → Assign driver), then save the trip.
