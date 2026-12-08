# Mobile number + 6-digit PIN: release, deployment and client activation

Release 0.4.0 (versionCode 4), 9 December 2026. Replaces the 0.3.0 plan: the app has **no email/password or migration screen**. The operator sets the existing owner's PIN from Super Admin.

Nothing is deleted or converted. No company or user is created. **Order matters:** back up → deploy API and Super Admin with the old sign-in still on → give the client the APK → issue the temporary PIN while the client is on the phone → only then retire the old sign-in.

## 1. How people sign in

| Who | Signs in with | Forgotten PIN |
|--|--|--|
| Owner, co-owner | mobile + own 6-digit PIN | **Forgot PIN?** → registered email → link (only to a verified email), or a temporary PIN from Super Admin |
| Office staff, driver | mobile + 6-digit PIN | the owner sets a new one (App login card) |
| Super Admin (web) | email + password (+ MFA where required), unchanged | unchanged |

There is no master, default or shared PIN. An existing PIN cannot be seen by anyone; only hashes are stored.

## 2. Temporary PIN

Super Admin → **Companies** → the company → **Mobile users and sign-in** → **Manage** → **Set PIN** / **Reset PIN**. It asks for the mobile number again, a reason, your password (and authenticator code if your account has one) and a confirmation. Keep **Generate a secure PIN** ticked; the PIN is shown once.

- Works once, for 30 minutes (`AUTH_TEMPORARY_PIN_MINUTES`). Five wrong tries end it.
- The old PIN of that role stops and its sessions are signed out. Nothing else changes.
- The session it opens can only set the person's own PIN; every business request is refused until then.
- It does not mark any email or mobile number as verified.

**If Super Admin cannot be used**, on the server, in an interactive terminal:

```bash
cd /var/www/transport-management/backend && php artisan pin:temporary <user id | email | mobile> --generate
```

Options: `--company=<id>` (needed when the person has several companies), `--reason="..."` (asked when left out). Leave out `--generate` to type the PIN hidden, twice. A PIN is never an argument. It uses the same service and writes the same audit entries.

## 3. Email while it goes to the Mailtrap Sandbox

Sandbox accepting a message is **not delivery**. The client receives nothing.

- Forgot PIN, co-owner invitations, email verification and the new-phone code arrive only in your Sandbox inbox.
- Forgot PIN sends only to a **verified** email. An owner recovered by temporary PIN is not marked verified, so it sends nothing for them yet.
- Do not verify a client's email with a code you read in the Sandbox.
- A client owner on a new or reinstalled phone: issue a temporary PIN (it needs no emailed code).
- Anyone who can read the Sandbox inbox can read codes and reset links. Limit access.

Real SMTP later is a server `.env` change only. After that, the owner verifies their email in **Profile → PIN and recovery email**.

## 4. Server `.env`

