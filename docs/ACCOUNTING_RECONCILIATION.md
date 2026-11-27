# Accounting reconciliation (Phase 4A)

`GET /api/v1/accounting/reconciliation` (permission `accounting.reconcile` / `accounting.manage`).

Checks:

- Total debits = total credits
- Journal-level unbalanced rows
- Orphan lines (account company mismatch)
- Duplicate source postings
- Broken reversal links
- Inactive accounts that still have lines

Response status `verified_synthetic` means engine integrity on current tenant data — **not** a claim that customer books are complete or historically reconciled.
