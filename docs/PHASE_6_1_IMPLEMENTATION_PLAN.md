# Phase 6.1 Implementation Plan — GPS Tracking

**Status:** Implemented (backend). Awaiting human approval before Phase 7 / mobile GPS UI.

## Delivered

- Consent-first tracking sessions; smartphone source; future hardware source type reserved
- Batch location ingest with idempotent client UUIDs
- Latest location + stale status + route history foundation
- Private broadcast contracts + polling fallback
- `gps.tracking` available; `eta.provider` remains planned
- ADR-044; docs under `docs/GPS_*.md` + `MOBILE_GPS_HANDOFF.md`

## Explicitly out of scope (still)

- React Native GPS collection
- Super Admin GPS UI
- Live WebSocket deployment claim
- Map/ETA provider integration
- Approved production retention duration
