# Mobile production fixes — 1 November 2026

Implemented against the current Flutter app and Laravel backend. Existing unrelated workspace edits were preserved.

## Financial retries

Purchases, coin transfers, withdrawals and gifts use an encrypted journal scoped to the signed-in account. Unconfirmed operations retain their request keys across navigation, process restarts and sign-out; confirmed operations retire their keys so a deliberate subsequent purchase remains possible. Changing submitted details creates a separate request identity. Existing server transactions and ledger checks remain authoritative.

This covers clients updated with this code. Earlier installed builds still keep request keys only in memory and require an update.

## Account access and notifications

- Phone accounts have an SMS password-recovery action. The backend verifies the requested number, a fresh phone-provider authentication, password confirmation and account status, then changes the password and revokes existing app tokens. Provider sessions predating that reset cannot recreate app tokens through the provider exchange.
- Registration and login transfer a push installation token away from any previous account. Token ownership updates are serialized. Logout clears visible local notifications, topic subscriptions and the installation token on a best-effort basis, including when server logout could not be confirmed.
- Personal pushes contain a generic update notice rather than a person's name or private message. Private details are obtained only after opening the authenticated app.
- Phone account creation is transactional with app-token creation so a database failure does not leave a half-created registration.
- The optional legacy password-login endpoint uses the same blocked-account checks, input validation, expiring tokens and device registration as normal login.

## Verification and private media

Rejected or failed verification submissions keep the form and selected documents available, close the loader, and do not mark the local profile as pending. Concurrent submissions are blocked.

Paid media downloads stream to private temporary files with a running byte limit and idle/overall deadlines. Redirects are rejected. Images use a bounded decode width. Partial downloads are deleted on failure; opened files are removed after the viewer closes; interrupted private files are removed at startup.

## Discovery and distance

- The swipe feed excludes already-liked and non-rewound acted-on profiles. Rewinding can restore a passed profile.
- Recommendations respect reciprocal age and gender preferences as well as existing blocks, incognito, adult-profile, photo, radius and fake-profile rules. Ranking considers shared interests, goals, languages, proximity, completeness, verification, activity and the existing boost/Pro signals.
- Local allowance reservations occur only for accepted swipe submissions. Definite rejections restore the reservation; unknown network outcomes keep it until retry/reconciliation. Reaching the in-flight cap does not consume another like.
- Exclusions sent by long-running swipe sessions remain bounded. Ads do not count as people when determining ad placement.
- Filtered matching uses the same radius and privacy policy as swipe discovery. Zero is a valid coordinate; missing, invalid and distant locations do not bypass the radius. Profiles without shared optional interests remain eligible unless explicit filters exclude them.
- Nearby filtering occurs before the result limit, avoiding an empty nearby list caused by an earlier global candidate limit.
- Public distances remain approximate and do not expose raw coordinates. Nearby cards identify the coarse area rather than presenting a false exact ten-kilometre distance.
- GPS updates refresh discovery. Responses from superseded distance/filter requests cannot overwrite the current results.

## Earn connected to Explore

Earn exposes application status, guidance and category-specific tools for AirStay, date venues, massage/spa, events/tickets, parties, live events and creator exclusives. It remains available from Explore. Place referrals select the relevant earning category.

Approved providers open forms preselected for their category. Pending applications cannot be overwritten or resubmitted; approved/suspended categories are protected; other categories can still be requested. Reapplications update overall account status appropriately. Currency selection follows enabled balances.

Approved creators can upload original private JPEG/PNG/WebP/MP4 content up to 25 MB, select a currency and price, and track publication status. Upload submissions have owned receipts and replay protection based on their content and form fields. Client-supplied creator or publication fields cannot change ownership or publish content. Administrators can preview private submissions and explicitly publish/unpublish them. Publishing requires creator-category approval; suspending that category removes its content from publication.

"Other services" remains an application for administrator review; no unsupported checkout or automatic payout flow is implied. Live event submissions do not enable unavailable live-streaming infrastructure. Existing hold periods, revenue shares, release approval and withdrawal/payment rules continue to apply.

## Validation and release boundary

- **88 backend tests / 459 assertions passed** against SQLite memory fixtures using PHP 8.2, matching the production FPM runtime.
- **53 Flutter tests passed**, covering lost responses, store recreation/account isolation, oversized streams, stale distance responses, quota reservation, failed verification and category application states.
- Flutter analysis has no errors or warnings; informational style findings remain.
- Payment reconciliation smoke tests pass using isolated fixtures.
- Android debug APK compiled successfully with Flutter 3.47. Existing Android Gradle Plugin/Kotlin upgrade notices remain; they did not fail the build.
- Debug artifact: `Orange/build/app/outputs/flutter-apk/app-debug.apk`, SHA-256 `ceaff95eac138c493cb7bf19bb8ac89fbac82d927549516ed5c751a4ceb98943`. This is a test build, not a published or Play-signed release.
- Read-only MySQL checks passed for swipe discovery, filtered matching, Earn and the rendered admin content view.
- Existing production migrations include the provider-submission and category tables; this change needs no additional migration.
- The active web-server upload limit accommodates the documented media size. New routes are registered.

No real SMS, payment, payout, message, verification approval or creator publication was performed for testing. Actual device SMS recovery, push delivery during account switching, iOS and store-signed upgrade acceptance remain release checks. Existing Play installations have not been replaced or uninstalled. No new store release has been published.
