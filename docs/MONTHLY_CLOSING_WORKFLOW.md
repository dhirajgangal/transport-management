# Monthly closing workflow (Phase 4F)

## Status

Implemented as a **prepare → validate → calculate → review → finalize-attempt** workflow.

**Final production closing is not enabled** while DR-A16 (and related) remain unresolved.  
`POST /api/v1/monthly-closings/{id}/finalize` returns `closing_policy_blocked`.

## Entities

| Table | Purpose |
|-------|---------|
| `monthly_closings` | Company-scoped closing run for an accounting period |
| `monthly_closing_checks` | Machine-readable readiness issues |
| `financial_report_snapshots` | Preview/final report payloads (immutable when finalized) |
| `accounting_periods` | Existing period lock (`open` / `soft_closed` / `locked`) |

## Rules

1. Vehicle/group report review does **not** lock the company period.
2. Final close re-validates readiness; unresolved policies block finalize.
3. Technical period lock remains available via `POST /accounting/periods/{id}/lock` for Case L / ops protection.
4. Distribution journal posting remains blocked (`distribution_posting_policy_blocked`).
5. Outstanding receivables/payables/valid advances are **not** automatic closing errors.

## Permissions

- `accounting.close`, `accounting.review`, `period.lock` (owner)
- Drivers denied
