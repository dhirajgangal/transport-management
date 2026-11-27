# Mobile sync failure recovery

| Outcome | Client behavior |
|---------|-----------------|
| Network drop after the server may have applied the operation | Retry the same `operation_uuid` and payload. Do not mint a new uuid. |
| `replayed: true` | Mark the local row applied. |
| `blocked_dependency` | Keep the child uuid and retry after the parent is applied. |
| `sync_idempotency_payload_conflict` or `sync_stale_version` | Keep the row as conflict. Do not overwrite the server. |
| `sync_cursor_expired` | Drop the cursor and bootstrap again. Keep pending operations. |
| Validation rejection | Stop retrying that payload. |
| Token expiry | Pause sync. Keep the queue. Resume only after the same user and company sign in again. |
| Subscription denial | Pause prohibited pushes. Keep the queue. |
| Device revocation | Stop sync for that device id. |
| Logout or company switch | Quarantine with `UPDATE`. Do not delete. |

A local commit that throws does not advance the cursor.
