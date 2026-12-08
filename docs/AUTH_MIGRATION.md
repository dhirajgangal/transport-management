# Moving to mobile number + 6-digit PIN (UAT-017)

Nothing is deleted or converted. Passwords and 4-digit PINs keep working until each membership signs in once with a 6-digit PIN from the new app.

## Server requirements before deploying

1. Back up the database. Back up `APP_KEY` and, if used, `PIN_KEYS` / `PIN_KEY_ID` (without them stored PINs cannot be checked).
2. Real email (owners cannot verify a phone or reset a PIN without it):

   ```
   MAIL_MAILER=smtp
   MAIL_HOST=<smtp host>
   MAIL_PORT=587
   MAIL_SCHEME=null            # smtps for port 465
   MAIL_USERNAME=<smtp user>
   MAIL_PASSWORD=<smtp password>
   MAIL_FROM_ADDRESS=<verified sender address>
   MAIL_FROM_NAME=TransportPro
   APP_URL=https://<api host>
   AUTH_LINK_URL=              # only if the reset page is served from another address; HTTPS
   ```

   `MAIL_MAILER=log` is treated as not configured, so codes and links are never written to a log.
3. `AUTH_LINK_URL`, or `APP_URL` when it is empty, must be the public HTTPS address of this server. The reset page is `/account/pin`; the web server must pass that path to Laravel (GET and POST).
4. Run `php artisan migrate`, then `php artisan config:cache` if config is cached. All five migrations not yet released are additive: `2026_12_08_100000`, `110000`, `120000`, `130000`, and `140000` (diesel entry basis).
5. Run the delivery test below before giving anyone the new app.

## Email delivery test (needs the owner's approval: it sends real email)

Use a QA company and a mailbox you control. None of this has been run against a real mail provider yet.

1. Configuration, without printing secrets:
   `php artisan tinker --execute='echo json_encode([config("mail.default"), config("mail.mailers.smtp.host"), config("mail.mailers.smtp.port"), config("mail.from.address"), config("auth_policy.link_url")]);'`
   Expect `smtp`, your host and port, your sender, and an `https://` address.
2. Verification: in the new app, Register Company with the QA mailbox and a new mobile number, then log in. A 6-digit code must arrive within a minute (check spam). Enter it.
3. PIN reset: log out, Forgot PIN, enter the same number. A link must arrive. Open it on a phone: the address must be HTTPS with no certificate warning. Choose a new PIN, then open the same link again: it must be refused.
4. Log in with the new PIN. The old one must be refused.
5. Check the server log: it must contain no code, link or PIN.
6. Check SPF, DKIM and DMARC for the sender domain if mail lands in spam.

## Sequence

1. Deploy the API. The installed app keeps working: password sign-in is unchanged for everyone who has not moved.
2. Install the new APK on the owners' phones first.
3. Each owner: **Sign in with old password** → **Set your PIN** (email code, then PIN). "Later" skips it for that session if mail is not working.
4. Each owner signs out and logs in with mobile number + PIN, entering the emailed code once. From now their password is refused on mobile.
5. Owners add partners (Team → Add → Owner). Each partner receives a link and chooses their own PIN.
6. Give drivers and staff the new APK, then set a 6-digit PIN for each (driver details → App login, or Team). Their old password or 4-digit PIN works until they first log in with the new PIN.
7. When everyone has moved, retire the old sign-in (conditions below).

Check who has not moved (read only):

```sql
SELECT company_id, role, COUNT(*) FROM company_memberships
WHERE status = 'active' AND pin_migrated_at IS NULL AND login_disabled_at IS NULL
GROUP BY company_id, role;
```

## When the old sign-in can be retired

All of these, not just a date:

- every active owner has signed in once with a 6-digit PIN (the query above returns no owner rows);
- every driver and staff member who uses the app has too, or their login is turned off;
- no phone still runs the old APK;
- no unsent offline entries remain on any phone (open Offline entries on each);
- real email delivery has been verified.

Then set `AUTH_LEGACY_PASSWORD=false` and `AUTH_LEGACY_PIN=false`. Setting them back to `true` restores the old sign-in for people who had not moved.

## Do not

- Do not turn the legacy switches off before every user has the new APK.
- Do not remove an old PIN key while `php artisan pin:keys` still lists PINs on it.
- Super Admin sign-in (email + password + MFA) and its password reset are not part of this and need no change.

## Rollback

The migrations are additive. Redeploying the previous API restores the old behaviour; the new columns and `account_tokens` are simply unused. Do not run `migrate:rollback` on a server with data. Accounts registered with a PIN only have no usable password, and the old API does not honour a turned-off login or an exact diesel bill amount on later edits: after rolling back, check those by hand. Keep the old APK available until the new one is accepted; unsent offline entries stay on the phone through an app update, but not through an uninstall.
