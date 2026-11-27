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

## Future React Native storage

Store the bearer token in platform secure storage (Android Keystore / iOS Keychain, or an Expo secure-store module that uses those). Do not store it in ordinary AsyncStorage, in unencrypted SQLite, in logs, or in a crash report. Mobile Phase 5 also refuses pending-operation inserts until `PRAGMA cipher_version` succeeds.

Wipe the token on logout, on device revocation, and when the user switches away from a company that no longer has a membership. Keep pending offline operations. Do not delete them to clear the token.

Do not invent a refresh token. The server does not issue one.
