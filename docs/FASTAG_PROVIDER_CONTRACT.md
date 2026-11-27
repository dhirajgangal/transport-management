# FASTag Provider Contract (Phase 6.2A)

Normalized DTO fields: provider code, account ref, external transaction id, tag id, registration (optional), plaza id/name, type, amount, currency, transaction/provider timestamps, original reference, status, evidence ref.

Types: toll, recharge, refund, reversal, adjustment, unknown.

Rules:

- Estimated toll ≠ actual bank deduction.
- Test-provider retrieve **must not** create journals (`journal_created_count=0`).
- External transaction ids scoped per company (+ connection when present).
- Manual accounts remain linkable to a future authorized connection without recreating the ledger.
