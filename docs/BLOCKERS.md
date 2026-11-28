# Blockers & open questions

Ask the product owner / accountant only for items that block correct behavior.  
Detailed register: `docs/ACCOUNTING_DECISION_REGISTER.md`.

## Business / accounting

| ID | Severity | Item | Needed from stakeholder |
|----|----------|------|-------------------------|
| B-01 | High (4G/4F) | Profit discrepancy ₹10,750 on Sep-2025 sheet (calc 20709 vs stated 9959) | Accountant explanation / adjustment policy |
| B-02 | High (4A/4F) | Final monthly P&amp;L formula & expense classification vs workbook contribution | Written rules (BR-02 / FASTag / cash-exp) |
| B-03 | Medium (4F+/CA) | Partner rounding beneficiary, negative profit settlement, mid-month share changes — 4D calc uses provisional last-member remainder | Policy DR-A01, DR-A04, DR-A17 |
| B-04 | Medium (4F) | Original Excel/PDF monthly template for export parity | Source template confirmation |
| B-05 | Medium (mobile) | Driver “earnings” fields allowed in production | Confirm BR-11 / DR-A20 |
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
| B-12 | High (4A) | Revenue recognition & cross-month trip month assignment | DR-A05, DR-A06 |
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
