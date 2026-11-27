# Driver advance settlement (Phase 4E)

ADR-031 / B-11: સિલક is an advance asset (1200), never automatic opex.

| Event | Journal |
|-------|---------|
| Issue | Dr 1200, Cr Cash/Bank |
| Utilize unposted expenses | Dr 5400, Cr 1200 |
| Utilize already-posted expenses | Dr 2600 reclass, Cr 1200 (no second expense) |
| Return unused | Dr Cash/Bank, Cr 1200 |
| Excess expenses | Dr 5400, Cr 2200 reimbursement payable |
| Pay reimbursement | Dr 2200, Cr Cash/Bank |

Operational settlement capture from Phase 3.1B remains; 4E adds journals.
