# GPS Privacy and Consent (Phase 6.1)

## Mandatory controls

- Explicit informed consent with server `consent_policy_version`.
- Consent recorded with timestamp, user, optional device, policy version.
- Drivers may view tracking status and stop/withdraw consent.
- Owners, partners, and Super Admin **cannot** remotely grant or override device consent.
- No off-duty / covert tracking: session requires assignment + approved work context (`active_trip` or explicit `authorized_work`).
- After withdrawal, device revoke, trip completion, or assignment change: location accepts stop.

## Pending approval (do not invent)

- Exact background tracking OS policy text shown to drivers.
- Production retention duration (see `GPS_LOCATION_RETENTION.md`).
- Billing packaging of GPS beyond catalog feature code.

## Logging

Coordinates must not appear in routine logs, exceptions, or billing analytics. Audit events store ids/reasons only.
