# Android emulator setup (Mac, observed 27 November 2026)

This is the machine used for Correction A1 native verification. It is not the earlier Windows report.

## Observed

| Item | Value |
|---|---|
| OS | macOS Darwin 25.6, arm64 |
| Node | v26.13.1 |
| npm | 11.20.0 |
| Java | Not installed. `java` cannot find a runtime. `JAVA_HOME` unset. |
| ANDROID_HOME / ANDROID_SDK_ROOT | `/Users/dhirajgangal/Library/Android/sdk` |
| ADB | `$ANDROID_HOME/platform-tools/adb` 36.0.0 |
| Emulator | `$ANDROID_HOME/emulator/emulator` |
| AVD | `Medium_Phone` (listed and running as `emulator-5554`) |
| Image | `system-images/android-36/google_apis_playstore` (arm64 device `emu64a`) |
| Platforms | android-34, android-35, android-36, android-36.1 |
| Expo Go on the emulator | `host.exp.exponent` 58.0.6 |
| App SDK | Expo SDK 58.1.0, React Native 0.88.1 |
| Maestro | Not on PATH |

## What Expo Go verification used

1. Android Studio emulator already running (`adb devices` shows `emulator-5554`).
2. API for the emulator: `http://10.0.2.2:8000/api/v1` when Laravel is on the same Mac (`php artisan serve --host=0.0.0.0 --port=8000`). `10.0.2.2` is the emulator's alias for the host loopback. A1 verification used port **8001** and database **`transportpro_testing`** so `transportpro` was not touched. `php artisan serve` does not pass a shell `DB_DATABASE` override unless started with `--no-reload`.
3. Metro: `EXPO_PUBLIC_API_BASE_URL=http://10.0.2.2:8001/api/v1 npx expo start --go --port 8082` from `mobile/`. An existing process already held port 8081.
4. Open Expo Go: `adb shell am start -a android.intent.action.VIEW -d 'exp://10.0.2.2:8082'`.

Java is required for `expo run:android` and a development build. It is not required to exercise the current app in the installed Expo Go.

## Not installed in this gate

No JDK, no system image, no Maestro, no `expo-dev-client`, no EAS cloud build.
