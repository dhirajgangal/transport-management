#!/bin/bash
# C3.1 isolated verification runner (macOS). Every process it starts may open outbound TCP
# connections to exactly one loopback port; the kernel refuses all others, including 3306 and 8001.
#
#   C31_WORK=<empty scratch dir> C31_DATADIR=<disposable MySQL datadir> run.sh <step> [args]
#   steps: canary <port> | db <create-database|migrate|migrate:status|migrate:rollback> | seed | seed-c32 | state | api
#          | race <mode> ... | web <dist> | browser <script.mjs> | test <test file>...
set -euo pipefail

here="$(cd "$(dirname "$0")" && pwd)"
repo="$(cd "$here/../.." && pwd)"
: "${C31_WORK:?set C31_WORK to a scratch directory}"
: "${C31_DATADIR:?set C31_DATADIR to the disposable MySQL data directory}"
# The real binary, not a version-manager shim: the clean environment below has a different HOME.
php_bin="$(php -r 'echo PHP_BINARY;')"
node_bin="$(command -v node)"
db_port=33417
api_port=8047
web_port=4187

mkdir -p "$C31_WORK/env" "$C31_WORK/storage/logs" "$C31_WORK/storage/framework/cache/data" \
  "$C31_WORK/storage/framework/views" "$C31_WORK/storage/framework/sessions" "$C31_WORK/storage/app" "$C31_WORK/home"
umask 077
[ -f "$C31_WORK/app.key" ] || printf 'base64:%s' "$(head -c 32 /dev/urandom | base64)" > "$C31_WORK/app.key"
[ -f "$C31_WORK/password" ] || printf 'C31-%s' "$(head -c 18 /dev/urandom | base64 | tr -dc 'A-Za-z0-9')" > "$C31_WORK/password"

profile() { printf '(version 1)(allow default)(deny network-outbound)(allow network-outbound (remote tcp "localhost:%s"))' "$1"; }
db_rule="$(profile "$db_port")"

# Clean environment: nothing from the caller's shell or backend/.env reaches PHP.
backend_env() {
  env -i PATH="/usr/bin:/bin" HOME="$C31_WORK/home" \
    APP_ENV=local APP_DEBUG=false APP_KEY="$(cat "$C31_WORK/app.key")" APP_URL="http://127.0.0.1:$web_port" \
    DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT="${C31_TEST_DB_PORT:-$db_port}" \
    DB_DATABASE="${C31_TEST_DB_NAME:-transportpro_c31_verify}" DB_USERNAME=root DB_PASSWORD= DB_URL= DB_SOCKET= DB_ENGINE=InnoDB \
    SESSION_DRIVER=database SESSION_DOMAIN=null SANCTUM_STATEFUL_DOMAINS="127.0.0.1:$web_port" \
    CACHE_STORE=database QUEUE_CONNECTION=sync MAIL_MAILER="${C31_MAILER:-array}" LOG_CHANNEL=single BCRYPT_ROUNDS=4 \
    SUPER_ADMIN_URL="http://127.0.0.1:$web_port" \
    APP_CONFIG_CACHE="$C31_WORK/no-config-cache.php" \
    C31_ENV_DIR="$C31_WORK/env" C31_STORAGE="$C31_WORK/storage" C31_DATADIR="$C31_DATADIR" \
    C31_PASSWORD="$(cat "$C31_WORK/password")" "$@"
}

