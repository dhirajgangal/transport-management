# FASTag Sync Engine (Phase 6.2B / clarified 6.3)

`FastagSyncEngine` runs **manual** sync against registered adapters (synthetic `TestFastagProvider` only).

## Behaviour

- Entitlement: `fastag.sync.synthetic` (**available**, non-production test adapters only)
- `fastag.auto_sync` / `fastag.live_sync` remain **planned** — not a customer live-bank product
- Connection must be verified
- Connection-level `sync_cursor` + `lockForUpdate` / `sync_locked_at` prevent duplicate jobs
- Paginated retrieve → durable stage → advance cursor
- `journal_created_count` always 0 from sync
- Idempotency key on sync runs
- Retry/backoff foundation via run history + error fields (no live rate-limit partner yet)

## APIs

- `POST /accounting/fastag/connections/{id}/sync`
- `GET /accounting/fastag/sync-runs`

**Do not claim live bank synchronization is operational. Do not advertise synthetic sync as live bank integration.**
