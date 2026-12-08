# Moving to mobile number + 6-digit PIN: release and deployment guide

Release 0.3.0 (versionCode 3), 8 December 2026. The existing client runs 0.2.0 (email and password). The four-digit PIN build was never given to them.

Nothing is deleted or converted. No company or user is created. Order matters: **deploy the API first, then give the client the APK.** The new APK's PIN screens do not work against the old server.

## 1. What the client does (once)

1. Install the new APK **over** the installed app. Never uninstall first: unsent offline entries are removed by an uninstall.
2. If still signed in, **Set your PIN** opens by itself. If signed out, tap **Existing account: email and password** (bottom of the login screen), sign in, and it opens.
3. Enter the current password, then a new 6-digit PIN twice. The registered mobile number is shown and kept; a number is asked only when the account has none.
4. The dashboard opens with the same company and data. From then on: mobile number + PIN. The password is refused on mobile.

No email is needed for this, and no email or mobile number is marked verified. **Later** skips the screen until the next start, for someone who cannot recall the password while still signed in.

Staff and drivers with a password do the same. Those without one get a PIN from the owner (driver details → App login, or Team).

## 2. What works while email goes to the Mailtrap Sandbox

Sandbox accepting a message is **not delivery**. The client receives nothing.

| Flow | With Sandbox |
|--|--|
| Password → PIN migration, PIN sign-in on the same phone | Works, no email used |
| Owner sets staff and driver PINs | Works, no email used |
| Owner signs in on a **new or reinstalled** phone | Needs a code that arrives only in your inbox; you would have to pass it on |
| Owner forgot PIN | Link is sent only to a **verified** email. A migrated owner's email is unverified unless verified earlier, so nothing is sent |
| Co-owner invitation, email verification, security notices | Arrive only in your inbox |

- Anyone who can read the Sandbox inbox can read sign-in codes and PIN reset links. Limit who has access.
- Do not verify a client's email with a code you read in the Sandbox: the account would then say "verified" for an address that never received anything.
- There is no password-based PIN recovery, master PIN or default PIN. A migrated owner who forgets the PIN before real email is set up cannot get back into the app until it is.

Switching to real email later is a server `.env` change only; no new APK.

## 3. Server `.env`

Add or change only these. **Do not change `APP_KEY`.** Leave `PIN_KEYS`, `PIN_KEY_ID`, `AUTH_LEGACY_PASSWORD` and `AUTH_LEGACY_PIN` as they are (the legacy defaults are on, which migration needs).

```
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=sandbox.smtp.mailtrap.io
MAIL_PORT=2525
MAIL_USERNAME=<from your Mailtrap Sandbox inbox>
MAIL_PASSWORD=<from your Mailtrap Sandbox inbox>
MAIL_FROM_ADDRESS=noreply@transportpro.local
MAIL_FROM_NAME=TransportPro
APP_URL=https://transport-api.dealmint.co.in
AUTH_LINK_URL=
```

`MAIL_MAILER=log` counts as not configured, so codes and links are never written to a log.

## 4. Back up (on the VPS, before anything else)

Paths follow `STAGING_DEPLOY_RUNBOOK.md`; adjust if yours differ. Run these in one shell, because they share `$TS`.

```bash
cd /var/www/transport-management/backend && mkdir -p ~/backups && chmod 700 ~/backups && TS=$(date +%F-%H%M) && cp .env ~/backups/env.$TS && chmod 600 ~/backups/env.$TS && git rev-parse HEAD > ~/backups/commit.$TS && echo $TS
```

Database (the first command shows the names to use; the password is typed at the prompt):

```bash
grep -E "^DB_(DATABASE|USERNAME)=" .env
```
```bash
set -o pipefail; mysqldump -u <DB_USERNAME> -p --single-transaction --routines --triggers --no-tablespaces <DB_DATABASE> | gzip > ~/backups/db.$TS.sql.gz
```
```bash
gzip -t ~/backups/db.$TS.sql.gz && zcat ~/backups/db.$TS.sql.gz | tail -1
```

The last line must say `Dump completed`.

Uploaded files (receipts, documents, imports, exports):

```bash
tar -czf ~/backups/files.$TS.tar.gz -C storage app && tar -tzf ~/backups/files.$TS.tar.gz | wc -l
```

Copy `~/backups/*.$TS*` off the server. `env.$TS` holds `APP_KEY`; keep it private.

## 5. Check before deploying

```bash
cd /var/www/transport-management && git rev-parse --short HEAD && git status --short | head
```
```bash
cd backend && php artisan migrate:status | grep -i pending
```

**Subscription features.** Commit `a09ed59` makes the API refuse features that a company's plan does not list. If the server is older than that commit, deploying can lock screens the client uses today (records stay readable). Before deploying, confirm in Super Admin that the client's plan includes every feature they use.

