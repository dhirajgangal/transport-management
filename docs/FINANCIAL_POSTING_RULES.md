# Financial posting rules

Phase **4A** implements the journal engine, source uniqueness, and COA. Phase **4B** adds party/pump documents, receipts/payments, and explicit load recognition. **Automatic** freight recognition remains blocked until DR-A05/A06. Cash diesel requires an explicit payment account. Pump payments never re-post diesel expense. Do not invent classifications marked CA.

## Source → journal uniqueness

Every financial effect has exactly one authoritative posting keyed by:

`(company_id, source_type, source_id, purpose)`

Reversals create a new journal linked to `reverses_journal_id`; originals stay immutable.

## Concept separations (mandatory)

| Do not conflate | Debit side (typical) | Credit side (typical) |
|-----------------|----------------------|------------------------|
| Freight revenue vs cash receipt | AR / Cash | Freight revenue / AR |
| Diesel purchase vs pump payment | Fuel expense / AR prepaid | Pump AP / Cash |
| Driver salary accrual vs payment | Salary expense | Salary payable / Cash |
| Salaried daily allowance vs daily-rate wages vs monthly salary | Separate accounts/purposes (ADR-037) | Never merge concepts |
| Driver advance vs trip expense | Advance asset | Cash / Expense |
| Home-to-truck travel fare vs toll vs freight | Trip expense (`ticket_fare`) | Cash — not toll; not revenue |
| FASTag recharge vs toll | FASTag wallet asset | Cash / Toll expense + wallet |
| Vehicle acquisition vs opex | Vehicle asset / clearing | Cash/loan/capital |
| Loan principal vs interest | Loan liability / Interest exp | Cash |
| Vehicle distribution vs group distribution | Partner current | Distributable equity/P&L |

## Operational → accounting triggers (proposed)

| Event | Posts? | Notes |
|-------|--------|-------|
| Trip draft/assign/start | No revenue | Ops only |
| Load freight verified / trip verified | CA revenue recognition date | Candidate AR + revenue |
| Diesel credit fill | Pump AP + fuel expense (or inventory CA) | Amount = litres × rate snapshot |
| Diesel cash fill | Fuel expense + cash | |
| Trip expense | Expense + cash/payable | Shared once at trip scope (incl. greasing / travel fare) |
| Driver compensation capture | Accrue 5110/5120→2110; pay settles 2110 | Days × rate; no 7-day cap; B-DRV-03 source lock |
| Driver advance (સિલક) | Dr 1200 / Cr cash; settle via utilization | Never opex on issue (ADR-031) |
| FASTag recharge | Dr 1300 / Cr cash | Not toll expense |
| FASTag toll | Dr 5030 / Cr 1300 | Once per event |
| Loan EMI (known P/I) | Dr 2500 + Dr 5300 / Cr cash | Principal ≠ opex |
| Loan EMI (unknown P/I) | Evidence only | `loan_breakdown_pending` |
| CC drawdown | Dr cash / Cr 2510 | Not revenue |
| CC principal repay | Dr 2510 / Cr cash | Not expense |
| CC interest (actual) | Dr 5310 / Cr cash or 2510 | Once only; never invent rate |
| Online toll direct | Dr 5030 / Cr cash | Distinct from FASTag wallet |
| Online toll liability settle | Dr 2600 / Cr cash | Do not re-expense |
| Party receipt | Cash/bank + AR; allocation lines | Partial OK |
| Pump payment | Pump AP ↓ + cash | ≠ new fuel purchase |
| Month distribution finalize | Partner current / remun expense (statutory CA) | **4D:** snapshot/lock only; `attempt-post` blocked until CA + 4F |
| Period lock | Blocks new posts in period | Audited reopen |

## Trip / load income

- Post freight **once** from `trip_loads` (after backfill).
- Legacy `trips.freight_amount` is compatibility sum, not a second income source.
- Shared diesel/expenses post once at trip (or explicit allocation journals that sum to source amount).

## Distribution (Phase 4D)

- Input measure selected by scheme (workbook distributable ≠ accounting profit unless configured equal).
- Signed lines allowed; BCMath staged engine (ADR-023).
- Calculated / snapshot-locked runs immutable; scheme_snapshot frozen at calculate time.
- Negative lines do **not** auto-create cash collection obligations (DR-A01 open).
- Journal posting deferred — `distribution_posting_policy_blocked`.

## Capital (Phase 4C)

- Record contributions/withdrawals/openings on partner capital accounts (GL 3100).
- Partner **current** accounts (GL 2400) are separate from capital equity (ADR-032).
- Workbook “ગાડીની મૂળ કિંમત” (e.g. 1,547,000) is **investment basis**, not automatically capitalized asset cost (ADR-025).
- `POST .../attempt-capitalize` remains blocked until DR-A11 mapping is approved.

## Loans

- Store known installment cash payments.
- Split principal/interest only when schedule provided — otherwise unclassified loan payment (CA).

## Open / incomplete periods

- Do not treat incomplete monthly worksheets as finalized loss.
- Reports must show period status.
