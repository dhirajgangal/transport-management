# Mobile sync integration guide

Server contract: `docs/SYNC_API_CONTRACT.md`. Protocol `1.0`. The client loop is implemented in `mobile/src/sync/protocol.ts`. Persistence stays closed until SQLCipher is verified. See `docs/MOBILE_OFFLINE_ARCHITECTURE.md`.

## Order

1. Register with `POST /api/v1/sync/devices`. Keep the returned device id.
2. Send `X-Sync-Device-Id` on bootstrap, pull, push, and attachment upload.
3. If there is no cursor, call `GET /api/v1/sync/bootstrap`.
4. Call `GET /api/v1/sync/pull?cursor=&limit=` until `has_more` is false. Page size maximum is 100.
5. Push `pending_operations` in dependency order, at most 50 per request, to `POST /api/v1/sync/push`.
6. Upload `pending_attachments` after the parent entity has a server id.
7. Store `next_cursor` only after the page is applied locally.

## Idempotency and identity

`operation_uuid` is the idempotency key, unique per company. The same uuid and the same payload hash return the previous result with `replayed: true`. The same uuid and a different payload return `sync_idempotency_payload_conflict`. Do not mint a new uuid after `applied`.

`client_entity_uuid` is the temporary id. The push result `server_entity_id` fills `id_map`. A child operation references the parent with `depends_on_operation_uuid` or the parent `client_entity_uuid`. If the parent is not `applied`, the child comes back `blocked_dependency`. Retry the same child uuid after the parent lands.

## Conflicts, tombstones, cursors

`sync_stale_version` and open rows from `GET /api/v1/sync/conflicts` stay on device until `POST /api/v1/sync/conflicts/{id}/resolve`. Do not silently keep the client copy.

Pull tombstones remove or hide the cached entity. Apply them before later upserts in the same page.

`sync_cursor_expired` means drop the cursor and bootstrap again. Keep `pending_operations`.

## What sync must not bypass

The server re-checks membership, permission, subscription entitlement, and accounting period locks. A queued `vehicle_expense.enter` stays a draft. It does not post a journal. `period_locked` is a rejection, not a local success.

Subscription expiry blocks operational push and pull. `pending_ops_preserved_on_entitlement_change` is true on the bootstrap subscription block. The client keeps the queue and shows it as not sent.

## Recovery

After a lost response, `GET /api/v1/sync/operations/{uuid}` returns the stored result. Re-posting the identical body is also safe.
