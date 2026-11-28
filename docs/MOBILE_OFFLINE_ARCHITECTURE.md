# Mobile offline architecture

Protocol 1.0 from ADR-042. Laravel and MySQL remain authoritative. The client code is in `mobile/src/sync/protocol.ts`.

## Loop

1. `POST /api/v1/sync/devices` with a generated device UUID. No hardware identifier.
2. Send `X-Sync-Device-Id` on bootstrap, pull, push, and attachment upload.
3. Bootstrap when there is no cursor. Pull pages of at most 100. Store `next_cursor` only after the local transaction commits.
4. Push at most 50 operations, parents before children, reusing `operation_uuid`.
5. A lost response is recovered with `GET /api/v1/sync/operations/{uuid}` or by replaying the same body.
6. Conflicts resolve only with an action in `supported_resolutions`. Financial conflicts require `review`.

## Persistence

`enqueuePending` returns `refused` unless encryption is verified and the operation is on the server allowlist. Receipts, payments, transfers, salary payment, EMI, cash credit, journals, capital, reversals, distribution, closing, and subscription payment are online-only.

One unconfirmed transfer per identity is saved in SecureStore so it can be recovered. It is not queued and is never sent without a connection and a user action (ADR-056).

Logout and company switch still quarantine existing rows with `UPDATE`. They do not delete them.

## Not claimed

Automatic background sync, GPS, and production readiness. Expo Go does not verify SQLCipher.