**Do not change `APP_KEY`, `PIN_KEYS` or `PIN_KEY_ID`.** Add or change only:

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
AUTH_LEGACY_PASSWORD=true
AUTH_LEGACY_PIN=true
AUTH_TEMPORARY_PIN_MINUTES=30
```

`MAIL_MAILER=log` counts as not configured, so codes and links are never written to a log.

## 5. Back up (on the VPS, before anything else)

Paths follow `STAGING_DEPLOY_RUNBOOK.md`; adjust if yours differ. Run these in one shell, because they share `$TS`.

```bash
cd /var/www/transport-management/backend && mkdir -p ~/backups && chmod 700 ~/backups && TS=$(date +%F-%H%M) && cp .env ~/backups/env.$TS && chmod 600 ~/backups/env.$TS && git rev-parse HEAD > ~/backups/commit.$TS && echo $TS
```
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

```bash
tar -czf ~/backups/files.$TS.tar.gz -C storage app && tar -tzf ~/backups/files.$TS.tar.gz | wc -l
```
```bash
cp -a ../super-admin/dist ~/backups/admin-dist.$TS
```

Copy `~/backups/*.$TS*` off the server. `env.$TS` holds `APP_KEY`; keep it private.

## 6. Check before deploying

```bash
cd /var/www/transport-management && git rev-parse --short HEAD && git status --short | head
```

**Subscription features.** Commit `a09ed59` makes the API refuse features a company's plan does not list. If the server is older than that commit, deploying can lock screens the client uses today (records stay readable). Confirm in Super Admin that the client's plan includes every feature they use.

**Duplicate numbers.** PIN sign-in needs one account per mobile number. This should return no rows (read only):

```sql
SELECT RIGHT(REPLACE(REPLACE(mobile,' ',''),'-',''),10) n, COUNT(*) c FROM users WHERE mobile IS NOT NULL GROUP BY n HAVING c > 1;
```

## 7. Deploy

The 0.4.0 code is commit `675e77a`, pushed to `origin/main`. If the server code is already updated but a Super Admin card says "The request could not be completed", the route cache is old or migrations are pending: back up (section 5), then run `migrate --force` and the cache commands below.

```bash
cd /var/www/transport-management/backend && php artisan down
```
```bash
cd /var/www/transport-management && git fetch origin && git merge --ff-only origin/main && git rev-parse --short HEAD
```
```bash
cd backend && composer install --no-dev --optimize-autoloader --no-interaction
```

Edit `.env` (section 4), then:

```bash
php artisan migrate --force
```
```bash
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan event:cache && php artisan queue:restart
```
```bash
php artisan up && sudo systemctl reload apache2
```
```bash
cd /var/www/transport-management/super-admin && npm ci && VITE_API_BASE_URL=https://transport-api.dealmint.co.in npm run build
```

Migrations compared with the 0.2.0 release, all additive:

| Migration | Adds |
|--|--|
| `2026_12_07_000000` | complimentary access columns on subscriptions |
| `2026_12_08_100000` | membership PIN columns, token company, PIN attempts table |
| `2026_12_08_110000` | diesel correction history table |
| `2026_12_08_120000` | PIN key id, known devices table |
| `2026_12_08_130000` | owner PIN columns, migration state, account tokens table |
| `2026_12_08_140000` | diesel entry basis (existing rows: litres) |
| `2026_12_09_100000` | temporary PIN table, `pin_change_required` on tokens |
| `2026_12_09_110000` | `partners.membership_id` (UAT-015; not yet committed) |

The only data write is `pin_length = 4` on memberships that already hold a PIN. Never run `migrate:fresh`, `migrate:rollback` or `db:wipe` on the server.

## 8. Verify after deploying

```bash
curl -s https://transport-api.dealmint.co.in/api/v1/health
```
```bash
curl -s -o /dev/null -w "%{http_code}\n" -H 'Accept: application/json' https://transport-api.dealmint.co.in/api/v1/auth/mobile/pin-login
```

Expect `405`.

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://transport-api.dealmint.co.in/account/pin
```

Expect `200`. Then sign in to Super Admin (private window) and open the client's company: the **Mobile users and sign-in** card must list the owner. Do the full temporary PIN round once with a **QA company**, not the client.

## 9. Client activation (client on the phone with you)

1. Ask the client to open the current app **with internet** and let any waiting entries upload.
2. Send `TransportPro-0.4.1-5.apk`. Install it **over** the app. Never uninstall and never clear data.
3. Super Admin → client's company → owner → **Manage**. Check name, mobile, role Owner, login Enabled. Press **Set PIN**; type their mobile, the reason, your password; confirm.
4. Tell the client the temporary PIN by phone call, not by a group message.
5. Client: opens the app (it may say the session ended → log in), types mobile number + temporary PIN.
6. **Set your PIN** opens: temporary PIN once more, then their own 6-digit PIN twice.
7. The same company and data open. From now on: mobile number + own PIN.
8. Client sets a PIN for each staff member and driver (driver details → App login, or Team).

If a "Permission not available" screen still appears, ask for a screenshot **before** changing anything, with: who is signed in and what was tapped. **Log out** is on that screen.

A client still on 0.3.0 can also use a temporary PIN: type it in the **current password** box.

## 10. Retire the old sign-in (after activation is confirmed)

Check who has not moved:

```sql
SELECT company_id, role, COUNT(*) FROM company_memberships
WHERE status = 'active' AND pin_migrated_at IS NULL AND login_disabled_at IS NULL
GROUP BY company_id, role;
```

When the client's owner is not in that list, their staff and drivers have PINs, and no phone holds unsent entries: set `AUTH_LEGACY_PASSWORD=false` and `AUTH_LEGACY_PIN=false`, then `php artisan config:cache`. Mobile password and 4-digit sign-in are then refused and old password sessions end. Super Admin sign-in is not affected. Setting them back to `true` undoes it.

## 11. Rollback

Code only; the old API ignores the added columns and tables.

```bash
cd /var/www/transport-management/backend && php artisan down
```
```bash
cd /var/www/transport-management && git checkout --detach "$(cat ~/backups/commit.<TS>)"
```
```bash
cd backend && composer install --no-dev --optimize-autoloader --no-interaction && php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan up
```

- Passwords are kept, but the 0.4.0 app has no password screen: after a rollback past the PIN routes it cannot sign in. Redeploy forward, or put the client on a password-capable build with a higher versionCode.
- Restore the database dump only if data is damaged: it discards everything entered after the backup.
- Android does not install an older APK over a newer one. To fix a bad APK, build a higher versionCode; do not uninstall on the client's phone.

## 12. Release 0.4.1 (5)

Give the client this one. It is 0.4.0 plus the UAT-015 partner owner login. **Deploy the API and run the migrations first**: against an older API the owner login switch is ignored, while the app still says access is on. 0.4.0 (4) is superseded.

| | |
|--|--|
| APK | `release/TransportPro-0.4.1-5.apk` (not in git), 69,391,168 bytes |
| SHA-256 | `e936049fe48ef27961b73fcc6a92b31cf61fe1d2f82f538c26738e73b1e186db` |
| Application ID | `com.transportpro.mobile` |
| Signing certificate SHA-256 | `d693c1cc46b213c9a6fd34f646592035092f81d86e5b7a2abccfd5fda7436df0` (same as 0.2.0 and 0.3.0) |
| API | `https://transport-api.dealmint.co.in/api/v1` |
