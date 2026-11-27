# Driver financial ledger (Phase 4E)

`GET /api/v1/accounting/drivers/{id}/financial-ledger` returns advances, compensation entries, and salary records for one driver.

Balances remain separate:

1. Advance asset  
2. Salary payable  
3. Compensation payable  
4. Reimbursement payable  

No automatic offset without approved policy. Drivers may view **own** ledger only; owners/staff with permissions see any company driver. Never expose other drivers or company profit.
