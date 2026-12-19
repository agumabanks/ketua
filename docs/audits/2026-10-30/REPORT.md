# KETUA application audit — 30 October 2026

This report records the audit baseline before remediation. See [FIXES.md](FIXES.md) for the implemented changes, current validation, compatibility changes, and remaining release work. The vulnerability reproductions describe historical behavior; use the regression suite to validate the fixes.

This is a broad audit of the current Flutter source, Laravel backend, production configuration metadata, and selected flows on the connected OPPO CPH1933. It is an evidence-based first audit, not a claim that every screen, dependency or infrastructure component has been exhaustively tested.

**Assessment:** do not treat the passing tests or successful payment checkout as full release readiness. Prioritize the admin report injection, privileged login protection, account deletion, consistent privacy policies, and adult-profile API enforcement.

The audit adds documentation and isolated reproductions. It does not change production application code or runtime configuration. Existing edits from earlier work were preserved. No real payment, booking, report, message, account deletion, payout, or moderation action was submitted during this audit. Earlier payment-session checkout testing is distinguished below.

## Scope and validation

| Check | Result and limit |
|---|---|
| Source inventory | 506 files across app source/services/tests inventoried; risk-led review of major workflows, not a line-by-line review of every file |
| Route inventory | 287 Laravel routes enumerated, with middleware review for sensitive surfaces |
| Flutter tests | 27 passed using `/opt/flutter-3.47/bin/flutter test --no-pub` |
| Flutter static analysis | 198 findings: 8 warnings and 190 informational findings; no analyzer errors; analyzer does not pass cleanly |
| PHP syntax | 113 application/route PHP files checked; zero syntax failures |
| Production dependencies | `composer audit --locked --no-dev --format=json`: one advisory affecting installed symfony/mime v7.4.19; no abandoned production packages reported |
| Backend payment smoke | Mismatched amount rejected, credit applied once, reversal applied once, generated billing alias limit and checkout-port validation passed; SQLite memory only |
| Audit reproductions | Past booking accepted, mobile-vs-default guard mismatch, and missing-birthday shared gate demonstrated in SQLite memory; unescaped moderation markup demonstrated using an inert fixture |
| OPPO | Existing Google Play build 1.0.0/4022 remains installed. Wallet, Explore, and AirStay navigation/empty state observed without crashes or state-changing submissions. Source changes from previous work are not assumed to be in the installed binary |
| Earlier payment testing | Live Pesapal checkout reached on this OPPO with MTN/Airtel/card choices and UGX 10,000 displayed. No phone/PIN submitted, charge authorized, or live wallet credit/reversal completed |
| Public HTTP probes | HEAD probes from the Python HTTP client received HTTP 403, including the root; this is not sufficient evidence of origin route/secret-file protection and may reflect edge policy |
| Not executed | PHPUnit suite (runner absent), iOS build/device tests, destructive production scenarios, real payment/payout completion, infrastructure penetration/load testing, backup restore, and external Firebase/Pesapal/Play/App Store console-policy audit |

Production metadata checked without printing credentials: debug is off; HTTPS app URL and secure/HTTP-only/Lax session cookies are configured; fake login and unverified social-register escape hatch are disabled; mobile token expiry is null; live and RevenueCat provider configuration are unavailable as detailed below. Enabled currencies are UGX/0 decimals and USD/2 decimals. Other currencies are a future compatibility concern, not a confirmed current currency-format defect.

## Prioritized findings

