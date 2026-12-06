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
