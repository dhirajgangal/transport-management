# Vehicle loan management (Phase 4E)

## Implemented

- `vehicle_loans` master with outstanding principal tracking.
- Optional `loan_installments` schedule rows (no invented amortization).
- `loan_payments` for disbursement and EMI.
- Disbursement: Dr Bank/Cash, Cr 2500 Vehicle loan liability.
- EMI with complete breakdown: Dr 2500 (principal), Dr 5300 (interest), Cr Cash/Bank.
- Missing principal/interest: evidence stored with `breakdown_status=pending`; posting blocked (`loan_breakdown_pending` / DR-A08).
- Partner-paid EMI requires explicit `partner_funding_classification` (no auto equity).

## Not invented

- Amortization schedules without complete terms.
- Automatic interest accrual before payment.
- DR-A11 acquisition capitalization links.
