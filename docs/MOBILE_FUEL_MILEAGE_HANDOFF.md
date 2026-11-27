# Mobile Fuel Mileage Handoff (Phase 6.3)

Backend ready. Do not start RN UI without approval.

## Sync

Existing Phase 5 allowlist: `trip.complete` (odometer_end), `diesel.create`, `odometer.create`.

Optional complete body fields: `opening_tank_litres`, `closing_tank_litres`, `requested_method`, full-tank entry ids, photo attachment ids.

Tank movements: `POST /fuel-tank-movements` with `client_uuid` idempotency.

Offline calculations are provisional; server snapshot is authoritative.

## Driver scope

Drivers may enter readings for assigned trips only. No company profit / unrelated driver / financial leakage via mileage endpoints.

## V2.2 UI needs (design assets not modified here)

Trip completion tank readings, method selection, mileage result, vehicle expected KM/L settings, warnings, monthly trends.
