# GPS tracking requirements (Phase 6.1)

**Status:** Backend implemented (Phase 6.1). Mobile collection and map UI remain prompt 02 / future UI.

Derived from V2.1 UI kits (schematic maps and sample metrics are illustrative).

## Capabilities (backend)

- Driver mobile GPS as initial location source (work-context / assigned trip).
- Live vehicle location for authorized owner roles within the tenant.
- Route history with accuracy, speed, and timestamp metadata.
- Real-time authorized channel **contracts** (delivery requires configured broadcaster).
- Stale and offline location indicators (never present stale as live).
- Location consent and session stop on trip-end / revoke / reassignment.
- Tenant isolation on every location read/write.
- Subscription entitlement gate (`gps.tracking`).

## Pending approval (do not invent)

- Map / location provider (B-GPS-03).
- Location retention period (B-GPS-01).
- Background tracking consent copy (B-GPS-02).
- Exact production sampling intervals (config holds illustrative ranges only).
- Billing packaging beyond catalog feature availability.

## Non-goals still

No React Native GPS collection, Super Admin GPS browsing, or unapproved paid map provider in Phase 6.1.
