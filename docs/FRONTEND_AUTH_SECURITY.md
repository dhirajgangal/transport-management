# Frontend auth and security

Platform sign-in uses the Sanctum session cookie. The SPA does not store a bearer token.

Flow:

1. `GET /sanctum/csrf-cookie`
2. `POST /api/v1/auth/platform/login` with `{ login, password }`
3. If `data.mfa_required` is true, the app routes to `/mfa` and calls `POST /api/v1/auth/platform/mfa/verify` or setup/confirm
4. `GET /api/v1/auth/platform/session` restores the session
5. `POST /api/v1/auth/platform/logout` then clears the Query cache

`RequirePlatform` sends unauthenticated visitors to `/login`, non-platform users to `/access-denied`, and unsatisfied MFA to `/mfa`. These guards are UX. `EnsurePlatformAdmin` and `EnsurePlatformMfaSatisfied` remain the boundary.

Company list and lifecycle routes require `platform` and `platform.mfa`. The UI does not load tenant ledgers, GPS history, or FASTag credentials.

Preferences (`locale`, `preferred_theme`) are saved with `PATCH /api/v1/me/preferences` after login. Theme and language before login stay in Zustand persistence, which is not a credential store.
