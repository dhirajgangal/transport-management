# Staging deploy runbook (run on the server by the owner)

Server facts seen from outside: Ubuntu, Apache 2.4.58, MySQL 8.0.46, app path `/var/www/transport-management/backend` (from an error trace). Adjust paths if they differ. Run as the deploy user with sudo where noted. Do not paste secrets back into chat.

## 1. Before changing anything (read-only)

```bash
cd /var/www/transport-management && git rev-parse --short HEAD && git status --short | head
```
```bash
cd backend && php artisan migrate:status | tail -25
```
```bash
grep -E "^(APP_ENV|APP_DEBUG|PLATFORM_MFA_REQUIRED|CORS_ALLOWED_ORIGINS|SUPER_ADMIN_URL|SANCTUM_STATEFUL_DOMAINS|QUEUE_CONNECTION|DB_DATABASE)=" .env
```

## 2. Back up (keeps the existing APP_KEY and QA company)

```bash
mkdir -p ~/backups && cp .env ~/backups/env.$(date +%F-%H%M) && chmod 600 ~/backups/env.*
```
```bash
set -a; . ./.env; set +a; mysqldump -u"$DB_USERNAME" -p"$DB_PASSWORD" --single-transaction --routines "$DB_DATABASE" | gzip > ~/backups/db.$(date +%F-%H%M).sql.gz
```

## 3. Update code (APP_KEY is not touched)

```bash
cd /var/www/transport-management && git fetch origin && git merge --ff-only origin/main && git rev-parse --short HEAD
```
```bash
cd backend && composer install --no-dev --optimize-autoloader --no-interaction
```

## 4. Edit `backend/.env` (only these keys)

```
APP_ENV=staging
APP_DEBUG=false
PLATFORM_MFA_REQUIRED=false
CORS_ALLOWED_ORIGINS=https://<actual-super-admin-domain>
SUPER_ADMIN_URL=https://<actual-super-admin-domain>
SANCTUM_STATEFUL_DOMAINS=<actual-super-admin-domain>
```

## 5. Migrations: check first, then apply only what is pending

```bash
php artisan migrate:status | grep -i pending
```
```bash
php artisan migrate --force
```

## 6. Refresh caches and workers

```bash
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan event:cache && php artisan queue:restart
```
```bash
sudo systemctl reload apache2
```

## 7. Verify from any machine

```bash
curl -s https://transport-api.dealmint.co.in/api/v1/health
```
```bash
curl -s -H 'Accept: application/json' https://transport-api.dealmint.co.in/api/v1/nope | head -c 300
```
```bash
curl -si -H 'Origin: https://evil.example' https://transport-api.dealmint.co.in/api/v1/health | grep -i access-control
```

Expected: health shows only service, version, status, `database.connected`, timestamp; the 404 body has no `trace` or `file`; CORS never returns `*`.

## 8. Super Admin accounts (staging)

Restrict Super Admin to named administrators: create platform admins only for them, keep `PLATFORM_MFA_REQUIRED=false` for staging, and optionally limit the Super Admin vhost by IP allow-list. To create the first platform admin without printing a password into logs, use the platform-admin seeder or tinker interactively on the server and tell me only the email.

## Rollback

```bash
git reset --hard <previous-commit>  # only on the server checkout, after restoring ~/backups/env.* if needed
```
Restore the database from `~/backups/db.*.sql.gz` only if a migration misbehaves.

## 9. First platform admin

Pull main (section 3), then run on the server and type your own password at the hidden prompts:

```bash
cd /var/www/transport-management/backend && php artisan platform:create-admin
```

## 10. Host the Super Admin (needed to create plans and trials)

1. DNS: add an `A` record `transport-admin.dealmint.co.in` pointing to the same server as the API.
2. Build on the server (needs Node 20+) or on your Mac and copy `super-admin/dist`:

```bash
cd /var/www/transport-management/super-admin && npm ci && VITE_API_BASE_URL=https://transport-api.dealmint.co.in npm run build
```

3. Apache vhost: `DocumentRoot /var/www/transport-management/super-admin/dist`, with `FallbackResource /index.html`; then `sudo certbot --apache -d transport-admin.dealmint.co.in`.
4. Set in `backend/.env`, then `php artisan config:cache` and reload Apache:

```
CORS_ALLOWED_ORIGINS=https://transport-admin.dealmint.co.in
SUPER_ADMIN_URL=https://transport-admin.dealmint.co.in
SANCTUM_STATEFUL_DOMAINS=transport-admin.dealmint.co.in
SESSION_DOMAIN=.dealmint.co.in
SESSION_SECURE_COOKIE=true
```

5. **Remove the Apache `Access-Control-Allow-Origin "*"` header** (deployment plan section 13). A browser rejects it for signed-in requests, so the Super Admin cannot work until it is gone.

## 11. In the Super Admin

1. Create plan `UAT Trial` with a trial length and publish a version that includes `sync.offline` plus the features to be tested; set limits (vehicles, drivers, users, storage).
2. Open company `QAS575666` and start a trial on that plan. No payment is collected.

## 12. Preferred Super Admin wiring: same-origin proxy (replaces steps 10.4 and 10.5)

The Super Admin calls `/api` and `/sanctum` on its own origin when built without `VITE_API_BASE_URL`. Proxy those two paths to the API from the admin HTTPS vhost. No CORS and no shared cookie domain are then needed.

```apache
SSLProxyEngine On
ProxyPass        /api     https://transport-api.dealmint.co.in/api
ProxyPassReverse /api     https://transport-api.dealmint.co.in/api
ProxyPass        /sanctum https://transport-api.dealmint.co.in/sanctum
ProxyPassReverse /sanctum https://transport-api.dealmint.co.in/sanctum
```

```bash
sudo a2enmod proxy proxy_http ssl && sudo apachectl configtest && sudo systemctl reload apache2
```

In the API `backend/.env`: `SANCTUM_STATEFUL_DOMAINS=transport-admin.dealmint.co.in`, `SESSION_SECURE_COOKIE=true`, and leave `SESSION_DOMAIN` unset (`null`). Then `php artisan config:cache`.

Check: `curl -s https://transport-admin.dealmint.co.in/api/v1/health` must return JSON, not HTML.

## 13. Current staging setup (replaces sections 10.4, 10.5 and 12)

No reverse proxy. The Super Admin calls the API directly. Run once on the server:

```bash
cd /var/www/transport-management && git pull --ff-only origin main && bash scripts/staging-setup.sh
```
