# Sync Security (Phase 5)

## Enforced controls

- Verified company membership via `tenant` middleware (never trust client `company_id` alone)
- Authenticated Sanctum user + active account
- Explicit sync device context (`X-Sync-Device-Id` or token-linked active device)
- Device revocation blocks bootstrap/pull/push
- Operation allowlist (no generic model write API)
- Existing domain permission checks inside `SyncOperationExecutor`
- Tenant scopes on all sync tables / change log / conflicts
- Rate limits: sync group 60/min; push 30/min; attachments 20/min
- Batch size ≤ 50
- Audit events: `sync.device.registered`, `sync.device.revoked`, `sync.push.batch`, `sync.attachment.stored`, `sync.conflict.resolved`
- Accounting period writable guards for dated operational writes
- Driver feeds strip freight/profit/balances; driver-visible change log only

## Device lifecycle

1. Mobile login issues Sanctum PAT  
2. `POST /sync/devices` binds `device_uuid` (+ optional PAT id when real token exists)  
3. Revoke sets status `revoked` and deletes linked PAT when present  

## Future mobile client requirements (not implemented in Phase 5)

Documented for prompt 02 handoff in `MOBILE_SQLITE_HANDOFF.md`:

- Encrypt local SQLite at rest  
- Secure token storage (Keychain / Keystore)  
- Company switch must not silently drop pending ops  
- Logout must quarantine pending ops for recovery UI  
- Revalidate entitlements on every sync (Phase 6)
