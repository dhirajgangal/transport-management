# Mobile API blockers

Items the React Native client must not invent. Backend files were not changed in Mobile Phase 1.

| Topic | What the client does |
|-------|----------------------|
| `mobileLogin` 200 and 422 bodies | OpenAPI `content` is empty (`packages/api-contract/schema.ts`). The client types the success body from `MobileAuthController` and `UserResource` / `MembershipResource` / `DeviceTokenResource`. The request body uses `components['schemas']['MobileLoginRequest']`. |
| Refresh token | The server does not issue one. Session expiry returns the user to login. |
| Partner login role | `TenantRole` is `owner`, `office_staff`, or `driver`. An unexpected role opens the permission-denied screen. Partner capital screens stay owner screens. |
| Registration, password reset, MFA | Routes exist for other clients. This version does not present them as working actions. Forgot password explains that reset is unavailable. |
| Password change and device list | `POST /me/password` and `GET /auth/mobile/devices` exist. They are not foundation actions. The rows explain that they are unavailable. |
| Correlation header | The API does not define a correlation header. The client keeps a local request id and reads `X-Request-Id` only when a response already has it. |
| SQLite encryption | `expo-sqlite` in this phase is ordinary storage. SQLCipher is still required before production. Tokens are not in this database. |
| Operational sync | Interfaces and tables exist. The engine does not run. Protocol `1.0` is unchanged. |
| GPS, live maps, live FASTag bank sync, live payment | Not implemented. Provider `test` is labeled synthetic. |
| Node | Expo SDK 58 requires Node `>=22.13.0`. This workstation is v22.12.0. |

`X-Company-Id` is sent only after `POST /memberships/select` or `GET /me` returns a verified membership. The server still ignores a company the user does not belong to.
