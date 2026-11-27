# Sync Conflict Resolution (Phase 5)

## Principles

- No silent last-write-wins for financial or critical operational records
- Server entity versions via `sync_entity_maps.entity_version`
- Conflicts stored in `sync_conflicts` with machine-readable codes and supported resolution actions
- Financial conflicts require authorized **review** (API rejects non-review resolution for `financial_*` codes)
- Never expose another tenant’s record details in conflict payloads

## Detected conflicts

| Code | Trigger | Suggested actions |
|------|---------|-------------------|
| `sync_stale_version` | `expected_entity_version` ≠ server map version | `pull_latest`, `discard_local`, `review` |
| `sync_active_trip_conflict` | Overlapping `in_progress` vehicle trip | `complete_or_cancel_existing`, `review` |
| `sync_trip_state_conflict` | Invalid lifecycle transition | `review` |
| `sync_idempotency_payload_conflict` | Same op UUID, different payload | `retry_with_new_uuid`, `review` |
| `period_locked` | Closed/soft-closed period write | `wait_for_reopen`, `review` |

## API

- `GET /api/v1/sync/conflicts` — open conflicts for the authenticated user/company
- `POST /api/v1/sync/conflicts/{id}/resolve` body: `{ "resolution_action": "pull_latest" }`

Resolution records the chosen action and audit event. It does **not** auto-mutate business entities unless a future authorized workflow is explicitly implemented.
