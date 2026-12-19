# Audit remediation — 30 October 2026

The subsequent signed-in mobile audit's 14 findings are addressed in [the signed-in remediation report](SIGNED-IN-FIXES.md), including backend deployment, device recheck and mobile release requirements.

Explore administration, provider category approvals, booking/ticket wallet payments, refunds and host earnings are covered in [the Explore implementation report](EXPLORE-OPERATIONS-IMPLEMENTED.md), including current validation and release requirements.

Backend and Flutter fixes have been applied in the working tree. Backend schema additions and maintenance scheduling have also been applied on this server. The connected OPPO retains its existing Google Play installation and user data; the changed Flutter source still requires a signed mobile release.

| Finding | Implemented change | Remaining qualification |
|---|---|---|
| AUD-01 | Escape user and post report text at HTML output; validate submitted text types and lengths. | Regression checks use harmless markup in isolation. |
| AUD-02 | Throttle admin login by account and IP; validate credentials; rotate login sessions; invalidate logout sessions and CSRF tokens. | Administrator MFA remains additional work. |
| AUD-03 | Require an adult birthday for social APIs, with setup, account recovery/support, and financial-account access retained. | Existing incomplete profiles must complete setup before social use. |
| AUD-04 | Use the authenticated mobile guard for API and money rate-limit identities. | Shared unauthenticated IP limits remain intentional. |
| AUD-05 | Revalidate enabled, matching, future booking slots under the listing lock before confirmation. | Production booking/concurrency acceptance has not been performed. |
| AUD-06 | After confirmed backend deletion, attempt provider cleanup and always clear the local session and leave the account screen. | Provider SDK deletion is best effort; backend cleanup retries separately. |
| AUD-07 | Transactional account deletion, token revocation, relation/counter cleanup, message tombstones, reservation cancellation, and a durable cleanup outbox for files/Firebase. Retain financial records. | Legacy identities without a stored verified Firebase UID need inventory. Provider deletion permissions need external verification. |
| AUD-08 | Centralize profile visibility across discovery, profile retrieval, follows, saved/liked profiles, feeds, stories, short videos, and new conversations. Honor reverse blocks and eligible incognito subscriptions. | Existing conversations retain their participant policy. |
| AUD-09 | Replace the incompatible people map with a nearby list; use coarse locations for nearby searches and distance buckets; avoid fake zero-coordinate markers. | New UI requires mobile release. |
| AUD-10 | Require a fresh signed Firebase token matching the phone number for new enrollment; make phone resolution neutral; add SMS enrollment UI. Preserve existing password login. | Firebase configuration could not be read with available credentials (HTTP 403). Actual SMS delivery, provider settings, and device acceptance remain unverified. |
| AUD-11 | Update installed and locked symfony/mime to 7.4.22 and its compatible polyfill dependency. | Composer audit reports no production advisories at verification time. |
| AUD-12 | Retain the selected photo, reply, and idempotency key across unconfirmed sends and retries. | Lost-response behavior still needs device acceptance testing. |
| AUD-13 | Reject new writes through the obsolete public upload endpoint with an update-required response; current inbox uses private media. | Existing public media needs an ownership/retention inventory before removal. Older clients using that endpoint must update. |
| AUD-14 | Catch failed privacy-setting requests, restore confirmed state, show retry feedback, and prevent overlapping writes to the same setting. | Mobile release required. |
| AUD-15 | Give new mobile tokens a one-year expiry; assign legacy tokens a one-year migration window when next used. Add session inventory and revocation APIs. | No blanket forced logout; a session-management UI and suspicious-session monitoring remain possible enhancements. |
| AUD-16 | Migrate cached profiles to secure storage; serialize profile writes against logout; clear legacy plaintext; disable Android backup; ignore future keystores. | The existing tracked signing key was untouched. Establish its release role and exposure, then perform authorized key/history remediation separately. |
| AUD-17 | Add bounded, locked payment reconciliation and retryable account cleanup commands; schedule them every ten and five minutes respectively. Install the Laravel scheduler cron. | Payment reconciliation reads provider status; it does not initiate charges. Operational alerting remains to be configured. |
| AUD-18 | Add backend regressions, secure-storage Flutter tests, and a GitHub validation workflow. Hide unavailable live-streaming entry points. | CI has not run remotely. iOS, signed-release device tests, real payment completion, SMS, payouts, and infrastructure/load tests remain release checks. |

## Validation