| ID | Severity | Finding | Evidence |
|---|---|---|---|
| AUD-01 | High | Stored HTML/script injection in moderation reports | Confirmed with isolated harmless markup |
| AUD-02 | High | Admin login lacks throttling and session rotation | Confirmed in routes and controller |
| AUD-03 | High | Adult-profile checks are not consistently enforced by API features | Shared gate reproduced; endpoint paths reviewed |
| AUD-04 | Medium | API limits use the wrong authentication guard | Reproduced in isolated application bootstrap |
| AUD-05 | Medium | Administrator can confirm a booking after its slot ends | Reproduced in SQLite memory |
| AUD-06 | High | Mobile account deletion can strand users after server deletion | Confirmed source path; destructive live test intentionally omitted |
| AUD-07 | High | Backend account deletion is partial and non-atomic | Confirmed source path; no live accounts deleted |
| AUD-08 | High | Blocking and visibility rules differ across alternative endpoints | Confirmed source paths; no production scraping |
| AUD-09 | Medium | Map rendering conflicts with the privacy-safe response | Confirmed mobile/backend contract mismatch |
| AUD-10 | Medium | Phone number registration allows number squatting and enumeration | Confirmed behavior; disclosed as unverified in the app |
| AUD-11 | Medium | Installed production dependency has a published advisory | Composer audit plus installed-version verification |
| AUD-12 | Medium | Photo-send retries do not retain an idempotency key | Confirmed current messaging path |
| AUD-13 | Medium | Legacy generic media upload remains public | Confirmed endpoint; current inbox uses private media |
| AUD-14 | Medium | Privacy setting toggles do not recover from transport exceptions | Confirmed source path |
| AUD-15 | Medium | Bearer sessions have no expiration policy | Confirmed runtime configuration |
| AUD-16 | Medium | Sensitive local profile data and a tracked keystore need review | Confirmed source storage and repository inventory |
| AUD-17 | Medium | Missed payment notifications have no scheduled recovery in the app repository | Confirmed repository schedule; infrastructure jobs not audited |
| AUD-18 | Medium | Release validation does not cover the riskiest flows | Verified test inventory and runtime feature flags |

## Evidence and remediation

### AUD-01 — Stored HTML/script injection in moderation reports

**High. Confirmed with isolated harmless markup.** An authenticated app user can submit arbitrary report descriptions. The admin response concatenates those values into HTML, and the DataTables configuration renders the HTML without a text renderer. Harmless `<b>` markup survived the complete storage-to-admin-response path in the isolated reproduction. Script-bearing markup could execute with the viewing administrator’s browser privileges; no script was submitted to production or executed in an administrator session.

**Recommended action:** Escape report reason/description at the HTML output boundary, or return plain data and use text-only renderers. Apply the same correction to user and post report tables. Add a regression test for encoded markup and review other admin HTML builders.

**Source:** [ReportController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/ReportController.php:121), [report.js](/var/www/ketua.sanaa.co/orange_backend/public/asset/script/report.js:1)

### AUD-02 — Admin login lacks throttling and session rotation

**High. Confirmed in routes and controller.** The loginForm route has only web middleware. Successful custom admin login writes privilege fields into the existing session without regenerating its ID. There is no application-level login attempt limit on this route. This leaves password guessing insufficiently controlled and does not close session-fixation opportunities. Upstream protections may exist, but were not established by this audit.

**Recommended action:** Add IP and account-based login throttles, validate input, regenerate the session ID after login, invalidate it on logout, and add MFA for privileged operations. Test that failed login does not populate privilege fields.

**Source:** [LoginController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/LoginController.php:97), [web.php](/var/www/ketua.sanaa.co/orange_backend/routes/web.php:35)

### AUD-03 — Adult-profile checks are not consistently enforced by API features

**High. Shared gate reproduced; endpoint paths reviewed.** Registration issues an app token before a birthday/profile is completed. The shared API authentication middleware checks token ownership and blocked status, but not adulthood or profile completion. Matching and chat send paths also lack equivalent birthday checks. A modified client can call these paths before completing the app’s adult-profile screen. Bookings and live-host eligibility do perform adult checks.

**Recommended action:** Define which social/discovery/messaging actions require a completed adult profile, enforce that policy on the server, and keep setup/account-support endpoints accessible. Roll out with a recovery path for existing incomplete profiles rather than rejecting all old sessions.

