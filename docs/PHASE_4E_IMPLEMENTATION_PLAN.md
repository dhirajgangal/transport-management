# Phase 4E implementation plan

**Status:** Implemented at Phase 4E gate (see `docs/API_PROGRESS.md`). Capture foundations from 3.1B + ADR-037 preserved.

## Goals

1. Driver compensation **journal posting** from approved entries (days × rate snapshots) — no second P&L hit via expense categories (B-DRV-03).
2. Driver advance settlement journals per ADR-031 / B-11 (issue, utilize, return, reimbursement).
3. Monthly salary runs distinct from daily allowance / daily-rate wages / trip advances.
4. FASTag wallet recharge vs toll expense separation.
5. Loan EMI logs without inventing principal/interest splits (DR-A08).

## Must preserve

- ADR-037: seed defaults ₹900 / ₹1400; **no 7-day max**; BCMath; do not invent day-counting inclusivity.
- ADR-034: compensation and shared expenses once per parent trip.
- Historical compensation entry snapshots immutable.

## Out of scope until approved

Frontend driver UI (prompt 02), statutory salary entitlement inventions, automatic freight recognition (DR-A05/A06).
