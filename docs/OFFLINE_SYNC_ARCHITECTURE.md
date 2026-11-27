# Offline Sync Architecture (Phase 5)

Protocol version: **1.0**  
Server is authoritative. Offline calculations are provisional until validated by the server.

## Goals

- Authorized device registration / revocation
- Role-scoped bootstrap
- Incremental pull with durable cursors (`sync_change_log.id`)
- Batched push of allowlisted operational operations
- Client UUIDs, operation UUIDs, entity maps, tombstones
- Dependency-aware processing, conflict records, attachment retries
- Phase 6 entitlement hooks (no billing implemented)

## Tables

| Table | Purpose |
|-------|---------|
| `sync_devices` | Tenant + user device registration; revoke links optional Sanctum PAT |
| `sync_operations` | Permanent operation UUID + payload hash + result |
| `sync_entity_maps` | Client entity UUID → server id + entity version |
| `sync_change_log` | Durable ordered change feed (cursor = id) |
| `sync_conflicts` | Machine-readable conflicts; no silent LWW for financial/critical ops |
| `sync_attachment_uploads` | Client attachment UUID + checksum + private attachment link |

## Push transaction boundary

**Per operation** (documented in push response `transaction_boundary: per_operation`).  
A mixed-success batch can apply some operations and reject/block others. Child ops depending on a failed/missing parent remain `blocked_dependency` until the parent is `applied`, then retry with the same operation UUID + payload.

## Allowlist

See `SyncOperationType`. Journals, settlements, capital adjustments, monthly closing, and distribution posting are **never** accepted via sync.

## Cursors

- Pull uses `cursor` = last consumed `sync_change_log.id`
- Invalid / missing / aged (>30 days) cursors → `sync_cursor_expired` with `rebootstrap: true` and `preserve_pending_operations: true`
- Rebootstrap must **not** discard client pending unsynced operations

## Role isolation

- Drivers: assigned vehicles/trips only; commercial fields stripped from bootstrap/pull payloads
- Staff/owner: operational masters + open trips; no unrestricted partner capital / private ledgers in sync feeds
- Cross-tenant device/operation access fail closed

## Related docs

- `SYNC_API_CONTRACT.md`
- `SYNC_CONFLICT_RESOLUTION.md`
- `SYNC_SECURITY.md`
- `OFFLINE_ATTACHMENT_PROTOCOL.md`
- `MOBILE_SQLITE_HANDOFF.md`
- `SUBSCRIPTION_OFFLINE_POLICY.md`
