# TransportPro — Agent Guidelines

Permanent project instructions for Cursor agents and human contributors.

## Product

TransportPro is a commercial multi-tenant Transport Management SaaS:

- Laravel REST API (`backend/`) — **source of truth for all business and financial logic**
- React + TypeScript Super Admin (`super-admin/`) — platform administration only
- React Native + Expo mobile (`mobile/`) — company owner, office staff, driver
- Languages: English, Hindi, Gujarati
- Currency: INR; timestamps UTC; company business dates default `Asia/Kolkata`

## Workspace layout

| Path | Purpose |
|------|---------|
| `backend/` | Laravel 13 API (`/api/v1`) |
| `super-admin/` | React Super Admin (Phase 7+) |
| `mobile/` | Expo mobile app (prompt 02) |
| `docs/` | Architecture, API contract, progress |
| `TransportPro_Mobile_UI_V2_1/` | **Primary** mobile design kit V2.1 (**read-only**; 147 screens / 294 PNG) |
| `TransportPro_Super_Admin_UI_V2_1/` | **Primary** Super Admin design kit V2.1 (**read-only**; 76 screens / 152 PNG) |
| `TransportPro_UI_Kit/` / `TransportPro_Mobile_UI_V2/` | Historical mobile design references (**read-only**) |
| `TransportPro_Super_Admin_UI_Kit/` | Historical Super Admin design reference (**read-only**) |
| `01_Laravel_API_Super_Admin_Cursor_Prompt.md` | Master prompt 01 |
| `02_React_Native_Mobile_Cursor_Prompt.md` | Master prompt 02 |
| `Transport_software_requirement.pdf` | Original Gujarati requirements |

Preserve design kits. Copy only required runtime assets into apps. Never treat screenshots as interactive UI.

## Execution rules

1. **API-first.** Do not implement Super Admin or mobile business screens until corresponding API phases pass gates.
2. **One phase at a time.** First run of prompt 01 = Phase 0 only. Later: `Execute Phase N from prompt 01` (including `3.1A`, `3.1B`, `4A`…`4G`). Do not auto-start the next phase. After Phase 3, accounting work follows 3.1A → 3.1B → 4A–4G per `docs/DEVELOPMENT_ROADMAP.md`.
3. Read `docs/API_PROGRESS.md`, `docs/DECISIONS.md`, and `docs/BLOCKERS.md` before continuing work.
4. Update progress docs at every phase gate with commands actually run and real test results. Never mark unexecuted tests as passed.
5. Ask the user only for genuine blockers or important business/accounting decisions.
6. Resolve routine technical issues independently (Windows/WAMP friendly).

## Architecture non-negotiables

- Shared MySQL database with **company-based tenant isolation** via `company_id`.
- Platform (SaaS) data is separate from tenant operational/financial data.
- Active company context comes from **verified membership**, never blindly from request headers/body.
- Fail closed without tenant context. Use policies, global scopes, route binding, and tenant-aware cache/queues/storage.
- Explicitly clear tenant context in long-lived queue workers.
- Drivers must never receive freight, profit, party/pump balances, or other vehicles — enforce in API resources/policies, not UI alone.
- Platform admins do not get unrestricted tenant financial access by default; support access is audited, authorized, time-limited.
- Money: `DECIMAL`, decimal-safe math, API amounts as **strings**, transactions + locking, immutable posted records with reversals/adjustments.
- Distinguish revenue vs cash receipts, fuel purchase vs pump payment, advances vs salary, EMI principal vs interest, distributable cash vs accounting profit.
- Do **not invent** financial business rules. Record unknowns in `docs/BLOCKERS.md` / `docs/BUSINESS_RULES.md`.

## Security and secrets

- Never commit `.env` or secrets. Use `.env.example` placeholders only.
- Password hashing; no tokens/secrets in logs.
- Sanctum: stateful HttpOnly cookies + CSRF for first-party Super Admin; revocable bearer tokens for mobile devices.
- Rate limits, MFA for platform admins, audit trail.

## Databases (local WAMP)

| Database | Use |
|----------|-----|
| `transportpro` | Local development |
| `transportpro_testing` | Automated tests only |

- Do not run destructive operations on the development database (`migrate:fresh`, `db:wipe`, drop data) without explicit approval.
- PHPUnit is configured for `transportpro_testing` (MySQL InnoDB).
- Force InnoDB (`DB_ENGINE=InnoDB`) — WAMP MySQL may default to MyISAM.

