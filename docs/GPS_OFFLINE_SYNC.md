# GPS Offline Sync (Phase 6.1)

Reuses Phase 5 device registration (`sync_devices`) and header `X-Sync-Device-Id`.

## Batch ingest

- Client-generated `client_location_uuid` per point.
- Same UUID + same payload hash → `duplicate` ACK (safe retry).
- Same UUID + different payload → `conflict` ACK (no silent overwrite).
- Out-of-order historical points accepted into history but **must not** overwrite newer `gps_vehicle_latest_locations`.
- Partial batch failure: per-point statuses in response.
- Ended/paused/revoked sessions: points may be recorded as `rejected` with `gps_session_not_accepting` so clients can ACK and clear queue — never silently upload as live after consent withdrawal.

## Mobile local queue requirements (prompt 02 — not implemented here)

- Persist queue in encrypted SQLite until ACK.
- On consent withdrawal / session stop: mark queued points non-uploadable; keep recoverable for user visibility until purged per retention policy.
- Do not use client timestamps alone to bypass authorization.
- Preserve pending ops across subscription expiry (same Phase 5/6 rule); server rejects unentitled uploads with machine-readable codes.
