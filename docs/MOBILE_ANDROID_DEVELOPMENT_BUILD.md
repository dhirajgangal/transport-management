# Android development build

Expo Go remains the online-only workflow. SQLCipher is not available there. A development build was not produced in this phase, and no cloud build was started.

This machine has Node v22.13.1 and Java 1.8.0_351. `adb` is not on PATH. Java 8 is older than the JDK 17 current Android Gradle builds require. No development build was started.

Commands, from `mobile/`, once that approval exists and a device is attached:

```powershell
npx expo install expo-dev-client
npx expo prebuild --platform android
npx expo run:android
```

`adb devices` must list the phone before `run:android`. The API for that phone is `php artisan serve --host=0.0.0.0 --port=8000` from `backend/`.

Until `PRAGMA cipher_version` returns a version on that build, the app must keep refusing offline inserts.
