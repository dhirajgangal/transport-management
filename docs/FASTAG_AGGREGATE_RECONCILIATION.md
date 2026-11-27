# FASTag Aggregate Reconciliation

Many-to-one: individual staged tolls → existing trip/daily aggregate manual entry.

Example: manual ₹1360 absorbs 350+420+280+310 → difference 0 → **additional expense 0**.

## Rules

- Consistent account / vehicle evidence
- One active allocation per staged transaction (unique constraint + locks)
- Allocations cannot exceed aggregate amount
- Partial matches / non-zero differences → `review_required` (no auto journal adjust)
- Unrelated equal totals never auto-match

API: `POST /accounting/fastag/reconciliation/allocate-aggregate`
