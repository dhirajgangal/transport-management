# FASTag Manual Entry Rules (Phase 6.2A)

## Account creation

- No provider connection required.
- `wallet_scope`: `individual` | `shared`.
- `opening_balance_known=false` preserves **unknown** opening (do not invent zero as verified).
- Distinguish **calculated** wallet balance vs **provider_verified_balance**.

## Journals (unchanged economics)

| Event | Journal |
|-------|---------|
| Recharge | Dr 1300 / Cr Cash-Bank — **not** an expense |
| Wallet toll | Dr 5030 / Cr 1300 |
| Aggregate toll (`funding_source=payment_account`) | Dr 5030 / Cr payment GL — **no** wallet deduction |
| Aggregate toll (`funding_source=liability`) | Dr 5030 / Cr 2600 |
| Aggregate toll (`funding_source=wallet`) | Same as wallet toll |
| Direct online toll | Existing `OnlineTollPaymentService` |
| Liability settlement | Dr 2600 / Cr payment — no re-expense |
| Toll refund | Dr 1300 / Cr 5030 |

## Aggregates

- Granularity: `trip_aggregate` | `daily_aggregate`.
- Plaza details optional.
- Preserve vehicle/trip/date, amount, funding source, evidence.
- Do not auto-deduct wallet unless `funding_source=wallet`.

## Source metadata

- `source`: manual | statement_import | bank_api
- `granularity`: individual_transaction | trip_aggregate | daily_aggregate
- Idempotency: `client_uuid` + external id scope
