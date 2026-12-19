#!/usr/bin/env bash
set -euo pipefail

# Use the existing upload identity. Never create or substitute signing keys here.
: "${KETUA_UPLOAD_PROPERTIES:?Set KETUA_UPLOAD_PROPERTIES to the private upload-key.properties file}"
[[ -r "$KETUA_UPLOAD_PROPERTIES" ]] || { echo 'Signing properties are not readable.' >&2; exit 1; }
KETUA_FLUTTER="${KETUA_FLUTTER:-flutter}"
KETUA_BUNDLETOOL="${KETUA_BUNDLETOOL:-/var/lib/ketua-release-signing/bundletool.jar}"
[[ -r "$KETUA_BUNDLETOOL" ]] || { echo 'Set KETUA_BUNDLETOOL to the official bundletool JAR.' >&2; exit 1; }

ketua_mobile_root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ketua_mobile_root"
ketua_release_version="$(sed -n 's/^version: *//p' pubspec.yaml | tr -d '\r')"
[[ "$ketua_release_version" =~ ^[0-9]+\.[0-9]+\.[0-9]+\+[0-9]+$ ]] || { echo 'Expected version: x.y.z+number in pubspec.yaml.' >&2; exit 1; }
ketua_release_directory="$ketua_mobile_root/../evidence/mobile-release/${ketua_release_version/+/-}"

"$KETUA_FLUTTER" build appbundle --release --no-pub
ketua_bundle="$ketua_mobile_root/build/app/outputs/bundle/release/app-release.aab"
mkdir -p "$ketua_release_directory"
printf 'Validation logs: %s\n' "$ketua_release_directory"
java -jar "$KETUA_BUNDLETOOL" validate --bundle="$ketua_bundle" > "$ketua_release_directory/bundle-validation.txt" 2>&1
jarsigner -verify "$ketua_bundle" > "$ketua_release_directory/signature-verification.txt" 2>&1

ketua_release_filename="KETUA-${ketua_release_version/+/-}.aab"
cp "$ketua_bundle" "$ketua_release_directory/$ketua_release_filename"
(
    cd "$ketua_release_directory"
    sha256sum "$ketua_release_filename" > SHA256SUMS
)
printf 'Signed Android upload artifact: %s\n' "$ketua_release_directory/$ketua_release_filename"
printf 'This script builds and validates the bundle. It does not upload or publish to Google Play.\n'