**Source:** [AuthenticateAppUser.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Middleware/AuthenticateAppUser.php:21), [AuthController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/AuthController.php:34), [ChatController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/ChatController.php:85)

### AUD-04 — API limits use the wrong authentication guard

**Medium. Reproduced in isolated application bootstrap.** The application authenticates mobile users through app_users, while the named rate limiters and ThrottleApiRequests use request->user() with the default web guard. The reproduction resolves mobile user ID 1 while the default request user is null. The global 60/minute limiter therefore falls back to IP even for mobile sessions, potentially exhausting one bucket across users sharing carrier or venue NAT. The intended per-user abuse boundaries are also weakened.

**Recommended action:** Resolve the mobile bearer identity explicitly before deriving limit keys, while retaining separate unauthenticated IP limits. Test two authenticated accounts on one IP and one account across two IPs.

**Source:** [RouteServiceProvider.php](/var/www/ketua.sanaa.co/orange_backend/app/Providers/RouteServiceProvider.php:63), [ThrottleApiRequests.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Middleware/ThrottleApiRequests.php:1)

### AUD-05 — Administrator can confirm a booking after its slot ends

**Medium. Reproduced in SQLite memory.** Reservation review checks whether the request is less than 24 hours old, but does not revalidate the associated slot start/end time. The reproduction confirmed a request whose slot had already ended. Users can receive a confirmation for an unusable booking.

**Recommended action:** Under the listing lock, validate that all associated slots still exist, remain enabled, and have not started before confirming. Add tests for the exact start boundary, expired holds, and concurrent cancellation.

**Source:** [PlaceController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/PlaceController.php:28)

### AUD-06 — Mobile account deletion can strand users after server deletion

**High. Confirmed source path; destructive live test intentionally omitted.** After the backend reports successful deletion, the options screen awaits legacy Firestore chat cleanup before navigating away. That operation can fail for phone/password users or denied Firestore access. There is no surrounding error recovery/finally block, and this flow does not await clearSession. Firebase deletion also attempts reauthentication with a password that the app intentionally no longer stores. The backend account can be gone while local data/session state and the loader remain.

**Recommended action:** Treat confirmed backend deletion as authoritative: clear local secure/session/cache state and finish navigation in a guaranteed cleanup path. Make any provider cleanup explicit and recoverable, with fresh reauthentication when required. Test phone and social accounts, offline cleanup, and provider failure using disposable fixtures.

**Source:** [options_screen_view_model.dart](/var/www/ketua.sanaa.co/Orange/lib/screen/options_screen/options_screen_view_model.dart:162), [session_manager.dart](/var/www/ketua.sanaa.co/Orange/lib/service/session_manager.dart:93)

### AUD-07 — Backend account deletion is partial and non-atomic

**High. Confirmed source path; no live accounts deleted.** deleteMyAccount deletes files and records in a long sequence without an encompassing database transaction or recoverable cleanup job. A later failure leaves earlier changes committed. It does not cover short-video files/rows or private chat media in this path. Reservation/listing retention is also not explicitly handled. Retaining financial receipts may be intentional, but the privacy retention policy and orphan cleanup are not implemented consistently.

**Recommended action:** Create one deletion service used by user/admin flows. Separate transactionally recorded deletion intent and access revocation from retryable file/provider cleanup. Specify retained financial and recipient-message records, anonymize where appropriate, and test that interrupted cleanup resumes safely.

**Source:** [UsersController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/UsersController.php:495), [PremiumAccess.php](/var/www/ketua.sanaa.co/orange_backend/app/Services/PremiumAccess.php:15)

### AUD-08 — Blocking and visibility rules differ across alternative endpoints

**High. Confirmed source paths; no production scraping.** The main profile endpoints now enforce incognito, but legacy post/story/follower paths do not share that policy. fetchPostByPostId checks the viewer’s outgoing block list but not whether the author blocked the viewer. fetchPostByUser reads blocked_users again where hidden_user_ids was intended. followUser checks only the follower’s own block list; follower-list queries use the requested owner’s filtering rather than a consistent viewer policy. getRandomProfile lacks the anonymous filter found in primary discovery. These alternate paths undermine privacy expectations.

