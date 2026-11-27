# FASTag Multi-Account Mapping (Phase 6.2A)

- Shared wallet: `wallet_scope=shared`, multiple `fastag_vehicle_mappings`.
- Individual wallet: one primary vehicle (+ historical mappings).
- Issuer/account changes: close prior mapping (`effective_to`), open new row — never overwrite history.
- **B-10:** never match vehicles by registration suffix alone (`vehicle_registration_suffix` prohibited).
- Ambiguous shared-wallet vehicle identity → future review queue (6.2B); not auto-assigned.
