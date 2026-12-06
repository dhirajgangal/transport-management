#!/usr/bin/env bash
# Reproducible UAT/staging release APK.
# Usage: bash mobile/scripts/build-uat-apk.sh [https://api-url/api/v1]   (default: staging URL below)
# APP_ENV=production bash ... for a production build. Local dev keeps using mobile/.env.
set -euo pipefail
API_URL="${1:-https://transport-api.dealmint.co.in/api/v1}"
case "$API_URL" in https://*) ;; *) echo "Pass the HTTPS API base URL, e.g. https://api.example.com/api/v1" >&2; exit 2;; esac
cd "$(dirname "$0")/.."
PROPS="${TRANSPORTPRO_KEYSTORE_PROPERTIES:-$HOME/.transportpro/signing/keystore.properties}"
[ -f "$PROPS" ] || { echo "Release keystore not configured. Run mobile/scripts/create-release-keystore.sh first." >&2; exit 3; }
export EXPO_NO_DOTENV=1 EXPO_PUBLIC_APP_ENV="${APP_ENV:-staging}" EXPO_PUBLIC_API_BASE_URL="$API_URL" NODE_ENV=production
npx expo prebuild --platform android --no-install
( cd android && ./gradlew --no-daemon app:assembleRelease )
APK=android/app/build/outputs/apk/release/app-release.apk
ls -l "$APK"
AS=$(ls -d "${ANDROID_HOME:-$HOME/Library/Android/sdk}"/build-tools/*/apksigner | sort -V | tail -1)
"$AS" verify --print-certs "$APK" | grep -E "SHA-256|Signer #1 certificate DN"