**Recommended action:** Centralize viewer-to-target visibility and interaction decisions, then apply them to discovery, profiles, content, follows, lists, and notifications. Test both block directions, hidden profiles, anonymous/incognito users, self views, and intended existing-conversation exceptions.

**Source:** [PostController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/PostController.php:701), [PostController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/PostController.php:818), [UsersController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/UsersController.php:1975), [UsersController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/UsersController.php:412)

### AUD-09 — Map rendering conflicts with the privacy-safe response

**Medium. Confirmed mobile/backend contract mismatch.** The backend intentionally omits people’s coordinates, but the map screen parses user.latitude/longitude and substitutes 0.0 for missing values. Returned profiles can therefore be plotted at (0,0). The source Android manifest also contains a placeholder Maps key; the installed Play binary may have different configuration. Arbitrary-origin nearby membership searches remain a location-inference concern even after distance fields were removed.

**Recommended action:** Design a privacy-preserving map/list contract: use server-generated coarse display areas or a nearby list rather than restoring precise locations. Skip missing coordinates instead of silently plotting (0,0), restrict sensitive query patterns, and validate the release Maps configuration.

**Source:** [map_screen_view_model.dart](/var/www/ketua.sanaa.co/Orange/lib/screen/map_screen/map_screen_view_model.dart:136), [UsersController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/UsersController.php:68), [AndroidManifest.xml](/var/www/ketua.sanaa.co/Orange/android/app/src/main/AndroidManifest.xml:39)

### AUD-10 — Phone number registration allows number squatting and enumeration

**Medium. Confirmed behavior; disclosed as unverified in the app.** Phone registration requires a number and password but no ownership proof. Another person can register an unused number first. resolvePhone also discloses whether a number has an account through the password/create response. This does not by itself let an attacker sign into an existing password-protected account.

**Recommended action:** Introduce verified phone enrollment with an explicit migration path for existing password accounts. Never merge or recover an existing account solely because a different person can now receive SMS for its number. Retain password access during migration and rate-limit enumeration.

**Source:** [AuthController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/AuthController.php:137), [AuthController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/AuthController.php:126)

### AUD-11 — Installed production dependency has a published advisory

**Medium. Composer audit plus installed-version verification.** symfony/mime v7.4.19 is installed and locked. Composer reports CVE-2026-45070, concerning unvalidated MIME header parameter names; the vendor lists 7.4.22 as a fixed 7.4 release. No reachable application exploit using attacker-controlled MIME parameter names was demonstrated.

**Recommended action:** Update to a compatible patched release in an isolated dependency change; test mail and upload handling, then rerun Composer audit. Advisory: https://symfony.com/blog/cve-2026-45070-email-header-injection-via-non-token-characters-in-mime-parameter-names

**Source:** [composer.lock](/var/www/ketua.sanaa.co/orange_backend/composer.lock:1)

### AUD-12 — Photo-send retries do not retain an idempotency key

**Medium. Confirmed current messaging path.** The current ServerChatScreen creates a fresh purchaseKey for every photo send. If the server stores a photo but the response is lost, retrying the same selection can create a second message/upload. Text sending retains a pending key/body/reply tuple and is better protected.

**Recommended action:** Retain a stable key and selected file for each unconfirmed photo attempt, reuse it on retry, and clear it only on confirmed delivery or explicit replacement. Test a response loss after server commit.

**Source:** [server_chat_screen.dart](/var/www/ketua.sanaa.co/Orange/lib/screen/message_screen/server_chat_screen.dart:627), [ChatController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/ChatController.php:158)

### AUD-13 — Legacy generic media upload remains public