**Duplicate numbers.** PIN sign-in needs one account per mobile number. This should return no rows (read only):

```sql
SELECT RIGHT(REPLACE(REPLACE(mobile,' ',''),'-',''),10) n, COUNT(*) c FROM users WHERE mobile IS NOT NULL GROUP BY n HAVING c > 1;
```

## 6. Deploy (needs your approval; the release code is commit `b570a4e` on `origin/main`)

```bash
cd /var/www/transport-management/backend && php artisan down
```
```bash
cd /var/www/transport-management && git fetch origin && git merge --ff-only origin/main && git rev-parse --short HEAD
```
```bash
cd backend && composer install --no-dev --optimize-autoloader --no-interaction
```

Edit `.env` (section 3), then:

```bash
php artisan migrate --force
```
```bash
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan event:cache && php artisan queue:restart
```
```bash
php artisan up && sudo systemctl reload apache2
```

Pending migrations compared with the 0.2.0 release, all additive (new nullable or defaulted columns and new tables):

| Migration | Adds |
|--|--|
| `2026_12_07_000000` | complimentary access columns on subscriptions |
| `2026_12_08_100000` | membership PIN columns, token company, PIN attempts table |
| `2026_12_08_110000` | diesel correction history table |
| `2026_12_08_120000` | PIN key id, known devices table |
| `2026_12_08_130000` | owner PIN columns, migration state, account tokens table |
| `2026_12_08_140000` | diesel entry basis (existing rows: litres) |

The only data write is `pin_length = 4` on memberships that already hold a PIN. Never run `migrate:fresh`, `migrate:rollback` or `db:wipe` on the server.

## 7. Verify after deploying (read only, then mail)

```bash
curl -s https://transport-api.dealmint.co.in/api/v1/health
```
```bash
curl -s -o /dev/null -w "%{http_code}\n" -H 'Accept: application/json' https://transport-api.dealmint.co.in/api/v1/auth/mobile/pin-login
```

Expect `405`. On 8 December 2026 it answered `404`, so the server did not have the PIN routes yet.

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://transport-api.dealmint.co.in/account/pin
```

Expect `200`.

Mail (arrives in the Sandbox inbox only):

```bash
php artisan tinker --execute='Illuminate\Support\Facades\Mail::raw("TransportPro mail test", fn ($m) => $m->to("test@example.test")->subject("TransportPro mail test")); echo "accepted";'
```

Then, with a QA company only: register a company in the app, enter the code from the Sandbox, log out, **Forgot PIN**, open the link from the Sandbox, set a new PIN, open the same link again (it must be refused).

Who has not moved yet:

```sql
SELECT company_id, role, COUNT(*) FROM company_memberships
WHERE status = 'active' AND pin_migrated_at IS NULL AND login_disabled_at IS NULL
GROUP BY company_id, role;
```

## 8. Rollback

Code only; the old API ignores the added columns.

```bash
cd /var/www/transport-management/backend && php artisan down
```
```bash
cd /var/www/transport-management && git checkout --detach "$(cat ~/backups/commit.<TS>)"
```
```bash
cd backend && composer install --no-dev --optimize-autoloader --no-interaction && php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan up
```

- Passwords are kept, so migrated people can sign in again with email and password (in the new app: **Existing account**).
- Restore the database dump only if data is damaged: it discards everything entered after the backup.
- Accounts registered with a PIN only have no usable password. The old API also ignores a turned-off login and an exact diesel bill amount on later edits.
- Android does not install an older APK over a newer one. To fix a bad APK, build a higher versionCode; do not uninstall on the client's phone.

## 9. Retiring the old sign-in (not now)

Only when the query in section 7 returns no rows (or those logins are off), no phone runs 0.2.0, no unsent offline entries remain, and real email delivery is verified: set `AUTH_LEGACY_PASSWORD=false` and `AUTH_LEGACY_PIN=false`. Setting them back restores the old sign-in for people who had not moved.

Super Admin sign-in (email, password, MFA) is not part of this and is unchanged.

## 10. Release 0.3.0 (3)

| | |
|--|--|
| APK | `release/TransportPro-0.3.0-3.apk` (git-excluded), 70,113,652 bytes |
| SHA-256 | `cef83d316ca8fc6f18e63fec09e3e5bbedc7820a053553e63efee1e388be7947` |
| Application ID | `com.transportpro.mobile` |
| Signing certificate SHA-256 | `d693c1cc46b213c9a6fd34f646592035092f81d86e5b7a2abccfd5fda7436df0` (same as 0.2.0) |
| API | `https://transport-api.dealmint.co.in/api/v1` |
