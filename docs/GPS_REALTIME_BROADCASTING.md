# GPS Realtime Broadcasting (Phase 6.1)

## Implemented

- Private channel contract: `private-gps.company.{companyId}.vehicle.{vehicleId}`
- Event: `gps.location.updated` (`VehicleLocationUpdated`) — minimal payload (ids, lat/lng, recorded_at, status, source).
- Authorization in `routes/channels.php`: verified membership + `gps.tracking` entitlement + `gps.read` (or driver’s own vehicle session).
- Dispatch only after successful DB commit (`DB::afterCommit`).
- Coalescing via cache key (`gps.broadcast.coalesce_seconds`, default 5).
- Config flag `GPS_BROADCAST_ENABLED` (default **false**).

## Not claimed deployed

This environment does **not** claim live WebSocket/Reverb/Pusher delivery unless `BROADCAST_CONNECTION` is configured and verified in that deployment. Default `BROADCAST_CONNECTION=log`.

## Polling fallback

`GET /gps/vehicles/{id}/latest` — clients should poll when broadcast is disabled or disconnected. Suggested interval ≈ `stale_after_seconds / 2` (technical, not a business SLA).

## Revocation

Channel auth re-evaluates membership/entitlement/permission on each subscribe/auth. Access loss denies reauthorization; clients must terminate connections and fall back to polling or stop.
