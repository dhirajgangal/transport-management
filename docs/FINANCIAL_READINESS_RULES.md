# Financial readiness rules (Phase 4F)

Extends Phase 4E `FinancialReadinessService` with period-scoped checks:

| Code | Severity | Notes |
|------|----------|-------|
| `missing_freight_amounts` | blocker | Missing freight not treated as zero |
| `incomplete_operational_trips` | warning | Ops incomplete |
| `reconciliation_failed` | blocker | Journal integrity |
| `trial_balance_unbalanced` | blocker | Period TB |
| `closing_finalization_policy_pending` | blocker | DR-A16 |
| `revenue_recognition_policy_pending` | warning | DR-A05/A06 |
| `distribution_posting_policy_blocked` | info | DR-A01/A09/A17/A18 |
| `unknown_loan_breakdowns` | blocker | From 4E / DR-A08 |

Outstanding balances are not automatic closing errors.
