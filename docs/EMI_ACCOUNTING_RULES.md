# EMI accounting rules (Phase 4E)

| Scenario | Journal |
|----------|---------|
| Disbursement to company bank | Dr Bank, Cr 2500 |
| EMI with known P/I | Dr 2500 principal, Dr 5300 interest, Cr Cash/Bank |
| EMI without breakdown | Store evidence; **no journal** (`loan_breakdown_pending`) |
| Partner-paid EMI | Requires funding classification; do not auto-post as capital |

Principal repayment is never operating expense. Duplicate posts prevented via `financial_source_postings`.
