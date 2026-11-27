# FASTag Wallet Reconciliation

`GET /accounting/fastag-accounts/{id}/balance-reconciliation`

Uses: known opening (if any), recharges, wallet-funded tolls, refunds, adjustments, provider-verified balance.

- Unknown opening **not** treated as zero → calculated closing stays null
- Provider-verified balance never manufactured from manuals
- Shared wallet: account balance ≠ vehicle-wise toll expense
