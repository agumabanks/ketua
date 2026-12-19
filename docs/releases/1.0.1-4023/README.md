# KETUA 1.0.1 (4023)

Superseded by [1.0.2 (4024)](../1.0.2-4024/README.md), which includes the subsequent signed-in audit fixes. Keep this release only as a historical artifact.

Android package and iOS bundle ID: `com.sanyu.ketua`. This release includes the audited account/privacy fixes and the Explore earning-category, provider-service, booking payment and ticket workflows described in [the implementation report](../../audits/2026-10-30/EXPLORE-OPERATIONS-IMPLEMENTED.md).

## Android

**Signed bundle built and validated.** [Download Android 1.0.1 (4023) for Google Play upload](https://ketua.sanaa.co/downloads/ketua-play-4023-a9fbd3dbe111108c/KETUA-1.0.1-4023.aab). Size: 190,698,124 bytes. SHA-256: `a9fbd3dbe111108ce1f4a79221c3e4f2d683603cdc7261d4f6b3e72da47a434a`. Private artifact: `evidence/mobile-release/1.0.1-4023/KETUA-1.0.1-4023.aab`. This is a download, not a Google Play publication.

Release compilation completed successfully in 335.7 seconds. Official bundletool validation, ZIP integrity, signing-certificate comparison, release manifest checks and ELF 16 KB alignment checks for all 66 ARM64/x86-64 native libraries passed. No private signing files are packaged. See [validation.json](validation.json).

Java's verifier reports `jar verified` and also reports self-signed/no-timestamp and streaming-manifest warnings. The previous 4022 bundle produces the same streaming-manifest warning. This build retains standard Gradle packaging rather than rewriting the signed archive. Google Play upload acceptance remains unverified without publishing access. Build logs also contain dependency-support, deprecation and file-watcher warnings; the release command exited successfully.

The version is set in `Orange/pubspec.yaml`. The existing dedicated upload identity in `/var/lib/ketua-release-signing/` matches the certificate on the previous 4022 upload bundle. The legacy vendor keystore is not used. Signing material remains outside the repository and web root.

Rebuild from the resolved dependencies:

```bash
export KETUA_UPLOAD_PROPERTIES=/var/lib/ketua-release-signing/upload-key.properties
export KETUA_FLUTTER=/opt/flutter-3.47/bin/flutter
bash Orange/android/build-play-release.sh
```

For another machine, restore the private signing configuration securely and set those paths plus `KETUA_BUNDLETOOL` to the official bundletool JAR. Run `flutter pub get` in `Orange` before building from a clean checkout. Never commit or publish private signing files. The helper verifies the bundle and copies it with a checksum to `evidence/mobile-release/1.0.1-4023/`.

Store release notes are in [en-US.txt](en-US.txt). This environment has no active Google CLI account or connected Google Play publishing service, so no upload, track change or store publication has been performed. Version 4023 is greater than the installed/previously archived 4022 build; unused status in Play Console cannot be verified without store access. If it is already used, select a higher build number and rebuild.

Upload the signed AAB through the existing Google Play application. Start with Internal testing for signed-build acceptance of account upgrades, sign-in/SMS, Pesapal top-ups, booking/ticket payment and refund handling. Preserve the app's package, Play App Signing identity and existing user data. Do not uninstall the OPPO's Play app to install an upload-key-signed or debug artifact. AAB files are store upload bundles, not directly installable APKs.

## iOS

`Info.plist` now reads `FLUTTER_BUILD_NAME` and `FLUTTER_BUILD_NUMBER`, so the release uses 1.0.1 (4023) instead of the previously fixed Xcode version. Its plist syntax and variable values were checked. The existing bundle ID and developer team were retained.

This Linux server has no Xcode or configured App Store publishing connection. No IPA has been built or submitted. On the existing authorized Mac with Xcode, CocoaPods and distribution signing configured, use the matching source and lockfiles:

```bash
cd Orange
flutter pub get
flutter build ipa --release --build-name=1.0.1 --build-number=4023
```

Validate the archive with Xcode Organizer and upload to App Store Connect/TestFlight using the existing application. Confirm the App Store's current version/build before upload. Test the signed iOS build, including authentication, payment return links and provider forms; Android build success does not verify iOS behavior.

## Validation scope

Before release packaging, the full backend suite passed 62 tests/341 assertions and Flutter passed 31 tests. Android debug compilation passed. Real payment acceptance, actual outbound payouts and iOS device acceptance remain outstanding. Host share is configured at 100% to the provider, zero platform commission; admin payout transfers remain external with a recorded payment reference.
