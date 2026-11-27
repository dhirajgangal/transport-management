# Excel requirements analysis (Phase 3.1A)

Analysis of five customer accounting workbooks against TransportPro Phases 0–3. Workbooks are confidential and gitignored under `references/accounting/`. Formula evidence: `docs/EXCEL_FORMULA_MAPPING.md`.

## Workbooks inspected

| File | Role | Key worksheets |
|------|------|----------------|
| `ANJANI SOFTWARE APPLICATION (1).xlsx` | Fleet master (shares, capital, drivers) | SHARE PERCENTAGE, DRIVER DETAIL, CAPITAL |
| `GJ-14-AT-9510.xlsx` | Single-vehicle ops + P&L + loan + capital | Monthly sheets, મૂડી-ખર્ચ, નફાની વહેચણી, LOAN |
| `5210.xlsx` | Single-vehicle ops + P&L (+ FASTag column) | Monthly + વાર્ષિક નફો |
| `GJ-14-AT-4680.xlsx` | Single-vehicle ops + capital | Monthly + મૂડી રોકાણ + વાર્ષિક નફો |
| `અંજની રોડ વેઝ.xlsx` | Multi-vehicle group ops + combined distribution | Monthly fleet sheet, વાર્ષિક નફો, ભાડું-ટોલ, others |

## Requirements extracted

### A. Operations / trips

| Requirement | Evidence | Status vs Phase 3 |
|-------------|----------|-------------------|
| One round trip with multiple loadings / freights | 9510 JULY M3=`E3+E4-…`; fleet OCT consecutive freight rows | **Missing** — single `trips.freight_amount` / one `party_id` |
| Multiple parties per trip | Column “ભાડું કોની પાસેથી” per load row | **Missing** |
| Multiple stops | Route text spans load rows | **Partial** — origin/destination only |
| Fixed / per-ton / per-bag freight | Materials + qty in sheets; calc mostly pre-entered | **Partial** — qty/unit on trip; no freight modes / server calc matrix |
| Configurable units | Material column | **Partial** |
| Server-side freight calculation | Needed for integrity | **Missing** |
| Load-wise receivables | Party per load row | **Missing** (no ledgers yet either) |
| Shared trip expenses / diesel across loads | Expense on first row of multi-load group | **Missing** model |
| Trip contribution = freight − cash exp − diesel − other (− FASTag) | M / K columns | **Partial** — profit preview ignores cash-exp semantics + FASTag |
| Cross-month trips | Departure month ≠ return month rows | **Partial** — dates exist; accounting period rule open |
| Separate operational vs accounting dates | Departure vs return vs month sheet | **Requires approval** |

### B. Partners / groups / capital

| Requirement | Evidence | Status |
|-------------|----------|--------|
| Individual partners | Master SHARE sheet | **Partial** — `partners` master exists |
| Organization / business partners | Capital labels include business names | **Missing** partner_type |
| Joint partner accounts | Same beneficiary in remun + residual | **Requires architecture** |
| Per-vehicle profit % (configurable, historical change) | 9510 MARCH 50/15/15/20 vs JULY remun+residual | **Partial** — `vehicle_partners` profit % only; no staged schemes |
| Vehicle group combined P&L | Fleet workbook | **Missing** |
| Effective-dated group membership | Implied by fleet composition | **Missing** |
| Ownership % vs profit % vs capital | Separate capital sheet vs share % | **Partial** — share_type exists; capital missing; B-08 open |
| Capital contributions / withdrawals | 4680 મૂડી રોકાણ | **Missing** |
| Identity reconciliation Z vs AT 4680 | Master `GJ 14 Z 4680` vs file `GJ-14-AT-4680` | **Requires client approval** |

### C. Distribution

| Requirement | Evidence | Status |
|-------------|----------|--------|
| Direct % allocation | 9510 MARCH | **Missing** engine |
| Remuneration then residual | 9510 JULY/OCT, 5210, 4680, fleet | **Missing** |
| Equal residual split | 5210 `/4`, 4680 `/2`, fleet `/4` | **Missing** |
| Signed negative allocations | OCT negatives | **Missing** |
| Vehicle-specific schemes over time | Scheme changes across months | **Missing** |
| Group distribution without double-counting vehicle books | Fleet sheet | **Missing** + policy |

### D. Accounting / cash

| Requirement | Evidence | Status |
|-------------|----------|--------|
| Party receivables / payment mode | બાકી/રોકડું/Onlion | Phase 4 **not started** |
| Partial payment allocation | Implied by running balances in process | **Missing** |
| Pump payables | Diesel credit practice (PDF + ops) | Diesel ops exist; **no ledger** |
| FASTag recharge vs toll | FASTag columns; ભાડું-ટોલ sheet | **Missing** |
| Driver salary | Monthly salary lines; DRIVER DETAIL baselines | Salary field on driver; **no payroll posts** |
| Loan EMI | LOAN sheet installments | **Missing**; P/I unknown |
| Month lock / annual rollup | વાર્ષિક નફો sheets | **Missing** |
| Incomplete vs finalized month | Partial NOV sheets | **Requires approval** — do not treat draft as final loss |

### E. Reporting measures needed

1. Trip contribution  
2. Individual vehicle accounting profit  
3. Vehicle group accounting profit  
4. Workbook-style distributable result  
5. Cash flow  
6. Partner remuneration  
7. Residual P/L allocation  
8. Partner capital balance  
9. Partner current account  
10. Monthly/annual distribution reports  

All **Missing** as formal reports (only trip profit preview exists).

## Import implications

Historical Excel is the migration source of truth for opening balances, capital, and scheme history. Requires audited import (see `EXCEL_IMPORT_STRATEGY.md`) — **not** executed in 3.1A.
