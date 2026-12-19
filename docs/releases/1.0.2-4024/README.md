# KETUA 1.0.2 (4024)

This supersedes Android 1.0.1 (4023) with the signed-in audit fixes. See [the remediation report](../../audits/2026-10-30/SIGNED-IN-FIXES.md) for the changes and acceptance boundaries. Release notes: [en-US.txt](en-US.txt).

**Signed Android upload bundle:** [Download 1.0.2 (4024)](https://ketua.sanaa.co/downloads/ketua-play-4024-2367ce2e34d1b38b/KETUA-1.0.2-4024.aab). Size: 190,799,384 bytes. SHA-256: `2367ce2e34d1b38bcfe3e63fed452e61144203ae08d237f7df16f1ff9a32bac9`.

Final release build completed successfully in 167.0 seconds. Official bundletool validation, JAR signature verification, upload-certificate comparison, ZIP integrity, release manifest checks and ELF 16 KB alignment for all 66 ARM64/x86-64 native libraries passed. No private signing files are packaged. [Validation evidence](validation.json) records the source fingerprint and checksums.

The standard Java verifier reports a verified JAR with self-signed/no-timestamp and streaming-manifest warnings; the previous 4022 artifact produces the same streaming-manifest warning. Standard Gradle signing/packaging was retained. Build logs contain dependency-support, deprecation and file-watcher warnings, with a successful exit. Store upload acceptance remains unverified without Play access.

Package/bundle ID remains `com.sanyu.ketua`. The release uses the existing dedicated upload identity, with its certificate verified against the previous 4022 upload bundle. Existing Firebase configuration and Play App Signing configuration were not changed. Private signing files remain outside the repository and web root.

Backend checks pass **75 tests / 386 assertions**. Flutter passes **40 tests**, including nine new signed-in regressions. Flutter analysis reports zero errors/warnings and 230 informational findings. The mobile source fingerprint is recorded with the validation evidence. The reliability migration has run and the expiry job is scheduled; existing paid records remain intact.

The connected OPPO retains Play build 4022. It was restarted without clearing data to recheck the deployed backend's distance filtering; it returned to the existing signed-in account and the out-of-radius profile was absent. The new mobile UI still needs a Play-signed update on the device. No paid transaction, message or booking was submitted for acceptance testing.

## Distribution

There is no active Google Play publishing connection in this environment. A generated AAB download is an upload artifact; it does not mean the update is live on Google Play. Upload it to the existing application's internal testing track and verify the signed upgrade before broader rollout. Confirm 4024 is unused in Play Console; store state cannot be verified here. Do not uninstall the current app or substitute a different app-signing identity.

The iOS release version follows Flutter's 1.0.2 (4024) metadata. No IPA was built or submitted: this Linux server has no Xcode or App Store publishing connection. Use the authorized Mac and existing distribution signing to run `flutter build ipa --release --build-name=1.0.2 --build-number=4024`, validate the archive, and complete TestFlight/device checks.

Withdrawals remain disabled pending payout operations. The provider share remains 100%; actual outbound transfers remain externally paid and recorded by an administrator. Genuine approved inventory, real payment/refund acceptance, SMS/push delivery and iOS acceptance remain separate launch work.

## Rebuild

With resolved dependencies and the existing private signing files:

```bash
export KETUA_UPLOAD_PROPERTIES=/var/lib/ketua-release-signing/upload-key.properties
export KETUA_FLUTTER=/opt/flutter-3.47/bin/flutter
bash Orange/android/build-play-release.sh
```

The helper validates the AAB and saves it with a checksum under `evidence/mobile-release/1.0.2-4024/`. On another host, restore the authorized private signing configuration securely and set the appropriate paths and `KETUA_BUNDLETOOL`. Never place signing files in public downloads.
