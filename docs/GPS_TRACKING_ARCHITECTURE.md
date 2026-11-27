# GPS Tracking Architecture (Phase 6.1)

Provider-independent live vehicle tracking backend. **Driver smartphone GPS** is the initial source; dedicated hardware is a future source type.

## Principles

- Trusted associations come from the server (membership, device, driver assignment, trip, consent, entitlement).
- Client-supplied `company_id` is never trusted.
- No competing vehicle/trip entities — reuse fleet + trips.
- GPS distance is observational only; odometer/accounting mileage remains authoritative.
- No ETA, map matching, traffic, or ignition inference from phone GPS.
- Mobile end-to-end tracking is **not** claimed ready until prompt 02 implements collection UI.

## Tables

| Table | Purpose |
|-------|---------|
| `gps_tracking_consents` | Informed consent + policy version + withdrawal |
| `gps_tracking_sessions` | Start/pause/resume/stop lifecycle |
| `gps_location_points` | Historical points with client UUID + payload hash |
| `gps_vehicle_latest_locations` | Newest accepted point per vehicle |
| `gps_tracking_events` | Session/consent audit events |

## Lifecycle

1. Driver grants consent (`policy_version` must match server).
2. Registered sync device + assigned driver/vehicle + active trip (or `authorized_work`).
3. Session starts; locations batch-ingested with per-point ACKs.
4. Trip complete/cancel/verify, device revoke, reassignment, or consent withdrawal → session stops; further accepts rejected.
5. Owners read fleet latest/history; drivers track own session only.
6. Office staff / data operators do **not** auto-receive GPS permissions.

## Feature entitlement

`gps.tracking` is **available** (backend verified). Compatibility mode still cannot operationalize **planned** features (e.g. `eta.provider`). Purchased entitlement remains distinct from implementation availability.

## Related docs

- `GPS_API_CONTRACT.md`
- `GPS_PRIVACY_AND_CONSENT.md`
- `GPS_OFFLINE_SYNC.md`
- `GPS_REALTIME_BROADCASTING.md`
- `GPS_LOCATION_RETENTION.md`
- `MOBILE_GPS_HANDOFF.md`
