# Mobile authentication polish — 2 November 2026

## Delivered

- Rebuilt the mobile welcome screen around an existing portrait, clear phone and Google actions, consistent dark surfaces and readable terms links.
- Reworked phone lookup, existing-account login, registration and password recovery into a consistent two-step interface, with editable country selection, visible progress, password visibility controls, autofill, loading feedback and inline errors.
- Added a searchable country/calling-code selector without location permissions. Numbering-plan metadata validates local and international input and preserves significant national zeros, such as Italian landlines. The backend receives one canonical E.164 number.
- Account lookup no longer depends on loading the country-list asset. Lookup failures retain the editable number. New and existing users continue through the server-provided registration/password decision.
- Centralized Google SDK initialization for login and logout, guarded double taps, handled chooser cancellation, and added bounded Firebase/backend connection waits and usable error feedback. Navigation completion checks avoid notifying a disposed auth model.

## Live Google correction

The installed Play build's signing certificate was missing from Firebase's registered Android fingerprints. Registered both Play signing fingerprints for `com.sanyu.ketua` in Firebase project `ketua-750dc`, Android app `1:334020715928:android:faded18c0f8d2e994ff7ed`, and refreshed the repository's public `google-services.json` from Firebase.

- Play SHA-1: `F6:D2:D9:9D:CA:C3:99:8B:81:32:90:E7:B3:24:BA:C7:DA:4F:9B:A1`
- Play SHA-256: `A0:48:9B:3A:5C:16:98:EB:26:E7:A6:A9:B5:58:50:40:B7:6C:DF:91:51:04:76:F9:72:6F:1E:14:D2:A1:E8:62`

The user subsequently confirmed Google sign-in now works on the installed app. This is the device confirmation for the live configuration fix; widget tests alone cannot establish a real Google chooser succeeds.

## Validation

- Full Flutter suite: **64 tests passed**.
- Coverage includes existing/new phone routing, failed lookup, recovery navigation, local/international number normalization, country search, Google initialization reuse, cancellation, concurrent taps, network failure, and 320 px wide screens at 1.8 text scale, including phone keyboard insets.
- Rendered and inspected the welcome and phone screen previews with the actual bundled fonts. Saved `auth-landing.png` and `auth-phone.png` alongside this report.
- Full Flutter analyzer: no errors or warnings; informational style findings remain.

The live Google configuration change is active. The new mobile UI and client handling require an app update. No Play release was published and the installed Play app was not replaced.

Android debug APK build passed: `Orange/build/app/outputs/flutter-apk/app-debug.apk`. SHA-256: `ae7bcc1d29eb1de20757fae54f44d24a018cc86dae138065d4913d2f17beecff`.
