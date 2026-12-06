# Local development

One shared environment for manual testing. Do not use port 8001 or `transportpro_testing` for the app.

| Service | Address | Database |
|---------|---------|----------|
| Laravel API | `http://127.0.0.1:8000` | `transportpro` on MySQL `3306` |
| Super Admin | `http://127.0.0.1:5173` | same API |
| Android emulator | `http://10.0.2.2:8000/api/v1` | same API |
| iPhone on this Mac's Wi-Fi | `http://192.168.1.26:8000/api/v1` | same API |
| PHPUnit | not a manual server | `transportpro_testing` only |

`phpunit.xml` forces `DB_DATABASE=transportpro_testing` and `PLATFORM_MFA_REQUIRED=true`. `tests/Feature/TestingDatabaseGuardTest.php` checks that name.

`PLATFORM_MFA_REQUIRED=false` in `backend/.env` lets a local Super Admin open the dashboard after email and password. The flag is also honoured when `APP_ENV` is `staging`. It never turns MFA off in `production` (or any environment other than local and staging). Existing authenticator secrets are left as they are.

## Start

The API must listen on all interfaces so a phone can reach it. A server bound to `127.0.0.1:8000` is visible to this Mac only.

```text
cd backend && php artisan serve --host=0.0.0.0 --port=8000
cd super-admin && npm run dev
cd mobile && npx expo start
```

`mobile/.env` uses `http://192.168.1.26:8000/api/v1`. Change that IP if the Mac's Wi-Fi address changes (`ipconfig getifaddr en0`). Restart Metro after changing it.

## Accounts

New demo passwords are `DEMO_SEED_PASSWORD` in `backend/.env`. That value is not written here. The existing Super Admin password and MFA are not changed by the seeder.

| Who | Login | Notes |
|-----|-------|-------|
| Existing Super Admin | `platform@transportpro.local` | MFA already on. Do not re-seed with `LocalDemoSeeder`. |
| Platform support | `support@transportpro.local` | No MFA until you turn it on. |
| Demo owner | `demo.owner@transportpro.local` or `9000003101` | Company Demo Haulage |
| Demo staff | `demo.staff@transportpro.local` or `9000003102` | Same company |
| Demo driver | `demo.driver@transportpro.local` or `9000003103` | Same company |

Owner login was checked against the API on port 8000: Demo Haulage, 5 vehicles, 10 trips, subscription `active` through 2026-12-28.

## Demo data

`DevDemoSeeder` inserts company `DEV_DEMO` only when that code is missing. It does not update existing users, companies, passwords, or MFA. A second run prints `DEV_DEMO already present`.

```text
cd backend && php artisan db:seed --class=DevDemoSeeder --no-interaction
```

Do not run `LocalDemoSeeder` on this database. It replaces the platform admin password. Do not run `migrate:fresh`, `db:wipe`, or PHPUnit against `transportpro`.

Backup taken before the insert: `/Users/dhirajgangal/Projects/transportpro-backups/transportpro-20261128-191354.sql`. It is outside the git repository.