- Backend: 24 PHPUnit tests, 78 assertions, all passing using isolated SQLite fixtures.
- Payment smoke: reject incorrect amount, credit once, reverse once, preserve real email, shorten generated phone billing aliases, reject unsafe checkout ports; all passing in SQLite memory.
- Flutter: 29 tests passed; analyzer reports zero errors, zero warnings, and 201 informational findings.
- PHP syntax: 169 files checked, zero failures. Composer audit: no production advisories or abandoned packages reported.
- Android: ARM64 debug APK built successfully from the final Flutter source at `Orange/build/app/outputs/flutter-apk/app-debug.apk`.
- No real charge, SMS request, booking, production account deletion, or payout was submitted as part of remediation testing.

## Server changes and delivery

Three additive migrations create the account-cleanup outbox, verified identity metadata, and identity tombstone hash. The cleanup and payment commands are registered in the Laravel scheduler. `/etc/cron.d/ketua-maintenance` runs `schedule:run` as `www-data`; its repository copy is `orange_backend/ops/ketua-maintenance.cron`. A bounded provider-status reconciliation completed successfully, and the cleanup worker ran with no pending tasks.

The backend preserves existing password sign-in and existing tokens during migration. It deliberately requires updated software for new phone enrollment without ownership proof and obsolete public-media uploads. Existing media was not bulk removed. Privacy enforcement also means incomplete adult profiles need setup and blocked/hidden profiles are no longer available through alternative reviewed endpoints.

The Android debug APK is a build-validation artifact. It cannot replace the Google Play installation with a different signing identity. Publish these mobile changes through the existing authorized signing/release process; do not uninstall the OPPO app to install the debug build.

Open release work: confirm Firebase Phone Auth configuration and deletion IAM, validate SMS on a disposable account, inventory legacy provider identities/public files, review the tracked keystore, configure admin MFA/operational alerts, and complete signed Android/iOS and controlled payment acceptance. These external and release checks prevent declaring every audit item fully closed.

## Admin profile editing

The admin-only `GET/POST /editUser/{id}` editor now supports profile text, birthday, gender, preferences, interests, languages, location, social links, privacy/account flags, sign-in identity/email, phone-account number changes, and password reset. Photos can be uploaded, replaced, reordered (first retained photo is primary), or removed, including all photos for moderation. Profile and photo database changes commit together; failed saves clean staged uploads and retain original files. Uploads are restricted to six photos, JPEG/PNG/WebP, 10 MB and 25 megapixels each, and 45 MB per save.

An HMAC revision prevents silently overwriting intervening profile/photo changes. Ordinary edits retain mobile sessions; password/identity changes and account blocking revoke that user's sessions. Identity changes clear the old stored provider linkage and phone verification. Financial balances and provider-managed identifiers remain under their dedicated controls rather than arbitrary profile-field writes. Existing legacy admin endpoints remain available for their existing callers.

Validation after this change: 38 backend tests, 140 assertions, all passing. Browser checks on an isolated fixture passed for photo ordering/removal, primary-photo labeling and a 390px viewport. The actual user #38 page rendered successfully in a read-only check; no live profile was changed. Mobile source and installed apps do not need an update for this admin editor.

## User details and private phone storage

Rebuilt the admin-only user-details page with a contact card, profile/photos/preferences, privacy/location, account and sign-in status, wallet/earning account/memberships, recent orders/reservations, paginated posts and active stories. Clear edit links lead to the expanded editor. Empty values and missing relationship goals render explicitly, rather than crashing or assigning misleading defaults. Removed the obsolete partial edit form, photo-delete GET controls, and password-hash display from this page. Moderation actions use CSRF-protected POST requests with confirmation and visible errors.

Account #45 is a legacy phone account whose original number was never saved; its SHA-256 sign-in identity cannot be reversed. Migration `2026_10_30_180000_store_private_phone_numbers.php` adds nullable encrypted phone storage and has been applied on this server. Verified enrollment stores the proven number; successful legacy phone/password sign-in records its supplied number without granting SMS verification. Provider sign-in records a number only when present in verified claims. Admin contact/phone edits clear stale verification. Phone numbers are hidden from both user models' JSON serialization and remain absent from public profile DTOs. Existing accounts are not forcibly logged out or bulk modified.

Validation: 40 backend tests and 159 assertions passed; payment reconciliation smoke checks and PHP/JavaScript syntax checks passed. Browser checks on an isolated fixture passed at desktop and 390px widths. User #45's actual details page rendered in a read-only check; no phone number was invented or user data changed. The admin page changes and phone capture work with existing phone-login clients without a mobile release.

## Admin workspace and earning approvals

Polished the shared sidebar, toolbar and content layout with consistent spacing, grouped navigation, clear active links, an independently scrolling sidebar, and a mobile navigation drawer. Earn now sits directly below Workspace, with distinct Earning applications and Earnings & payouts links. Pending application counts appear throughout the shared layout.