**Medium. Confirmed endpoint; current inbox uses private media.** storeFileGivePath still writes to the public disk. Legacy ChatScreenViewModel calls it, but the current dashboard and user-detail messaging entry points open ServerChatScreen, which uploads directly to the protected private chat endpoint and uses authenticated image requests. Therefore the earlier broad statement that all current chat attachments are public was too broad. The legacy endpoint and older-client flow still require migration and existing-file review.

**Recommended action:** Inventory installed versions and uses of this endpoint; add a versioned private upload contract and migrate old clients. Do not abruptly remove access to existing user media. Review retention/access for earlier public uploads and remove unused legacy chat entry points after compatibility testing.

**Source:** [SettingController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/SettingController.php:489), [server_chat_screen.dart](/var/www/ketua.sanaa.co/Orange/lib/screen/message_screen/server_chat_screen.dart:627), [dashboard_screen.dart](/var/www/ketua.sanaa.co/Orange/lib/screen/dashboard/dashboard_screen.dart:1)

### AUD-14 — Privacy setting toggles do not recover from transport exceptions

**Medium. Confirmed source path.** The options screen optimistically changes anonymous/map/notification state and reverts only when the API returns status=false. A thrown network or decoding exception has no catch handler. The screen can continue to show a privacy setting as enabled when the server never saved it.

**Recommended action:** Catch exceptions, restore the last confirmed state, and show a retryable error. Prevent overlapping requests for the same setting and verify the displayed value against the authoritative response.

**Source:** [options_screen_view_model.dart](/var/www/ketua.sanaa.co/Orange/lib/screen/options_screen/options_screen_view_model.dart:66)

### AUD-15 — Bearer sessions have no expiration policy

**Medium. Confirmed runtime configuration.** Sanctum token expiration is null and sign-in issues tokens without explicit expiry. Secure token storage is present, and logout/deletion revoke tokens, but a stolen token otherwise remains usable until revoked. There is no visible user-facing session inventory/revoke-all control.

**Recommended action:** Define token lifetime and renewal/device-session behavior, add revocation controls and suspicious-session logging, and migrate existing tokens gradually so installed users are not abruptly signed out.

**Source:** [sanctum.php](/var/www/ketua.sanaa.co/orange_backend/config/sanctum.php:33), [AuthController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/AuthController.php:112)

### AUD-16 — Sensitive local profile data and a tracked keystore need review

**Medium. Confirmed source storage and repository inventory.** Tokens and newer snapshots use secure storage, but the profile object, including birthday/identity/location fields, is written to GetStorage. Android backup exclusions are not explicitly configured in the source manifest. Orange/orange.jks is tracked in Git. This audit did not inspect its password/private key, determine whether it is the active signing key, or establish compromise.

**Recommended action:** Minimize/encrypt sensitive cached profile data, define platform backup rules, and inventory the tracked keystore against the release signing process. If it is an active exposed signing credential, follow the relevant key rotation/recovery process; removing a file alone does not remove Git history.

**Source:** [session_manager.dart](/var/www/ketua.sanaa.co/Orange/lib/service/session_manager.dart:29), [AndroidManifest.xml](/var/www/ketua.sanaa.co/Orange/android/app/src/main/AndroidManifest.xml:1), [orange.jks](/var/www/ketua.sanaa.co/Orange/orange.jks:1)

### AUD-17 — Missed payment notifications have no scheduled recovery in the app repository

**Medium. Confirmed repository schedule; infrastructure jobs not audited.** Pesapal credit can recover through IPN or the user’s Check payment action. No periodic reconciliation command/schedule for tracked pending orders was found in this repository. If notification delivery is missed and the user leaves, a completed external payment can remain uncredited until a manual check. No real completed payment was used to reproduce this failure.

**Recommended action:** Add bounded reconciliation for tracked pending orders with safe retries, operational alerts, and settlement/reversal idempotency. Confirm externally configured jobs before implementing a duplicate worker.

**Source:** [Kernel.php](/var/www/ketua.sanaa.co/orange_backend/app/Console/Kernel.php:25), [CommerceController.php](/var/www/ketua.sanaa.co/orange_backend/app/Http/Controllers/CommerceController.php:14)