## Local development environment (mandatory)

Owner instruction of 5 December 2026. This is local development, not production. Development and manual testing use one persistent environment:

| Service | Value |
|---------|-------|
| Laravel API | port 8000 |
| Metro | port 8081 |
| MySQL | port 3306, database `transportpro` |
| Super Admin | port 5173 |

- Do not create separate temporary APIs, Metro servers, manual-testing databases or Android users.
- Use the owner's physical Android phone or emulator against this same environment.
- Preserve existing companies, users and business records. Add clearly named QA records only when needed. Never reset, wipe or reseed `transportpro`.
- Automated PHPUnit and destructive tests stay isolated in `transportpro_testing`.
- Do not stop the owner's running development services when finished.
- `mobile/.env` points at the emulator address; for a USB phone, start Metro with `EXPO_NO_DOTENV=1` and `EXPO_PUBLIC_API_BASE_URL=http://127.0.0.1:8000/api/v1`, and `adb reverse` ports 8000 and 8081. Do not edit `.env`.
- The incident in `docs/admin-audit/DATABASE_INCIDENT.md` is still open: do not investigate or clean rows without the owner's instruction.

## Quality gates

From `backend/`:

```powershell
composer lint
composer analyse
composer test
php artisan serve
```

Health: `GET /api/v1/health`

## Documentation contract

Keep these updated atomically with implementation:

- `docs/openapi.yaml`, `docs/API.md`, `docs/API_CHANGELOG.md`
- `docs/ROLE_MATRIX.md`, `docs/DATABASE.md`, `docs/BUSINESS_RULES.md`
- `docs/API_PROGRESS.md`, `docs/DECISIONS.md`, `docs/BLOCKERS.md`

OpenAPI is the mobile/client contract. Do not silently break clients.

## Design tokens

Primary `#1264E8`, cyan `#38BDF8`, success `#059669`, light `#F1F7FD`, dark `#101E34`, dark card `#172C46`.

Screen fidelity is per screen. Before building or changing a Super Admin or React Native screen, open the matching V2.1 light and dark PNG and the original design source. Reuse the frozen design-system components in `docs/UI_DESIGN_FREEZE.md`. Match the approved page structure, keep the real API behavior, and capture an actual browser or device screenshot. Compare that screenshot with the reference. Functional tests do not replace visual comparison. A new or changed Playwright baseline needs explicit human approval in `docs/ui-baseline-manifest.json`. Do not write a baseline for an unreviewed screenshot, and do not overwrite a V2.1 PNG. Record the result in `docs/UI_DESIGN_FIDELITY_AUDIT.md`. `.cursor/rules/ui-fidelity.mdc` is the rule. Phase 8B and Phase 8C screenshots are evidence, not baselines. Phase 9 is at its approval gate. Mobile Phase 1, Mobile Phase 2, Mobile Phase 3, and Mobile Phase 4 are in `mobile/` and are at their approval gates. Native visual approval is pending. The eleven signed-in Super Admin candidates stay unapproved. Mobile Phase 5 is at its approval gate. Do not start Mobile Phase 6, GPS, or a live payment provider without an explicit instruction. Encrypted SQLite is not verified in Expo Go.

Driver earnings/profit shown in mockups are **not** production-authorized unless the role matrix explicitly allows them.

## Detailed rules (do not duplicate here)

Authoritative Cursor rules live in `.cursor/rules/`:

| Rule file | Scope |
|-----------|--------|
| `project-architecture.mdc` | Workspace layout, API-first, docs contract |
| `transportpro-phase.mdc` | One-phase execution gates |
| `multi-tenant-security.mdc` / `transportpro-security.mdc` | Tenancy, drivers, platform access |
| `laravel-backend.mdc` / `transportpro-backend.mdc` | API implementation conventions |
| `database-standards.mdc` | MySQL InnoDB, money, migrations |
| `accounting-rules.mdc` | Ledgers, fuel, close — no invented rules |
| `testing-standards.mdc` | Real test evidence only |
| `multilingual.mdc` | en / hi / gu |
| `ui-design-system.mdc` | Design kits, tokens, loaders |
| `ui-fidelity.mdc` | V2.1 screenshot fidelity, frozen Super Admin design system, human-approved visual baselines |
| `react-web.mdc` | Super Admin (Phase 7+) |
| `react-native.mdc` | Mobile (prompt 02) |
