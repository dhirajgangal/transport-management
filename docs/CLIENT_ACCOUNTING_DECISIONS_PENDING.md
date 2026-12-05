# Client / accountant decisions still pending (Phase 4F gate)

Recommendations below are **not approvals**.

| ID | Question | Options (summary) | Blocks | Recommendation (non-binding) |
|----|----------|-------------------|--------|------------------------------|
| DR-A05 | Revenue recognition date? | Departure / completion / verify / invoice | Auto recognition; cross-month | Client confirmed 5 Dec: after delivery (ADR-070); not implemented |
| DR-A06 | Cross-month trip assignment? | Ops month / accounting month / split | 4F period views | Client confirmed 5 Dec: trip-start month for business reporting (ADR-070) |
| DR-A08 | Unknown EMI P/I? | Schedules / keep pending | Interest expense | Keep `loan_breakdown_pending` |
| DR-A11 | Acquisition capitalization? | Asset vs expense split of basis | Capitalize journals | Keep `capitalization_policy_blocked` |
| DR-A01 | Negative partner balances? | Carry / cash / capital adjust | Distribution posting | Keep posting blocked |
| DR-A09 | Remuneration classification? | Expense / appropriation / drawing | Distribution posting | Keep posting blocked |
| DR-A16 | When is a month final? | Ops complete / all freight known / CA sign-off | **Final closing** | Keep `closing_policy_blocked` |
| DR-A17 | Rounding remainder? | Last member / largest share | Distribution posting | Provisional last-member in calc only |
| DR-A18 | Group vs vehicle exclusivity? | Prevent dual schemes | Distribution / group reports | Flag conflicts; no auto dual post |

## Safeguards preserved

- `distribution_posting_policy_blocked`
- `capitalization_policy_blocked`
- `loan_breakdown_pending`
- `closing_policy_blocked`
