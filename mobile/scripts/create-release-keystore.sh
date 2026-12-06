#!/usr/bin/env bash
# Creates the permanent TransportPro Android release keystore OUTSIDE the repository.
# Run it yourself in a terminal: it asks for the password and never prints it.
#   bash mobile/scripts/create-release-keystore.sh
set -euo pipefail

DIR="${TRANSPORTPRO_SIGNING_DIR:-$HOME/.transportpro/signing}"
KEYSTORE="$DIR/transportpro-release.jks"
PROPS="$DIR/keystore.properties"
ALIAS="transportpro-release"

if [ -e "$KEYSTORE" ] || [ -e "$PROPS" ]; then
  echo "A keystore or keystore.properties already exists in $DIR. Refusing to overwrite it." >&2
  echo "Replacing the key would stop existing installs from updating. Move it away deliberately if you really mean to." >&2
  exit 1
fi
command -v keytool >/dev/null || { echo "keytool (JDK 17) not found." >&2; exit 1; }

mkdir -p "$DIR"; chmod 700 "$DIR"

# Certificate details (public, not secret). Override with environment variables if needed.
CN="${TP_CERT_CN:-Dhiraj Gangal}"
OU="${TP_CERT_OU:-Software Development}"
O="${TP_CERT_O:-TransportPro}"
L="${TP_CERT_L:-Ahmedabad}"
ST="${TP_CERT_ST:-Gujarat}"
C="${TP_CERT_C:-IN}"
echo "Certificate: CN=$CN, OU=$OU, O=$O, L=$L, ST=$ST, C=$C"
echo "Only the password is asked. It is typed hidden and is never shown or logged."

while true; do
  read -r -s -p "Choose a keystore password (min 12 characters): " P1; echo
  read -r -s -p "Repeat it: " P2; echo
  if [ "${#P1}" -ge 12 ] && [ "$P1" = "$P2" ]; then break; fi
  echo "Passwords differ or are shorter than 12 characters. Try again." >&2
done

export TP_KS_PASS="$P1"
keytool -genkeypair -v -storetype PKCS12 \
  -keystore "$KEYSTORE" -alias "$ALIAS" \
  -keyalg RSA -keysize 4096 -validity 10950 \
  -dname "CN=$CN, OU=$OU, O=$O, L=$L, ST=$ST, C=$C" \
  -storepass:env TP_KS_PASS -keypass:env TP_KS_PASS >/dev/null

umask 077
{
  echo "storeFile=$KEYSTORE"
  echo "storePassword=$P1"
  echo "keyAlias=$ALIAS"
  echo "keyPassword=$P1"
} > "$PROPS"
chmod 600 "$KEYSTORE" "$PROPS"
FINGERPRINT=$(keytool -list -v -keystore "$KEYSTORE" -alias "$ALIAS" -storepass:env TP_KS_PASS 2>/dev/null | grep -E "SHA256:" | head -1 || true)
unset P1 P2 TP_KS_PASS

echo
echo "Created: $KEYSTORE   (private, mode 600)"
echo "Created: $PROPS      (private, mode 600; holds the password)"
echo "Public certificate fingerprint (safe to share):"
echo "$FINGERPRINT"
echo
echo "NOW: back up BOTH files to two separate encrypted places (see docs/ANDROID_RELEASE_SIGNING.md)."
