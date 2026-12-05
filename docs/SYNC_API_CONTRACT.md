# Sync API Contract (Phase 5)

Base: `/api/v1/sync`  
Auth: Sanctum bearer + verified tenant membership (`tenant` middleware)  
Header: `X-Sync-Device-Id` (required after registration for bootstrap/pull/push/attachments)  
Protocol: `1.0`  
Batch limit: **50** operations (`SyncPushService::MAX_BATCH`)  
Pull page size: max **100**

## Endpoints

| Method | Path | Purpose |
|--------|------|---------|
| POST | `/sync/devices` | Register / re-activate device |
| DELETE | `/sync/devices/{id}` | Revoke device (owner may revoke company devices; users revoke own) |
| GET | `/sync/bootstrap` | Role-scoped bootstrap + current cursor |
| GET | `/sync/pull?cursor=&limit=` | Incremental changes |
| POST | `/sync/push` | Batched operations |
| GET | `/sync/operations/{uuid}` | Fetch prior operation result (lost-response recovery) |
| GET | `/sync/conflicts` | Open conflicts for current user |
| POST | `/sync/conflicts/{id}/resolve` | Record resolution action |
| POST | `/sync/attachments` | Multipart receipt upload |

## Push request example

```json
{
  "operations": [
    {
      "operation_uuid": "11111111-1111-1111-1111-111111111111",
      "operation_type": "trip.create",
      "client_entity_uuid": "22222222-2222-2222-2222-222222222222",
      "payload": {
        "vehicle_id": 1,
        "driver_id": 1,
        "freight_amount": "5000.00"
      }
    },
    {
      "operation_uuid": "33333333-3333-3333-3333-333333333333",
      "operation_type": "trip_expense.create",
      "depends_on_operation_uuid": "11111111-1111-1111-1111-111111111111",
      "payload": {
        "trip_client_entity_uuid": "22222222-2222-2222-2222-222222222222",
        "expense_category_id": 1,
        "amount": "150.00",
        "expense_date": "2026-11-25"
      }
    }
  ]
}
```

## Push response shape

```json
{
  "success": true,
  "data": {
    "protocol_version": "1.0",
    "server_time": "2026-11-25T12:00:00+00:00",
    "transaction_boundary": "per_operation",
    "summary": {
      "applied": 1,
      "conflict": 0,
      "rejected": 0,
      "blocked_dependency": 1,
      "failed": 0,
      "replayed": 0
    },
    "results": [
      {
        "operation_uuid": "...",
        "status": "applied",
        "http_status": 200,
        "server_entity_id": 10,
        "entity_version": 1,
        "replayed": false
      }
    ]
  }
}
```

## Idempotency

- Same `operation_uuid` + same payload hash → previous result (`replayed: true`)
- Same UUID + different payload → `sync_idempotency_payload_conflict` (409 conflict record)
- Tenant unique: `(company_id, operation_uuid)`

## Allowlisted `operation_type` values

`trip.create`, `trip.start`, `trip.complete`, `trip.cancel`, `trip_load.create`, `diesel.create`, `trip_expense.create`, `vehicle_expense.enter`, `odometer.create`, `trip_advance.create`

## Rules applied to pushed operations (0.23.22)

- Same role and ownership rules as the online API. A driver's trip expense arrives `pending`.
- `payload.receipt_client_attachment_uuid` names a receipt the same user already uploaded.
- A business refusal is `rejected` (final); a server failure is `failed` and may be resent unchanged.
- A replayed answer carries the first outcome in `status`; `replayed` alone does not mean applied.

## Error codes (selected)

| Code | Meaning |
|------|---------|
| `sync_device_required` | Register device first |
| `sync_device_revoked` | Device revoked |
| `sync_batch_too_large` | >50 ops |
| `sync_operation_not_allowed` | Not in offline allowlist |
| `sync_dependency_missing` | Parent record or receipt not on the server |
| `sync_reference_missing` | A referenced record was not found |
| `sync_validation_failed` | Entry failed the online validation rules |
| `sync_forbidden` | Role or ownership does not allow the entry |
| `sync_dependency_blocked` | Parent missing / not applied |
| `sync_idempotency_payload_conflict` | UUID reused with different body |
| `sync_stale_version` | Optimistic concurrency failure |
| `sync_active_trip_conflict` | Overlapping in-progress trip |
| `sync_cursor_expired` | Rebootstrap; keep pending local ops |
| `period_locked` | Closed accounting period |

## Retry behavior

1. Prefer `GET /sync/operations/{uuid}` after lost responses  
2. Or re-POST identical push payload  
3. Blocked children: wait for parent `applied`, then retry same UUID+payload  
4. Never invent a new UUID for a successful/applied operation
