# GPS Location Retention (Phase 6.1)

## Defaults

- `GPS_RETENTION_DAYS` — unset/null by default (no indefinite production retention claimed as approved policy).
- `GPS_RETENTION_PURGE_ENABLED=false` by default.
- Scheduler runs `gps:purge-locations` daily but is a no-op until both enabled and days configured.

## Authorized deletion

Owners with `gps.manage` may call `POST /gps/retention/purge` with an explicit `before` cutoff. Audited without coordinate payloads.

## Pending approval

Production retention duration and legal hold exceptions require commercial/privacy sign-off (blocker B-GPS-01).
