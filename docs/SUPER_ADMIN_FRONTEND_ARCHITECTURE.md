# Super Admin frontend architecture (Phase 8A)

ADR-049. Application root: `super-admin/`. Shared types: `packages/api-contract/schema.ts`, generated from `docs/openapi.yaml`. Do not hand-edit the schema file.

## Layout

| Path | Role |
|------|------|
| `src/app` | Router, session guard, theme sync, error boundary |
| `src/api` | Cookie client, typed calls for the foundation endpoints |
| `src/features` | Login, MFA, dashboard, companies, plans, feature catalog, profile, blocked and system pages |
| `src/components` | Buttons, cards, table, decimal display, shell |
| `src/i18n` | English, Hindi, Gujarati |
| `src/state` | Zustand for theme, locale, and sidebar only |
| `e2e` | Mocked Playwright. `e2e/api` is the live Laravel browser suite |

The React Native app is not started. It should import `@transportpro/api-contract` when it is created.

## Runtime

Vite dev server on port 5173 proxies `/api` and `/sanctum` to `VITE_PROXY_TARGET` or `http://127.0.0.1:8000`. The browser stays on one origin, so the Sanctum session cookie and `XSRF-TOKEN` are first-party. No access token is stored in `localStorage`.

Route pages other than login, MFA, and the access pages are loaded with `React.lazy`. TanStack Query holds server state and passes `AbortSignal` into plan and feature reads. Logout calls `queryClient.clear()`.

Platform plan routes use the same `platform` and `platform.mfa` middleware for super admin and support. The UI does not invent a finer split. Company users are rejected by the platform login API.
