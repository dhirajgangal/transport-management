# Accounting decision register (Phase 3.1A)

Items confirmed by workbook formulas vs items requiring approval. Do not silently resolve CA items.

## Confirmed by workbook formulas

| ID | Decision | Evidence |
|----|----------|----------|
| DR-C01 | Multiple freight entries can belong to one round trip | 9510 JULY M3=`E3+E4-…`; fleet multi-row freights; **client-confirmed** Amreli→Ankleshwar→Ahmedabad→Deesa→Amreli = 1 parent + N loads (ADR-034) |
| DR-C02 | Direct P&L percentage allocation is a valid scheme | 9510 MARCH 50/15/15/20 |
| DR-C03 | Sequential stages: remuneration % then residual allocation | 9510 JULY/OCT; 5210; 4680; fleet |
| DR-C04 | Remuneration before residual distribution | D19/D22/D35/E56 patterns |
| DR-C05 | Vehicle-specific allocation schemes change over time | 9510 MARCH vs JULY |
| DR-C06 | Combined vehicle-group distribution exists | અંજની OCT K52 / E56:E60 |
| DR-C07 | Separate capital records from monthly P&L | 4680 મૂડી રોકાણ; master CAPITAL |
| DR-C08 | Fixed freight amounts are recorded (and other bases needed) | Freight columns; material/qty present |
| DR-C09 | Negative partner allocations must be preserved | 9510 OCT; fleet OCT |
| DR-C10 | FASTag appears as distinct monthly cost column on some vehicles | 5210 header H; fleet I |
| DR-C11 | Trip contribution is a first-class monthly measure | M / K columns |
| DR-C12 | Same beneficiary may receive remun + residual | 9510 JULY B19+B20 |

## Approved (owner decisions — Phase 3.1B / Phase 4 prep)

| ID | Decision | Notes | Blocks remaining |
|----|----------|-------|------------------|
| DR-A03 | **SEPARATE CONFIGURATIONS** — ownership %, capital investment, profit-sharing %, and remuneration % are independent | Do not derive profit % from capital or ownership from profit. Validate ownership to 100% independently; validate direct profit distributions to 100%; sequential stages against their bases; final distributions reconcile to full distributable amount. Effective-dated history required. Example percentages must never be hardcoded. | Remuneration statutory (DR-A09), negatives (DR-A01), mid-month (DR-A04) still open |
| DR-A07 | **DRIVER ADVANCE (સિલક)** — not automatic operating expense | Track advance issued, additional advance, actual expenses, utilization, unused return, reimbursement payable, outstanding unsettled, settlement history. Only approved actual expenses reduce accounting profit — never deduct both advance and expenses. Future journals: Dr Advance / Cr Cash on issue; Dr Expense / Cr Advance on settle; Dr Cash / Cr Advance on return. Historical Excel may deduct Silak in workbook totals — preserve original workbook result, imported advance, verified expense, reconciled result, unresolved difference; flag missing settlement evidence; do not invent expenses. | Journal posting Phase 4B/4E; historical recon evidence still pending |
| DR-A15 | **DIFFERENT VEHICLES** — `GJ-14-Z-4680` and `GJ-14-AT-4680` | Independent vehicle records, trips, fuel/expenses, capital/partnership, accounting reports. Never merge by registration suffix. Preserve exact registration on Excel import; no automatic association of histories. | Identity map tooling remains for other variants |
| DR-A19 | **BLOCK overlapping active round trips** | Active operational trip = status `in_progress` only. Multiple draft/planned (`draft`/`assigned`) allowed. Multiple loads/stops within one trip allowed. No owner override unless separately approved. Completed/cancelled do not block. Enforce on all start entry points with transactional locking. Clear localized conflict. Do not silently cancel/modify conflicts; provide reconciliation report for existing violations. | — |

## Still requires client or accountant approval

| ID | Topic | Question | Blocks |
|----|-------|----------|--------|
| DR-A01 | Negative partner balances | Carry-forward vs cash settlement vs capital adjust? | 4D |
| DR-A02 | Rented vehicle partnerships | Allowed? Interaction with rental owner payments? | 4D |
| DR-A04 | Mid-month partnership change | Pro-rata vs month-end snapshot? | 4D/4F |
| DR-A05 | Revenue recognition date | Departure, completion, verify, or invoice date? | Client: after goods delivery (ADR-070). Not implemented; auto stays blocked |
| DR-A06 | Cross-month trips | Which month gets freight/contribution? | Client: trip-start month for business reporting (ADR-070). Accounting date open |
| DR-A08 | Loan P/I classification | Provide schedules or keep unclassified EMI? | 4E |
| DR-A09 | Partner remuneration statutory | Expense vs appropriation vs drawing? | 4D |
| DR-A10 | Joint account internal split | Further distribution inside joint partner? | 4D |
| DR-A11 | Acquisition capitalization | What of 1,547,000 basis is asset vs expense? | Open — 4C captures basis; capitalize blocked |
| DR-A12 | Shared group expense allocation | How fleet sheet costs map to vehicles? | 4A/4F |
| DR-A13 | Historical opening reconciliation | How to treat B-01 ₹10,750 discrepancy? | 4G |
| DR-A14 | Automatic payment allocation | FIFO / explicit / proportional? | 4B uses **explicit** allocations only; FIFO not invented |
| DR-A16 | Incomplete month worksheets | When is a month “final”? | 4F |
| DR-A17 | Rounding remainder paisa | Which beneficiary gets ±0.01? | 4D |
| DR-A18 | Group vs vehicle distribution exclusivity | Prevent double distribution how? | 4D |
| DR-A20 | Driver earnings visibility | **Decided (Q14, ADR-071):** current driver visibility unchanged; no earnings calculation enabled | Done (visibility) |
| DR-A07-H | Silak historical settlement evidence | Missing settlement evidence for imported advances | 4G |
| DR-A21 | Compensation max days scope | **Resolved (ADR-037 + ADR-040):** no max; inclusive calendar days (departure+return) in company TZ; same-day = 1. | Done |
| DR-A22 | Ticket fare terminology | **Resolved (ADR-037):** ટિકિટ ભાડું = home-to-truck travel (`ticket_fare`) | Done |
| DR-A23 | Cash Credit vs term loan | **Resolved (ADR-041):** separate CC facility; interest-only P&amp;L via 5310; no EMI auto-reclass | Done (foundation); shared-vehicle CC allocation still open |
| DR-A24 | Online toll mechanism | Record mode + payment date; do not invent UPI/bank product details | Partial — mechanism detail open |

## Driver app (ADR-033)

Optional driver freight **write/echo on own loads** approved; commercial aggregates remain hidden.

## Architecture decisions accepted in 3.1A (see DECISIONS.md)

| ADR | Summary |
|-----|---------|
| ADR-022 | Parent trip + child loads; backfill legacy |
| ADR-023 | Config-driven distribution engine |
| ADR-024 | Double-entry journal foundation for Phase 4 |
| ADR-025 | Workbook investment basis ≠ auto capitalization |
| ADR-026 | Explicit vehicle/partner identity reconciliation on import |
| ADR-027 | Phase split 3.1B + 4A–4G before Phase 5 |
