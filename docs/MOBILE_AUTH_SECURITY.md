# Mobile authentication and device security

Phase 9 verified the existing mobile auth contract. It does not add a refresh token.

## Separate from Super Admin

| Client | Credential | Routes |
|--------|------------|--------|
| Mobile | Sanctum personal access token, `Authorization: Bearer` | `/api/v1/auth/mobile/*` |
| Super Admin | Session cookie, CSRF, Origin and Referer | `/api/v1/auth/platform/*` |

A mobile token cannot satisfy the platform middleware. A platform session is not a mobile device token.

## Login

`POST /api/v1/auth/mobile/login` (`mobileLogin`) accepts `login` (email or mobile) and `password`, plus optional `device_uuid`, `device_name`, and `platform`.

On success the body contains:

- `token` — plain text, returned once
- `token_type` — `Bearer`
- `user`
- `memberships` — active company memberships only
- `device` — the stored personal access token row for that device

The same `device_uuid` replaces the previous token for that device. Invalid credentials are a validation error and are rate limited. An inactive account returns `account_inactive`.

## Expiration, logout, revocation

`config/sanctum.php` sets `expiration` from `SANCTUM_TOKEN_EXPIRATION_MINUTES`, defaulting to 30 days. There is no refresh-token grant and no silent renewal protocol. When the token expires, the client logs in again.

`POST /api/v1/auth/mobile/logout` revokes the current access token.

`GET /api/v1/auth/mobile/devices` lists this user's device tokens. `DELETE /api/v1/auth/mobile/devices/{tokenId}` revokes one. A revoked token cannot call tenant routes.

Sync devices are a second registry: `POST /api/v1/sync/devices` and `DELETE /api/v1/sync/devices/{device}`. Revoking the sync device rejects later bootstrap, pull, and push with `sync_device_revoked`. GPS batch ingest also rejects a revoked device.

## Current user, membership, and company

`GET /api/v1/me` is the current user. `GET /api/v1/memberships` lists companies the user actually belongs to. `POST /api/v1/memberships/select` stores the active company only after membership is verified. `X-Company-Id` is ignored unless that membership exists. A request with no verified company fails closed.

Role and permission come from the membership, not from a client-supplied role. Drivers are stripped of freight, profit, party and pump balances, and other vehicles in API resources.

## Cross-tenant and unauthorized device access

A token whose abilities do not include the requested company receives no tenant data. Nested ids are resolved inside the company scope. A device token revoked by logout or by `DELETE /auth/mobile/devices/{tokenId}` is unauthorized on the next call. Another user's device id is not a substitute for membership.

## React Native client (Correction A1)

Store the bearer token in Expo SecureStore (`tp.bearer`). Do not store it in ordinary AsyncStorage, in unencrypted SQLite, in logs, or in a crash report. Mobile Phase 5 also refuses pending-operation inserts until `PRAGMA cipher_version` succeeds. SQLCipher key application is still not verified (ADR-054).

### Identity boundary

`mobile/src/session/identityBoundary.ts` owns the authenticated identity (`userId`, `companyId`, `generation`) and the shared TanStack `appQueryClient`.

- Tenant query keys are built with `tenantKey({ userId, companyId }, …)`. Tokens are never placed in keys. Public keys use the `public` prefix and survive identity transitions.
- `transitionIdentity` sets the company header and the identity together, after in-flight requests are aborted. It then removes tenant queries and clears the mutation cache. Subscribers run only once those two agree.
- While a switch or logout is in progress, protected requests are paused. Login, logout, and membership select are the calls allowed through that pause, and they still require the header to match the identity.
- `createApiClient` registers each request’s `AbortController` and generation. A response that finishes after logout or company switch throws `identity_changed` and must not populate the new session. A request whose `X-Company-Id` does not match the signed-in company is rejected before fetch.

### Logout, company switch, and 401

- Logout and authenticated-session expiry: cancel private downloads for the old identity, delete their temp files, quarantine pending SQLite rows with `UPDATE` (never `DELETE`), clear the token, set destination `login` or `expired`.
- An unconfirmed transfer saved in SecureStore (`tp.pendingTransfer.<user>.<company>.<server>`) is kept through logout, session expiry and company switch, and is read only for that same identity and API server. It holds account ids, amount, date, UUID and send times, and no token (ADR-056).
- A private attachment download is stored under a temp name that includes the user, company, and generation. It is opened only if that identity is still current and the download returned HTTP 200. A download that finishes later is deleted and not shared. Pending offline evidence is not deleted by this cleanup.
- Company switch: call `POST /memberships/select` first (membership verified on the server) while protected reads and writes are paused. On success, clear attachments, reactivate that company’s pending rows, then commit the new company header and identity together before the visible company changes. If selection fails, the previous company remains. Do not trust a client-typed company id without that membership response.
- When a protected request returns `unauthenticated` or `account_inactive`, the client ends the session once for the current generation. A delayed 401 from a previous generation does not sign out a newer session. Login credential failures with no authenticated identity are not treated as session expiry.
- Ordinary 403, 409, 422 and network failures do not sign out. Subscription denial remains a separate flow. There is **no** refresh-token protocol.

Wipe the token on logout, on device revocation, and when the session expires. Keep pending offline operations. Do not delete them to clear the token.

Do not invent a refresh token. The server does not issue one.
