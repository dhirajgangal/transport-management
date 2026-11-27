# Phase 7 Implementation Plan — Super Admin foundation (proposed)

**Status:** Phase 7 foundation is implemented and stopped at the approval gate (OpenAPI 0.19.1, ADR-049). Phase 8 is not started.

## Inputs

- Design: `TransportPro_Super_Admin_UI_V2_1/` (76 screens, read-only) + V2.2 specs (`docs/SUPER_ADMIN_SCREEN_INVENTORY_V2_2.md`, 6 new / 4 updated, no V2.2 PNGs yet).
- Contracts: `docs/openapi.yaml` 0.18.0, `docs/SCREEN_API_MAPPING_V2_2.md`, `docs/UI_V2_2_SCREEN_INVENTORY.json`.
- Rules: `docs/FRONTEND_FEATURE_AVAILABILITY.md`, `docs/UI_COMPONENT_INVENTORY_V2_2.md`, `docs/UI_LOCALIZATION_REQUIREMENTS_V2_2.md`, master prompt 01 Phase 7.

## Step 0 — OpenAPI completeness (Phase 7-PRE) — DONE

OpenAPI **0.19.0** documents **388** supported `/api/v1` operations (was 252). Coverage is enforced by `tests/Feature/Contract/OpenApiRouteCoverageTest.php`. HEAD and OPTIONS are the only exemptions (`docs/openapi.exemptions.json`). Typed clients can be generated from `docs/openapi.yaml` (`docs/TYPESCRIPT_API_CLIENT_STRATEGY.md`). Do not start the React app until Phase 7 is explicitly approved.

## Step 1 — Foundation (Phase 7 proper, per prompt 01)

- Scaffold `super-admin/` (React + TypeScript strict + Vite, Tailwind/shadcn, React Router, TanStack Query, React Hook Form + Zod, i18next, Motion, Lucide, charts, table). Verify versions; commit lockfile.
- Tokens from V2.1 `design-tokens.json`; Light/Dark/System; en/hi/gu.
- Platform auth: `POST /auth/platform/login`, MFA setup/confirm/verify, `GET /auth/platform/session`, logout; Sanctum cookie + CSRF.
- Shell: sidebar/topbar, responsive breakpoints, loaders, state components, `PlatformBlockedPanel`.
- Gate: screenshots desktop/tablet/mobile × 3 locales × 2 themes; lint, typecheck, build.

## Step 2 — Screens ready for real API (Phase 8 scope, listed for planning)

| Screen | API status |
|--------|-----------|
| Companies list/create/detail/suspend/reactivate | ✅ documented |
| Plans list/create | ✅ documented |
| Plan editor / versions, feature matrix (SA22-03) | ⚠️ needs Step 0 |
| Feature availability (SA22-04) | ⚠️ needs Step 0 |
| Company subscription / usage / billing / events, trial extension, suspend/reactivate subscription | ⚠️ needs Step 0 |
| Audit log, support access audit (SA22-08, partial) | ✅ documented |
| System health (partial; SA22-05) | ✅ `/health` only |

## Step 3 — Blocked Super Admin screens (do not implement beyond a blocked panel)

| Screen | Missing |
|--------|---------|
| SA22-01/02 FASTag provider catalog/detail | Platform provider endpoints |
| SA22-06/07 + V2.1 `support-access-revoke`, GPS support screens | Support access grant API (time-limited, audited, tenant-approved) |
| SA22-09 GPS retention | Platform read API; retention value pending B-GPS-01 |
| SA22-10 Billing/payment provider settings | Provider config API; live gateway disabled (B-SaaS-02) |
| V2.1 support tickets, notifications, platform users/roles, sessions, backups, jobs, exports | No platform endpoints in routes (verify per screen in Phase 8 screen map) |

Each blocked item requires a separately approved backend phase before UI work.

## Non-goals

- No tenant accounting edit controls; no tenant ledgers, credentials or unrestricted GPS in Super Admin.
- No live payment gateway, no live FASTag bank integration (Phase 6.2C), no map/ETA provider.
- No React Native work (prompt 02 is separate and also not started).
- No fake metrics in production; mock data only in clearly labelled prototypes.

## Dependencies and gates

- Phase 6.3 backend gate approved.
- V2.2 handoff gate approved (this document set).
- Step 0 OpenAPI completeness approved and completed.
- Explicit "Execute Phase 7 from prompt 01" instruction.
