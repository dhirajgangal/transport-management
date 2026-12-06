# UAT deployment plan (VPS)

Status: **prepared, not executed.** Nothing here has been run on the server. The server OS, domain, installed software and resources are **unknown**; section 1 finds them out first. Do not skip it.

Repo facts used (checked in Phase 11): PHP `^8.3`; Laravel 13; scheduler entries in `backend/bootstrap/app.php` (`saas:process-subscription-states` hourly, `gps:purge-locations` daily 03:30); `.env.example` defaults `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `FILESYSTEM_DISK=local` (private root `storage/app/private`); Super Admin reads `VITE_API_BASE_URL`; the mobile release build refuses non-HTTPS API URLs. No deployment scripts existed in the repo before this phase.

## 1. Inspect the server first (read-only)

Run on the VPS and send the output back. These change nothing.

```bash
cat /etc/os-release; uname -m; nproc; free -h; df -h /
php -v 2>&1 | head -1; php -m 2>&1 | tr '\n' ' '
nginx -v 2>&1; apache2 -v 2>&1 | head -1
mysql --version 2>&1; mariadb --version 2>&1; redis-server --version 2>&1
composer --version 2>&1 | head -1; node -v 2>&1; supervisorctl version 2>&1
systemctl list-units --type=service --state=running --no-pager | head -40
ss -tlnp | head -30
sudo ufw status verbose 2>&1; sudo iptables -S 2>&1 | head -20
ls /var/www /etc/nginx/sites-enabled /etc/letsencrypt/live 2>&1
crontab -l 2>&1; sudo crontab -l 2>&1
```

Questions that need your answer: the domain (and DNS control), whether other sites share the VPS (do not disturb them), whether the MySQL server is empty, and where backups may be stored off the VPS.

Minimum PHP extensions: `bcmath ctype curl dom fileinfo gd intl json mbstring openssl pdo_mysql tokenizer xml zip` (+ `redis` if Redis is used). Sizing guide for UAT: 2 vCPU, 2 GB RAM, 20 GB disk.

## 2. Target layout (adapt to what section 1 finds)

- `https://api.<domain>` serves Laravel `backend/public` (the mobile app URL: `https://api.<domain>/api/v1`).
- `https://admin.<domain>` serves the built Super Admin (`super-admin/dist`, static) with SPA fallback to `index.html`. It must call the API same-site so the HttpOnly cookie and CSRF flow works; set `SANCTUM_STATEFUL_DOMAINS=admin.<domain>`, `SESSION_DOMAIN=.<domain>`, `SUPER_ADMIN_URL=https://admin.<domain>`.
- Releases layout for instant rollback: `/var/www/transportpro/releases/<timestamp>`, `shared/.env`, `shared/storage`, and a `current` symlink.
- A dedicated non-root deploy user; PHP-FPM pool and web server run as a separate unprivileged user.

## 3. HTTPS and certificates

1. Point both A/AAAA records at the VPS.
2. Install certificates with certbot (webroot or nginx plugin). Use the distribution package, then check `systemctl list-timers | grep certbot` for the renewal timer and run `sudo certbot renew --dry-run`.
3. Redirect HTTP to HTTPS; send `Strict-Transport-Security` only after HTTPS is confirmed good.
4. The APK will **only** work against a certificate chain that Android trusts. Never disable HTTPS enforcement or certificate validation to make the APK connect.

## 4. Laravel production environment

Create `shared/.env` on the server (never in Git, mode 640, owner deploy user). Values to set:

| Key | Value |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://api.<domain>` |
| `APP_KEY` | a **new** key generated on the server once with `php artisan key:generate --show`; this is a fresh server install, so no existing key is regenerated. Back it up in your password manager; losing it makes encrypted data unreadable. |
| `LOG_CHANNEL` / `LOG_LEVEL` | `daily` / `warning` |
| `DB_*` | dedicated database and user with privileges on that database only; `DB_ENGINE=InnoDB`; host `127.0.0.1` |
| `SESSION_DRIVER` / `SESSION_SECURE_COOKIE` | `database` (or `redis`) / `true` |
| `QUEUE_CONNECTION` / `CACHE_STORE` | `database` for UAT is acceptable; `redis` if installed |
| `FILESYSTEM_DISK` | `local` (private; nothing under `storage/app/public` for business documents) |
| `PLATFORM_MFA_REQUIRED` | `true` in production (always enforced there). Staging may set `false`. |
| `MAIL_*` | a real transactional mail provider; `MAIL_FROM_ADDRESS` on your domain with SPF/DKIM |
| `DEMO_SEED_PASSWORD` | leave unset; do not run demo seeders |

Do not copy the local `backend/.env`. Do not seed demo data.

## 5. Database and Redis security

- MySQL: bind to `127.0.0.1` only (`bind-address`), no remote root, `mysql_secure_installation` equivalent, a dedicated `transportpro` user with a strong random password, `innodb` default engine, utf8mb4.
- Redis (only if used): `bind 127.0.0.1 ::1`, `requirepass` set, `protected-mode yes`, dangerous commands renamed or disabled, never exposed through the firewall.
- **The local `transportpro` database is not exported to the VPS** (see `docs/admin-audit/DATABASE_INCIDENT.md`). If the server database is empty and you approve, run migrations on a clean database and create the first platform admin interactively (`php artisan` command or the existing platform-admin seeder path, with a password you type). Run migrations only on your explicit approval.

## 6. Application deployment steps (executed only after approval)

