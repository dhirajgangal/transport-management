# Pending business decisions

Consolidated 4 December 2026 from `BLOCKERS.md`, `CLIENT_ACCOUNTING_DECISIONS_PENDING.md` and `ACCOUNTING_DECISION_REGISTER.md`, which keep the detail. Items below are not approved unless listed under "Client-confirmed".

## Client-confirmed, 5 December 2026 (ADR-070) — recorded, not implemented

| Decision | Current code | Still needed before any posting change |
|---|---|---|
| Freight is recognised after goods delivery | Automatic recognition is blocked | Which event proves delivery; accountant confirmation of the journal and its date |
| Party credit days count from the trip start date | `FreightReceivableService` counts from the accounting date | Code change and tests. A due date can fall before delivery when credit days are short |
| A cross-month trip belongs to the trip-start month for business reporting | Reports not changed or checked against this | Which reports change; whether the journal accounting date differs from the business month |
| Excess salary advances stay recoverable; the office recovers them manually | Advances are held apart from trip advances (ADR-066) | Accountant confirmation of the journals; no automatic recovery is to be built |

## 1. Blocked screens (14)

| Screens | Decision or input needed | Ref |
|---|---|---|
| freight-recognition, optional-freight | Rule confirmed (ADR-070); delivery event, journal date and implementation approval outstanding | DR-A05, DR-A06, B-12, ADR-033 |
| M22-FT-07 | Whether a toll linked to a trip expense can be reversed, and how | B-FASTAG-04, B-02 |
| M22-FT-08 | Journal rule for a provider/book balance difference | B-FASTAG-05 |
| compensation | Whether drivers see an "earnings" figure in production | B-05, BR-11, DR-A20 |
| acquisition-cost | Which part of an investment is a capitalised asset | DR-A11, B-14 |
| loss-preview | Partner loss settlement | DR-A01, DR-A02, DR-A04, B-08 |
| capital-allocation | How one investment is split across vehicles | B-14 |
| partner-paid | Treatment of a business expense paid by a partner (reimbursable, capital, loan or pending) | new |
| excel-import, import-preview | Approval to post imported rows, after reconciliation | B-18, B-01, B-04 |
| subscription-checkout, subscription-payment-pending, subscription-change | Payment gateway and credentials; proration and plan change | B-SaaS-02, B-SaaS-03 |

## 2. Partial screens waiting (10)

| Screens | Needed | Ref |
|---|---|---|
| owner-dashboard, staff-dashboard, dashboard | Revenue recognition and the monthly profit formula | DR-A05/06, B-02 |
| forgot-password (and unverified reset-password) | Email/SMS provider, sender and delivery test | C32-B2 |
| team-invite | Whether custom permissions are wanted | |
| live-tracking, fleet-live-map, tracking-history, location-sharing | Map provider, consent wording, retention period | B-GPS-01..03 |
| driver-profile | Which office contact drivers should see, and who maintains it | new |

## 3. Accounting rules (no screen count, still blocking posting)

| Question | Ref |
|---|---|
| When a month is final | DR-A16, B-17 |
| Distribution posting: negative balances, remuneration class, rounding remainder, group/vehicle exclusivity | DR-A01, A09, A17, A18 |
| Unknown EMI principal/interest split; loan schedules | DR-A08, B-15 |
| Reversal of salary advances, allocations, salary payments, paid reimbursements, loan, EMI and Cash Credit entries | ADR-066 |
| Accountant confirmation of salary advance journals; automatic recovery order | ADR-066, BR-05 |
| Correction of a wrong ledger classification | ADR-069 |
| Cash Credit interest across vehicles; online toll mechanism; insurance and road-tax timing | B-19, B-20, B-21 |
| Funding source of aggregate tolls; non-cash trip advances | BLOCKERS 3 December |
| Who may choose a payment account's ledger | BLOCKERS 3 December |
| Preferred mileage method; cross-month fuel allocation | B-MILE-01, B-MILE-02 |
| Monthly salary vehicle allocation; partner current-account credit/debit entries | DR-A09 |
| Posted transfers that may share a journal (read-only check, then accountant) | B-23 |
| Sep-2025 sheet difference of ₹10,750 | B-01 |

## 4. SaaS, privacy and operations

| Question | Ref |
|---|---|
| Grace period, repeat trial, downgrade over limits | B-SaaS-01, 04, 05 |
| Refuse the checkout API while no gateway is live (it cancels a running trial) | BLOCKERS SaaS |
| Email or mobile verification at self-registration | BLOCKERS SaaS |
| Bank FASTag API, statement formats, auto-sync packaging | B-FASTAG-01..03 |
| Receipt retention for deleted entries | BLOCKERS Offline |
| How to verify the development database after the 28 November incident | `admin-audit/DATABASE_INCIDENT.md` |
| Approved visual baselines (none yet) | `ui-baseline-manifest.json` |
