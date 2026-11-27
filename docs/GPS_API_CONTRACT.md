# GPS API Contract (Phase 6.1)

Base: `/api/v1/gps/*`  
Auth: Sanctum + tenant membership  
Headers: `X-Company-Id`, `X-Sync-Device-Id` (required for session start / ingest)  
Feature middleware: `subscription:gps.tracking`

| Method | Path | Permission | Notes |
|--------|------|------------|-------|
| GET | `/gps/configuration` | authenticated + entitlement | Technical thresholds; illustrative mobile intervals |
| POST | `/gps/consents` | `gps.track` | Informed consent; policy version match |
| POST | `/gps/consents/withdraw` | consenting user | Stops open sessions; no remote override |
| POST | `/gps/sessions` | `gps.track` | Start session |
| GET | `/gps/sessions/current` | track/read | Current open session |
| POST | `/gps/sessions/{id}/pause` | own session | |
| POST | `/gps/sessions/{id}/resume` | own session | Re-checks consent + device |
| POST | `/gps/sessions/{id}/stop` | own or `gps.manage` | |
| POST | `/gps/locations/batch` | `gps.track` | Max batch from config; per-point ACK |
| GET | `/gps/vehicles` | `gps.read` | Fleet latest locations |
| GET | `/gps/vehicles/{id}/latest` | `gps.read` / own driver | Polling fallback |
| GET | `/gps/vehicles/{id}/history` | `gps.history` | Paginated; range capped |
| GET | `/gps/trips/{id}/route` | history / own driver | Trip route points |
| POST | `/gps/retention/purge` | `gps.manage` | Explicit before-cutoff delete |

Amounts/coords serialized as strings where monetary conventions apply; coordinates as decimal strings.

Machine-readable denials include: `gps_consent_required`, `gps_forbidden`, `subscription_feature_denied`, `saas_feature_not_operational`, `gps_session_not_accepting`, `gps_uuid_payload_conflict`.
