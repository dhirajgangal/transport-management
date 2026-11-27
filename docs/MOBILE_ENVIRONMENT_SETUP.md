# Mobile environment setup

- App: `mobile/`. Expo SDK 58. Entry `expo-router/entry`.
- Node used on this machine: v22.13.1.
- Online Expo Go: `npx expo start --go --lan --clear` from `mobile/`.
- API: `php artisan serve --host=0.0.0.0 --port=8000` from `backend/`.
- Java on this machine is 1.8.0_351. `adb` is not on PATH. A development build was not run. See `docs/MOBILE_ANDROID_DEVELOPMENT_BUILD.md`.
- Tests: `npx tsc --noEmit`, `npx eslint . --max-warnings 0`, `npx jest --ci`, `npx expo-doctor`.
