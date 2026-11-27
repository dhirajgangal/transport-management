# Phase 4B implementation plan — DONE (gate)

## Goals (shipped)

1. Load-wise receivables via **explicit** recognize only (auto blocked — DR-A05/A06)
2. Pump payables from verified diesel (credit vs cash; cash needs `payment_account_id`)
3. Party receipts / pump payments with partial allocation + reverse
4. Party/pump ledger statements + payment-account statements + transfers
5. Purchase ≠ payment and invoice ≠ receipt double-count protections
6. Cases A–G automated in `LedgersReceiptsPaymentsTest`

## Still open (not invented)

- DR-A05 / DR-A06 — automatic freight recognition remains disabled
- DR-A14 — allocation policy stays explicit (no FIFO auto-allocate)
- ADR-017 production cutover of all historical master openings (preview/post only)

## Out of scope (next phases)

Capital (4C), distribution (4D), loans/FASTag/salary journals (4E), month close/Excel (4F), import (4G).