step="${1:?missing step}"; shift
case "$step" in
  # Attempts one TCP connection under the database rule. Only the allowed port may succeed.
  canary) /usr/bin/sandbox-exec -p "$db_rule" "$php_bin" -r '$s=@fsockopen("127.0.0.1",(int)$argv[1],$e,$m,3); echo $s ? "connected" : "refused: $m ($e)", PHP_EOL;' "${1:?port}" ;;
  db) backend_env /usr/bin/sandbox-exec -p "$db_rule" "$php_bin" "$here/artisan.php" "$@" ;;
  seed|seed-c32|seed-gps|seed-accounting|state|race) backend_env /usr/bin/sandbox-exec -p "$db_rule" "$php_bin" "$here/$step.php" "$@" ;;
  api) backend_env /usr/bin/sandbox-exec -p "$db_rule" "$php_bin" -S "127.0.0.1:$api_port" -t "$repo/backend/public" "$here/router.php" ;;
  # Targeted PHPUnit on the disposable server. The generated config replaces phpunit.xml's port 3306.
  test)
    config="$C31_WORK/phpunit.xml"
    sed -e "s|bootstrap=\"vendor/autoload.php\"|bootstrap=\"$here/phpunit-bootstrap.php\"|" \
      -e "s|<directory>tests/|<directory>$repo/backend/tests/|" -e "s|<directory>app</directory>|<directory>$repo/backend/app</directory>|" \
      -e 's|name="DB_PORT" value="3306"|name="DB_PORT" value="33417" force="true"|' \
      -e 's|name="DB_DATABASE" value="transportpro_testing"|name="DB_DATABASE" value="transportpro_c31_phpunit"|' \
      "$repo/backend/phpunit.xml" > "$config"
    if grep -q '3306\|"transportpro_testing"' "$config"; then echo "ISOLATION GUARD: generated config still names the shared database" >&2; exit 97; fi
    cd "$repo/backend"
    for file in "$@"; do
      # Not backend_env: APP_ENV, session and cache settings must come from the PHPUnit config.
      env -i PATH="/usr/bin:/bin" HOME="$C31_WORK/home" APP_KEY="$(cat "$C31_WORK/app.key")" LOG_CHANNEL=null \
        APP_CONFIG_CACHE="$C31_WORK/no-config-cache.php" \
        DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT="$db_port" DB_DATABASE=transportpro_c31_phpunit DB_URL= DB_SOCKET= DB_USERNAME=root DB_PASSWORD= \
        C31_ENV_DIR="$C31_WORK/env" C31_STORAGE="$C31_WORK/storage" C31_DATADIR="$C31_DATADIR" \
        /usr/bin/sandbox-exec -p "$db_rule" "$php_bin" vendor/bin/phpunit -c "$config" --do-not-cache-result "$file"
    done ;;
  # Same sandbox and server; only the database name differs, because the concurrency tests require it.
  concurrency)
    config="$C31_WORK/phpunit-concurrency.xml"
    sed -e "s|bootstrap=\"vendor/autoload.php\"|bootstrap=\"$here/concurrency-bootstrap.php\"|" \
      -e "s|<directory>tests/|<directory>$repo/backend/tests/|" -e "s|<directory>app</directory>|<directory>$repo/backend/app</directory>|" \
      -e 's|name="DB_PORT" value="3306"|name="DB_PORT" value="33417" force="true"|' \
      "$repo/backend/phpunit.xml" > "$config"
    if grep -q '3306' "$config"; then echo "ISOLATION GUARD: generated config still names the shared server" >&2; exit 97; fi
    cd "$repo/backend"
    for file in "$@"; do
      env -i PATH="/usr/bin:/bin" HOME="$C31_WORK/home" APP_ENV=testing APP_KEY="$(cat "$C31_WORK/app.key")" LOG_CHANNEL=null \
        APP_CONFIG_CACHE="$C31_WORK/no-config-cache.php" \
        DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT="$db_port" DB_DATABASE=transportpro_testing DB_URL= DB_SOCKET= DB_USERNAME=root DB_PASSWORD= DB_ENGINE=InnoDB \
        CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array BCRYPT_ROUNDS=4 \
        C31_DATADIR="$C31_DATADIR" \
        /usr/bin/sandbox-exec -p "$db_rule" "$php_bin" vendor/bin/phpunit -c "$config" --do-not-cache-result "$file"
    done ;;
  web) /usr/bin/sandbox-exec -p "$(profile "$api_port")" "$node_bin" "$here/web.mjs" "${1:?dist directory}" ;;
  browser) C31_PASSWORD="$(cat "$C31_WORK/password")" C31_WORK="$C31_WORK" C31_REPO="$repo" /usr/bin/sandbox-exec -p "$(profile "$web_port")" "$node_bin" "$@" ;;
  *) echo "unknown step $step" >&2; exit 2 ;;
esac
