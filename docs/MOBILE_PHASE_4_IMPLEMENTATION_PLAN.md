# Mobile Phase 4 implementation plan

Status: **implemented, at the human approval gate**. Native visual approval is pending. The only PHP change is import order in one existing test. OpenAPI stays 0.19.5. `transportpro` was not wiped.

## What shipped

- Accounts destination for owner and office staff who have `accounting.read`. Drivers have no Accounts tab.
- Chart of accounts, journal list, period list, and payment accounts.
- Cash and bank transfer through `POST /accounting/payment-account-transfers`, with confirmation and a stable idempotency key until success.
- Party and pump ledgers with `from` and `to` filters. Debit and credit are both shown.
- Party receipts and pump payments. An allocation is sent only when the document id and the amount are both filled.
- Driver compensation entries and accrual when `driver_compensation.manage` is present. Amounts come from the API.
- Advance settlement read for `trips.commercial.read`.
- Vehicle fixed expense drafts. Posting stays closed (B-21). Staff who can enter but cannot post open the draft form.
- Vehicle loans saved with `terms_complete` false. Principal and interest are not estimated.
- Cash credit facility create and list. Shared multi-vehicle interest is not posted (B-19).
- Partner capital contribution and withdrawal. Distribution posting stays closed.
- Vehicle acquisition list. Capitalization is not called (B-14).
- FASTag wallets, manual recharge, toll entry, statement import of CSV or XLSX, and staged reconciliation rows. Live bank sync stays off. Imports are not auto-posted. Toll reversal is not offered (ADR-053).

## Still blocked

Automatic freight recognition (DR-A05, DR-A06, B-12). Final monthly profit (B-02). EMI split estimation (B-15). Shared cash-credit interest (B-19). Annual insurance and tax posting (B-21). Partner distribution (B-03, B-08, B-16). Vehicle capitalization (B-14). Live FASTag banks (B-FASTAG-01). Toll reversal (B-FASTAG-04, ADR-053). Salary payment and EMI payment forms are not on these screens. Cash-credit drawdown and repayment history screens are not on these screens. Refunds and aggregate tolls are not separate forms.

## Gate

Stop for human approval. Do not start `docs/MOBILE_PHASE_5_IMPLEMENTATION_PLAN.md`.
