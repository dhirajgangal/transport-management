# C3.1 isolated verification (macOS)

Runs the Super Admin against a disposable MySQL without being able to reach port 3306 or API port 8001.

## Layers

| Layer | What it refuses |
|---|---|
| `sandbox-exec` rule per process (`run.sh`) | Any outbound TCP except one loopback port: PHP to 33417, web proxy to 8047, browser to 4187 |
| `guard.php` | A process environment or loaded configuration other than `127.0.0.1:33417` with a `transportpro_c31_*` database; a server whose port or data directory differs |
| `router.php` | Used with `php -S`, because `artisan serve` drops `DB_*` overrides |
| `web.mjs` | Any upstream other than the constant `127.0.0.1:8047` |
| `browser.mjs` | Any request outside `http://127.0.0.1:4187` |

`backend/.env` is not read by the API, setup or seed steps: the environment path points to an empty directory. The targeted `test` step lets Laravel read it for values the test environment does not override; every database value is supplied by the runner. Nothing writes to it.

## Use

Start a disposable `mysqld` on 33417 with an empty-password `root`, its own data directory and its own socket. Then:

```bash
export C31_WORK=/path/to/empty/scratch C31_DATADIR=/path/to/disposable/mysql/data
R=scripts/c3-1-isolation/run.sh
$R canary 33999                       # expect "refused", with a listener on 33999
$R db create-database
$R db migrate --force
$R seed > "$C31_WORK/../fixtures.json"
$R api                                # separate terminal
curl http://127.0.0.1:8047/__isolation   # must report 33417 before any other request
(cd super-admin && VITE_API_BASE_URL= npx vite build --outDir "$C31_WORK/dist" --emptyOutDir)
$R web "$C31_WORK/dist"               # separate terminal
$R browser scripts/c3-1-isolation/browser.mjs support
$R browser scripts/c3-1-isolation/browser.mjs binding   # needs freshly seeded data
$R test tests/Feature/Platform/PlatformRoleAndBindingTest.php
```

`C31_TEST_DB_NAME` selects another `transportpro_c31_*` database. `run.sh state` prints a read-only snapshot. The browser script writes screenshots and results to `docs/admin-audit/evidence/c3-1/`.

## C3.2 checks

MFA is mandatory since C3.2, so `browser.mjs` and `seed.php` from C3.1 no longer reach the platform screens.

```bash
$R db create-database && $R db migrate --force
$R seed-c32 > "$C31_WORK/../fixtures-c32.json"
C31_MAILER=log $R api                 # invitation links go to $C31_WORK/storage/logs/laravel.log
$R browser scripts/c3-1-isolation/browser-c32.mjs   # needs freshly seeded data
$R race setup 1                       # then `race accept` and `race deactivate` in pairs, and `race check 1`
```

C3.3 uses the same setup with `browser-c33.mjs`. `race` also accepts `demote`, `reset`, `code`, `recover` and `supers`.

Stop the three services afterwards. The network rule depends on macOS `sandbox-exec`; do not run these steps on a system without it.
