# Mobile Phase 3 implementation plan

Status: **implemented and at the human approval gate** on 2026-11-26. The earlier text of this file excluded diesel and expenses. The approved Phase 3 instruction includes them. Native visual approval is pending. Mobile Phase 4 is now at its own gate.

## What shipped

- Trip list with the status filters the API accepts, server pagination, and the pagination total. There is no search query because `TripController::index` does not accept one.
- Create and edit for `trips.manage`. Verified and cancelled trips are not edited. A correction reason is sent for in-progress and completed trips.
- One parent trip with ordered loads. Freight stays off driver payloads. Shared expenses stay on the parent trip.
- Lifecycle: draft, assigned, in progress, completed, verified, cancelled. Drivers may start and complete only.
- Diesel entry with server rate snapshot, full-tank flag, cash or credit, and a private bill upload.
- Trip expenses from dropdown categories. `allocation_scope` is left to the server (`trip`). `trip_load_id` is optional traceability.
- Compensation quote from `POST /driver-compensation/quote`. Dates are sent. The device does not multiply 900 or 1400.
- Advances and settlement preview for `trips.commercial.read`. Hidden for drivers. No advance return and no journal.
- Mileage preview is requested per method. Methods are not combined and none is selected by default.
- Dashboard recent trips come from `GET /trips?per_page=5`. Income, preliminary profit, and outstanding stay unavailable.
- Private attachment cache files named `attachment-*` are deleted on logout and company switch. Pending SQLite rows are still quarantined, not deleted.
- A driver cannot open or update a trip expense on a trip assigned to someone else.

## Still out of scope

Full accounting, partner distribution, monthly closing, operational offline sync, GPS, and live providers. See `docs/MOBILE_PHASE_4_IMPLEMENTATION_PLAN.md`.
