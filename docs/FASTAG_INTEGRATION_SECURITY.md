# FASTag Integration Security (Phase 6.2A–6.2B)

- Verified tenant membership; tenant-scoped accounts/mappings/connections/imports/staged rows.
- Permissions: `fastag.read` / `fastag.manage` / `fastag.import` / `fastag.reconcile` (drivers: none).
- Credentials: Laravel `Crypt` ciphertext + fingerprint only; revoke clears ciphertext; sync lock token hidden.
- Statement files on private local disk under `company_{id}/fastag_statements/`; original bytes unchanged.
- Secrets never in logs, responses, or git.
- Super Admin: no unrestricted tenant banking credentials.
- Drivers: no shared wallet balances / bank configuration / company financial FASTag data / statement import / reconciliation.
- Supporting evidence paths private.
- Connection revoke + import/sync/recon actions audited.
- Auto journal posting disabled by default; approve posting requires explicit permission + period writability.
