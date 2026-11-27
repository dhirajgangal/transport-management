# FASTag accounting (Phase 4E + 6.2A)

| Event | Journal |
|-------|---------|
| Recharge | Dr 1300 FASTag prepaid, Cr Cash/Bank |
| Wallet toll | Dr 5030 Toll expense, Cr 1300 |
| Aggregate toll (non-wallet funding) | Dr 5030 / Cr payment or 2600 — wallet not deducted |
| Refund | Reversal / approved refund class |

Wallet statement balance = known opening + wallet-affecting movements. Unknown opening stays unknown (`opening_balance_known=false`). Provider-verified balance is separate.

Duplicate toll vs already-posted trip toll expense → `fastag_toll_duplicate`.  
Phase 6.2A: optional connections + synthetic test provider; live bank APIs disabled. See `FASTAG_MANUAL_ENTRY_RULES.md`.