```bash
# as the deploy user, in a new release directory
git clone <repo> release && cd release/backend
composer install --no-dev --optimize-autoloader --no-interaction
ln -s ../shared/.env .env; rm -rf storage && ln -s ../../shared/storage storage
php artisan config:cache && php artisan route:cache && php artisan event:cache
php artisan migrate --force            # needs your approval, clean DB only
php artisan storage:link               # only if public disk is used
cd ../super-admin && npm ci && VITE_API_BASE_URL=https://api.<domain> npm run build
ln -sfn <release> /var/www/transportpro/current && sudo systemctl reload php8.3-fpm nginx
```

Verify: `curl -fsS https://api.<domain>/api/v1/health`, and sign in to Super Admin with MFA.

## 7. Queue workers and scheduler

- Supervisor (or systemd) program: `php artisan queue:work --sleep=3 --tries=3 --max-time=3600`, run as the app user, restarted on deploy with `php artisan queue:restart`.
- Cron for the scheduler: `* * * * * cd /var/www/transportpro/current/backend && php artisan schedule:run >> /dev/null 2>&1`.

## 8. File storage, permissions, firewall

- `storage` and `bootstrap/cache` writable only by the app user; code owned by the deploy user and not writable by the web user; `.env` mode 640. Web server must deny dotfiles and serve only `public/`.
- Uploads live on the private disk and are streamed through authenticated endpoints. Include `storage/app/private` in backups.
- Firewall: allow 22 (preferably key-only SSH, no root login, fail2ban), 80, 443; deny everything else; MySQL and Redis not reachable from outside.

## 9. Backups, logging, monitoring

- Nightly `mysqldump --single-transaction --routines` of the application database, gzip, encrypted (for example `age` or `gpg`), copied off the VPS, 14 daily + 8 weekly retained, plus a weekly `storage/app/private` archive. **Perform and record a test restore into a scratch database before the client starts.**
- Laravel daily logs rotated with logrotate; watch `storage/logs`, web server errors and `journalctl`.
- Uptime check on `/api/v1/health`; disk, memory and certificate-expiry alerts.

## 10. Rollback

- Code: repoint `current` to the previous release, `php artisan queue:restart`, reload PHP-FPM.
- Database: migrations are forward-only. Take a dump immediately before every `migrate --force` and keep it until the release is accepted. Restore only with the owner's decision.
- APK: keep every distributed APK with its versionCode; a rollback is a new APK with a higher versionCode (Android refuses downgrades).

## 11. Approvals still needed before anything runs on the VPS

1. Server inspection output (section 1) and the domain name.
2. Approval to install or change server software and open ports.
3. Approval to run migrations on the clean server database.
4. Mail provider choice and backup destination.

## 12. Staging findings and required server changes (7 December 2026 check of `https://transport-api.dealmint.co.in`)

Read-only checks plus one registered QA company (`QA_Staging_Phase11 575666`, code `QAS575666`, owner `qa.staging.575666@example.test`, company id 1). Credentials are in the git-ignored `backend/storage/app/qa/staging-qa.json`.

| Check | Result |
|---|---|
| TLS | Valid Let's Encrypt certificate, expires 6 Mar 2027, HTTP redirects to HTTPS |
| Health | OK, database connected |
| Registration, mobile login, `/me`, dashboard, vehicles, parties, trips | Working for the QA owner |
| Writes (for example `POST /vehicles`) | Refused with `subscription_missing`. A self-registered company has no trial until a platform admin starts one in Super Admin, which needs a platform admin account with MFA. |
| Sync bootstrap | Requires a registered sync device (expected) |
| **APP_DEBUG** | **Enabled on the server.** A 404 returns the exception class, file paths (`/var/www/transport-management/backend/...`) and a stack trace. Set `APP_DEBUG=false` and `php artisan config:cache`. The code now also forces debug off outside `local`/`testing`. |
| **CORS** | Server returns `Access-Control-Allow-Origin: *`. Fixed in code (`config/cors.php`, origin from `CORS_ALLOWED_ORIGINS` or `SUPER_ADMIN_URL`); takes effect after deploy. |
| **Health body** | Exposes database name, MySQL version and `production` environment. Fixed in code; takes effect after deploy. |
| `APP_ENV` | Reports `production`. Set `APP_ENV=staging` (`PLATFORM_MFA_REQUIRED=false` is honoured in local and staging; production always enforces MFA). |
| Backend version / migrations | Not verifiable from outside. The server was running code without the health change. Needs `php artisan migrate:status` on the server (read-only) once approved. |
| Uploads/downloads | Not tested: blocked by the missing subscription. |

Deploy steps after approval: pull `main`, `composer install --no-dev`, set `.env` (`APP_ENV=staging`, `APP_DEBUG=false`, `CORS_ALLOWED_ORIGINS=<super admin origin>`), `php artisan config:cache`, `migrate --force`, `queue:restart`.

## 13. Separate server security task: CORS wildcard

Staging (after the 7 Dec deploy) still answers `Access-Control-Allow-Origin: *`, even to unknown origins, with `Max-Age: 0` and HTTP/1.0 preflight replies. Laravel's own CORS config would not do this, so the header is added by the Apache vhost or an `.htaccess` outside the repository. Native Android is not affected (no CORS), so this does not block the APK. Remove the `Header ... Access-Control-Allow-Origin "*"` directive (find it with `grep -rniE "Access-Control-Allow-Origin" /etc/apache2/ <app dir>`), then `apachectl configtest` and reload Apache. Status: open.
