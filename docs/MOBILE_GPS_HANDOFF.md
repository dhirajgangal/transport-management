# Mobile GPS Handoff (Prompt 02 — future)

Backend Phase 6.1 contracts are ready. Phase 9 did not run Android or iOS background tracking. Do not claim that it did.

## Server contract already in place

| Concern | Route |
|---------|--------|
| Configuration and consent policy version | `GET /gps/configuration` |
| Grant and withdraw consent | `POST /gps/consents`, `POST /gps/consents/withdraw` |
| Session start, current, pause, resume, stop | `/gps/sessions` |
| Batch ingest with per-point ACK | `POST /gps/locations/batch` |
| Duplicate point | Same `client_location_uuid` and same payload hash → `duplicate` |
| Conflicting retry | Same uuid and a different payload → `conflict` |
| Out of order | Historical points are stored and must not replace a newer latest location |
| Latest location and history | `GET /gps/vehicles/{vehicle}/latest`, `GET /gps/vehicles/{vehicle}/history` |
| Trip route | `GET /gps/trips/{trip}/route` |
| Stop | Session stop, consent withdrawal, or device revocation. Ended sessions reject further live points |
| Subscription | Middleware `subscription:gps.tracking`. Expired companies are rejected. Pending local points stay queued |
| Device revocation | Sync device revocation rejects later ingest |

`B-GPS-01` retention days, `B-GPS-02` consent copy, and `B-GPS-03` map, ETA, and map-matching stay open. WebSocket delivery and a live map provider stay off.

## Required React Native work

1. Foreground and background location permissions on Android and iOS, with a visible tracking status. This was not exercised on a device in Phase 9.
2. OS tracking restrictions and battery-optimization disclosures (`B-GPS-02`).
3. Battery-aware sampling using server `illustrative_mobile_intervals` as guidance only.
4. Offline SQLite GPS queue with secure storage; ACK-driven dequeue (`docs/GPS_OFFLINE_SYNC.md`).
5. Secure token storage. Wipe upload rights on consent withdrawal.
6. App restart and network recovery without silent uploads after consent or session end.
7. Consent UI bound to `consent_policy_version` from `GET /gps/configuration`.
8. Session start, pause, resume, and stop. The driver can always stop.
9. Map rendering only after an approved provider (`B-GPS-03`).
10. Preserve the V2.1 design kit, premium icons, English, Hindi, Gujarati, and Light, Dark, and System themes.
11. Never show freight, profit, or party balances on driver GPS screens.

## Expo background location, when prompt 02 starts

Use the Expo location APIs only after the product approves background tracking copy.

- Android: request foreground first, then background, and declare the foreground service. Show a persistent notification while a session is active.
- iOS: request When In Use before Always. Background updates require the location background mode and the approved purpose string.
- If the user denies permission, show the denied state and do not start a session.
- On permission revoke or consent withdrawal, stop the session and mark queued points non-uploadable.
- Do not enable a map SDK, an ETA provider, or a WebSocket client in that same change.

## Non-goals until approved

- Live WebSocket client assuming Reverb is deployed.
- ETA, road routing, or map matching.
- Covert or off-duty tracking.
