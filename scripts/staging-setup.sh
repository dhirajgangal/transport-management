#!/usr/bin/env bash
# One-time STAGING setup for Super Admin sign-in (direct API connection) and client-testing plans.
# Run on the server from the repository root:  bash scripts/staging-setup.sh
set -euo pipefail
cd "$(dirname "$0")/.."
API=https://transport-api.dealmint.co.in
ADMIN_HOST=transport-admin.dealmint.co.in
ENV_FILE=backend/.env
[ -f "$ENV_FILE" ] || { echo "backend/.env not found" >&2; exit 1; }
cp "$ENV_FILE" "$ENV_FILE.bak.$(date +%Y%m%d%H%M%S)"

set_env() {
  if grep -qE "^$1=" "$ENV_FILE"; then sed -i "s|^$1=.*|$1=$2|" "$ENV_FILE"; else printf '\n%s=%s\n' "$1" "$2" >> "$ENV_FILE"; fi
}
set_env APP_ENV staging
set_env APP_DEBUG false
set_env PLATFORM_MFA_REQUIRED false
set_env SUPER_ADMIN_URL "https://$ADMIN_HOST"
set_env CORS_ALLOWED_ORIGINS "https://$ADMIN_HOST"
set_env SANCTUM_STATEFUL_DOMAINS "$ADMIN_HOST"
set_env SESSION_DOMAIN .dealmint.co.in
set_env SESSION_SECURE_COOKIE true

( cd backend
  composer dump-autoload -o --no-interaction
  php artisan config:cache
  php artisan route:cache
  php artisan saas:setup-uat-plans )

( cd super-admin
  npm ci
  VITE_API_BASE_URL="$API" npm run build )

echo
echo "Done. The Super Admin site must serve: $(pwd)/super-admin/dist"
echo "Open https://$ADMIN_HOST in a private window and sign in with your email and password."
