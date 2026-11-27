# FASTag Provider Architecture (Phase 6.2A)

## Entities

| Table | Role |
|-------|------|
| `fastag_providers` | Catalog (manual/custom/test + planned banks) |
| `fastag_connections` | Optional company↔provider link; encrypted credentials |
| `fastag_accounts` | Financial wallet ledger (existing; connection nullable) |
| `fastag_vehicle_mappings` | Effective-dated vehicle/tag/account links |
| `fastag_sync_runs` | Retrieve/discover audit (journals_created=0 in 6.2A) |
| `fastag_reconciliation_links` | Stub for 6.2B |
| `fastag_transactions` | Single financial ledger (+ source/granularity) |

## Adapter interface

`FastagProviderAdapter`: verify, discover accounts/mappings, retrieve transactions/balance, capabilities.

**Implemented:** `TestFastagProvider` (synthetic).  
**Not implemented:** live HDFC/ICICI/SBI/etc. — catalog rows `planned`, connections rejected with `fastag_live_api_disabled`.

No portal scraping. No banking passwords in plaintext. Credentials encrypted at rest; API never returns ciphertext or decrypted secrets.
