# TransportPro

Commercial multi-tenant Transport Management SaaS.

## Stack

| Layer | Technology |
|-------|------------|
| API | Laravel 13, PHP 8.4, MySQL 8.4 (InnoDB), Sanctum |
| Super Admin | React + TypeScript (Phase 7+) |
| Mobile | React Native + Expo + TypeScript (prompt 02) |
| Local | Windows + WAMP |

## Workspace

```
TransportPro/
  backend/                 Laravel REST API (/api/v1)
  super-admin/             Reserved (Phase 7+)
  mobile/                  Reserved (prompt 02)
  docs/                    Requirements, architecture, OpenAPI, progress
  TransportPro_UI_Kit/     Mobile design references (read-only)
  TransportPro_Super_Admin_UI_Kit/
```

## Verified local environment (Phase 0)

| Tool | Version |
|------|---------|
| PHP | 8.4.27 (ZTS) |
| Composer | 2.8.6 |
| Laravel | 13.43.0 |
| MySQL | 8.4.7 @ 127.0.0.1:3306 |
| Node | 22.12.0 |
| Git | 2.45.1 |
| Dev DB | `transportpro` |
| Test DB | `transportpro_testing` |

## Backend setup (Windows / WAMP)

```powershell
cd c:\wamp64\www\TransportPro\backend
copy .env.example .env
php artisan key:generate
# Ensure MySQL databases exist: transportpro, transportpro_testing
php artisan migrate
php artisan serve
```

Health check: [http://127.0.0.1:8000/api/v1/health](http://127.0.0.1:8000/api/v1/health)

Quality:

```powershell
composer lint
composer analyse
composer test
```

## Important

- API-first development. Do not start UI phases until API gates pass.
- Never commit `.env`.
- Do not invent financial rules — see `docs/BUSINESS_RULES.md` and `docs/BLOCKERS.md`.
- Design kits are official visual references; mock financial figures are not production data.
- Agent rules: root `AGENTS.md` and `.cursor/rules/`.

## Progress

See `docs/API_PROGRESS.md` and `docs/DEVELOPMENT_ROADMAP.md`.

Current backend gate: **Phase 4A complete** (COA, journals, periods, Money BCMath). Next requires approval: **Phase 4B**.
