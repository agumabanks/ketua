# Android App Links

Serve `orange_backend/public/.well-known/assetlinks.json` at the exact HTTPS path `/.well-known/assetlinks.json`. The Nginx include makes only that JSON file public; existing private-file rules remain in place. Validate with `nginx -t` before reloading.

Certificate sources verified 9 November 2026:
- Production Play certificate: extracted with apksigner from OPPO's installed base APK; Android reports installer `com.android.vending`. This is Google's app signing certificate, not the upload certificate.
- Controlled local release certificate: `/var/lib/ketua-release-signing/ketua-upload-certificate.pem` (public certificate only).
- QA certificate: verified against the delivered QA 1.0.16 (8043) APK.

Google Digital Asset Links `assetlinks:check` confirmed `linked: true` for the Play app signing certificate. The new app manifest handles `/live/` on ketua.sanaa.co. Older Play 1.0.14 builds still declare example.com and require an app update to open these links automatically. No app-link user preferences were force-approved during verification.

The landing page provides an explicit Open KETUA button and a Play Store fallback. Public links target production; ?qa=1 changes only the landing button's package to QA. Android's host verification cannot distinguish variants by this query parameter on Android 11; on devices with both eligible variants installed the OS/user selection decides.