`/earning-applications` is a dedicated admin-only approval page. Pending applications show applicant identity, profile links, earning plans and decision notes beside Approve earner / Do not approve controls. Other statuses can be filtered. `/earnings-admin` retains earnings release, policy and withdrawal management. No applications were approved or paid during validation.

The dashboard now starts with real review queues and earning-approval shortcuts, then shows activity and recent users. The Users directory uses server-rendered search, account/profile filters, pagination and explicit profile/edit links; bulk actions retain confirmation and admin authorization. Legacy mobile and admin API routes remain unchanged. The chart uses local SVG rendering and a retry state without the external chart dependency.

Validation: 43 backend tests and 184 assertions passed. Production Users, Dashboard, Earning applications and Earnings & payouts views rendered in read-only checks. Browser fixture checks passed for desktop/390px layouts, mobile navigation, selection controls, chart rendering and application approval visibility, with no JavaScript errors. Production had one pending earning application at verification time; fixture screenshots contain sample accounts and are not production records.

Follow-up: isolated the sidebar list from the legacy `.sidebar-menu` selectors and versioned its stylesheet using the file modification time, addressing overlapping labels, old active highlights and cached styles. AirStay now has a direct Workspace menu entry at `/airstay-admin`; its listings, availability and reservations are restricted together to accommodation (`stay`) records. New accommodation forms default to AirStay/night. All places & bookings remains available separately. Validation: 44 tests, 193 assertions passed; the actual AirStay page rendered read-only, and desktop/mobile sidebar checks passed without JavaScript errors.

## Places hospitality redesign

Replaced the long stack of listing forms with a property-card collection, readable currency prices, publication badges, category/status/search filters, and a dedicated reservation desk. Uses actual cover-image URLs with an honest missing-image state; no invented ratings or booking activity. The same design serves Places and AirStay, with an accommodation-only collection retained for AirStay.

Manage opens a selected listing in a native dialog side panel with grouped details, location, pricing, review/publication and availability forms. New listings use a separate create panel. Existing POST contracts, pricing validation, booking locks, hold expiry and payment behavior are unchanged. The editor retains failed listing input, automatically aligns pricing units when categories change, and keeps UTC availability fields explicitly labelled. Reservation timestamps are displayed in EAT. Listing/booking summaries describe the bounded latest records rather than claiming unbounded totals.

Validation: 47 backend tests, 212 assertions passed. Actual Places and AirStay collection views rendered read-only. Browser fixtures passed search/category/status/reset controls, selected/create dialog, automatic category/unit selection, desktop and 390px layouts, without JavaScript errors. No production property or reservation was changed.

## App launcher and Workspace-style header

Replaced the flat navigation groups with ten apps, each containing expandable sidebar items. Earn links to applications, overview, earnings release, withdrawal requests and payout policy. Premium links to paid content, packs, allowances, sponsored cards, plans, coins and gifts. AirStay retains its own collection, reservations and create-stay entries. Navigation metadata lives in `config/admin_apps.php`; existing route authorization remains unchanged.

The shared header now includes a working app-grid launcher, local app/page search with keyboard navigation and an empty state, an application-count notification link, and an account/settings/sign-out menu. The sidebar supports desktop collapse and a mobile drawer. Premium and earnings sections have stable anchors for their submenus. Styles and scripts use file-based cache versions, and the new navigation uses independent selectors to avoid the legacy theme conflicts.

Validation: 48 backend tests, 263 assertions passed. Tests verify configured routes, current-app expansion and approval visibility. Browser fixture checks passed for launcher/submenus, page search, account menu, desktop collapse and 390px mobile navigation without JavaScript errors. Actual Premium content and earning pages rendered in read-only checks. No approvals, payouts or account changes were submitted.

Navigation refinement: the sidebar now renders only the current app's items, headed by the selected app's name and description. Other apps remain accessible through the header launcher, global page search and sidebar Switch app control. Removed the all-app accordion from the sidebar. Validation: 48 tests, 265 assertions passed; browser checks confirmed only Earn sections appear on the earning page, while all ten apps remain in the launcher and desktop/mobile navigation works without JavaScript errors.

## Profile editor presentation

Reworked the edit-user page into six focused tabs with a member summary, consistent form spacing, photo controls/previews, clear save actions and unsaved-change feedback. Tabs retain all form values and submit through the existing atomic update route. Browser validation reveals the tab containing the first invalid input; returned server errors highlight their fields and open the relevant tab. Corrected duplicate photo-container IDs so photo ordering always targets the intended grid. Photo replacements preview locally before save. No profile data was changed during validation.

Validation: existing 48 backend tests passed. Browser fixture checks passed for tab persistence, photo order/removal, unsaved-state feedback, hidden-field validation, unique element IDs and 390px layout with no JavaScript errors. User #37's actual editor rendered in a read-only check.
