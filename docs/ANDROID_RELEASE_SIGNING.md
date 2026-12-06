# Android release signing

The release APK is signed with a permanent upload/app key kept **outside the repository**. Android only installs an update when it is signed with the **same** key as the installed app, so losing this key means every phone must uninstall and reinstall (losing offline data). Treat it like a production secret.

## What is where

| Item | Location | In Git? |
|---|---|---|
| Keystore (PKCS12) | `~/.transportpro/signing/transportpro-release.keystore` | Never |
| Passwords and alias | `~/.transportpro/signing/keystore.properties` (mode 600) | Never |
| Gradle wiring | `mobile/plugins/withReleaseSigning.js` (applied by `expo prebuild`; `mobile/android/` is generated and Git-ignored) | Yes |

Use another location by exporting `TRANSPORTPRO_KEYSTORE_PROPERTIES=/path/to/keystore.properties`.

If the properties file is missing, every release Gradle task (`assembleRelease`, `bundleRelease`, ...) **fails** with "Release signing is not configured". Release never falls back to the debug key.

## Create the keystore (once)

```bash
bash mobile/scripts/create-release-keystore.sh
```

It prompts for the certificate name fields and for a password (typed hidden; at least 12 characters), creates the keystore with a 4096-bit RSA key valid for 30 years, alias `transportpro-release`, and prints only the SHA-256 fingerprint. It refuses to overwrite an existing keystore.

## Back it up (do this before distributing any APK)

1. Copy `transportpro-release.keystore` and `keystore.properties` to an encrypted location (password manager attachment, or an encrypted disk image).
2. Keep a second copy in a different physical or cloud location.
3. Record the SHA-256 fingerprint in your notes; the fingerprint is not secret.

## Build and update

```bash
bash mobile/scripts/build-uat-apk.sh https://api.<domain>/api/v1
```

For every update: keep the same keystore, bump `expo.android.versionCode` (integer, must increase) and `expo.version` in `mobile/app.json`, rebuild, and install over the existing app. Application ID stays `com.transportpro.mobile`.

## Verify the certificate

```bash
$ANDROID_HOME/build-tools/<version>/apksigner verify --print-certs mobile/android/app/build/outputs/apk/release/app-release.apk
```

Compare the printed SHA-256 digest with the fingerprint recorded at creation. Also confirm there is no debug certificate (`CN=Android Debug`).

## Switching from the debug-signed development app

A phone that has the debug-signed app cannot take the release APK as an update (different signature). It needs an uninstall first, which deletes local app data including unsynced offline records. Sync or export anything pending first, and only uninstall with the owner's approval.