### AUD-18 — Release validation does not cover the riskiest flows

**Medium. Verified test inventory and runtime feature flags.** The Flutter suite passes, but there are only 27 tests across a broad feature surface. PHPUnit is not installed in this checkout, so the added Laravel Feature tests were not executed through PHPUnit. No repository CI workflow was found. Live streaming is disabled and Agora configuration absent; RevenueCat client keys and server webhook secret are absent, while wallet plan purchases are a separate configured flow. iOS was reviewed statically only.

**Recommended action:** Create isolated backend CI and device integration tests for account deletion, privacy rules, media retries, booking concurrency, payment notification replay, reversals, and session recovery. Explicitly label/hide unavailable features. Validate iOS on macOS and perform a controlled real-payment acceptance test before declaring end-to-end readiness.

**Source:** [ProfileRegressionTest.php](/var/www/ketua.sanaa.co/orange_backend/tests/Feature/ProfileRegressionTest.php:1), [account_wallet_test.dart](/var/www/ketua.sanaa.co/Orange/test/account_wallet_test.dart:1), [const_res.dart](/var/www/ketua.sanaa.co/Orange/lib/utils/const_res.dart:1), [ketua.php](/var/www/ketua.sanaa.co/orange_backend/config/ketua.php:1)

## What is working and what was previously corrected

- The current inbox uses private chat media storage, authenticated media delivery and participant checks. Legacy public upload risk remains separately listed in AUD-13.
- Main profile retrieval now applies the same incognito test through both profile endpoints. Other privacy surfaces remain AUD-08.
- Wallet top-up credit uses server-to-server Pesapal status verification, checks the merchant reference/currency/amount, and records idempotent ledger entries. Checkout callback alone is not evidence of payment.
- The previous Pesapal blocker for phone-account generated addresses was fixed and observed working with the installed OPPO app. Pending-wallet UX changes have passing widget tests but require an app release.
- Profile updates derive ownership from bearer authentication. Photo deletion resolves owned records. Verification documents use private storage. Several direct client wallet-credit/deduction routes refuse to operate.
- The corrected birthday picker uses a calendar-year boundary and does not confirm a birthday on cancellation. Blank saved dates no longer crash profile initialization.
- Tokens and newer account-scoped snapshots use secure storage. Android cleartext HTTP and iOS arbitrary transport loads are disabled in source.

## Compatibility and delivery order

1. **Immediate focused fixes:** AUD-01 output escaping; AUD-02 admin throttling/session rotation; patch the MIME dependency. These can be scoped without changing mobile API payloads. Validate admin rendering and login recovery before rollout.
2. **Next backend/mobile release:** account deletion cleanup, consistent privacy policy, correct guard-derived limits, booking time checks, and photo retry keys. Use disposable accounts/data and retain existing endpoint schemas where possible.
3. **Planned migrations:** verified phone enrollment, token lifetimes, adult-profile enforcement for existing incomplete accounts, and legacy media retirement need account-recovery/version strategies. Do not silently lock existing users out.
4. **Acceptance gates:** authenticated real payment with owner approval; notification retry and reversal tests; two-account block/visibility tests; safe deletion fixtures; booking concurrency tests; iOS device/build validation; signed release review.

## Reproduce and inspect

Run from the repository root:

```sh
php docs/audits/2026-10-30/reproduce.php
php docs/audits/2026-10-30/report_render.php
php orange_backend/tests/smoke/payment_reconciliation.php
cd Orange
/opt/flutter-3.47/bin/flutter test --no-pub
/opt/flutter-3.47/bin/flutter analyze --no-pub
```

The two audit reproductions intentionally demonstrate current defects. The HTML fixture contains harmless markup only and is not executed in a browser. All SQL in these reproductions uses an explicitly configured SQLite memory database. Syntax/dependency/test summaries are in `validation.json`. No credentials, bearer tokens, private account details, or signing-key passwords are included in this report.
