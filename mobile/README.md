# TransportPro mobile

Expo SDK 58 application for company owner, office staff, and driver. Laravel remains the source of business calculations. This folder is Mobile Phase 1: design system, authentication, and role navigation. It does not implement the operational sync engine, GPS, or live payments.

## Commands

From `mobile/`:

```powershell
npm run typecheck
npm run lint
npm test
npx expo-doctor
npx expo start or npx expo start --go --lan --clear ot npx expo start --go --android --clear
```

Node on this machine is v22.12.0. Expo SDK 58 asks for Node `>=22.13.0`. Installs complete with an engine warning. Use Node 22.13 or newer before a store build.

## API base URL

Copy `.env.example` to `.env`. `EXPO_PUBLIC_API_BASE_URL` is a URL, not a secret. Do not put `APP_KEY`, database passwords, tokens, or provider secrets in `EXPO_PUBLIC_` variables.

| Client | Base URL |
|--------|----------|
| Android emulator | `http://10.0.2.2:8000/api/v1` |
| Physical Android device | `http://<this-PC-LAN-address>:8000/api/v1` |
| iOS simulator on a Mac | `http://127.0.0.1:8000/api/v1` |

This Windows machine cannot run the iOS simulator. Production and staging URLs must be `https://`. The app does not disable TLS verification.

Start MySQL in WAMP, then from `backend/`:

```powershell
php artisan serve --host=0.0.0.0 --port=8000
```

`php artisan serve` without `--host` binds to `127.0.0.1`. An emulator reaches that process through `10.0.2.2`. A physical device needs the LAN address and `0.0.0.0`.

## What this version does

Splash and session restore, login, company selection, owner / staff / driver shells, profile, language, theme, permission denied, session expired, offline information, subscription status for readers, and a recoverable error screen. Bearer tokens stay in Expo SecureStore. SQLite is created and migrated. It is not encrypted. Pending rows are not deleted on logout or expiry. Automatic operational sync is off. Protocol 1.0 is unchanged.

## Visual approval

Native Android screenshots are not captured. No emulator AVD is installed and `adb` shows no device. Visual approval stays pending. Expo Web is not Android evidence.
