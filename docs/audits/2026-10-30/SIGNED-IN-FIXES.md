# Signed-in audit fixes — 30 October 2026

This records remediation of the 14 findings in [the signed-in audit](SIGNED-IN-MOBILE-AUDIT.md). Backend changes and the additive reliability migration are applied on this server. Mobile source is version **1.0.2 (4024)** and requires distribution through the existing Play application before current members receive the new interfaces.

| Finding | Implemented behavior |
|---|---|
| SI-01 | Local Home discovery applies the saved radius using coarse coordinate cells, preserving the location privacy policy. Missing viewer/candidate coordinates do not silently bypass the radius. Explicit Passport country discovery uses its separate country filter. |
| SI-02 | An unconfirmed Android photo send retains the same temporary file, reply and idempotency key. Success or explicit discard cleans the temporary file. A widget regression simulates a lost response, retries the actual file, checks identical request keys and verifies cleanup after success. The attachment sheet also scrolls on short screens. |
| SI-03 | Search captures the query, interest filter, offset and account identity. Older response generations are discarded. Transport errors end loading, preserve the query and expose Retry. Disposal invalidates pending callbacks and releases the text controller. |
| SI-04 | Rejected Home responses now produce an explicit recovery state with the server's reason when available, Retry discovery and Review preferences. Empty discovery has its own explanation. |
| SI-05 | Confirmed unpaid bookings receive a payment deadline: the earlier of 24 hours after confirmation and the service start. Reconfirmation does not extend it. Expired unpaid bookings stop consuming capacity immediately and cannot be charged; a bounded five-minute job persists their expired status under the same buyer/listing locks as checkout. Paid bookings are retained. Existing unpaid confirmations receive a full 24-hour migration grace period. Guest and admin screens display the deadline. Completed bookings do not permanently prevent provider listing edits. |
| SI-06 | Retained Likes refreshes on returning to the tab, foreground resume while selected, and return from the plan sheet. Sort is retained, overlapping loads are guarded and missing/hidden ages are omitted. |
| SI-07 | Community feed has stable descending-ID cursor pages, a next cursor and an end flag. The client sends that cursor and guards overlapping pagination. Legacy requests retain their response shape and empty-feed behavior. Visibility checks apply on every page. |
| SI-08 | Distance selection and legacy-value initialization enforce the same minimum of one as profile validation. |
| SI-09 | Party Tonight filtering now runs on the server using the explicit Uganda venue policy, Africa/Kampala. Before 06:00 it ends at that morning's 06:00; from 06:00 onward it ends the next morning. Device timezone no longer changes which parties are included. Event cards explain the venue timezone. Other venue timezones are not configurable in this release. |
| SI-10 | My services includes guest reservation itineraries/payment states, edit/resubmit for places and events, withdrawal from publication, editing unused slots, and availability enable/disable. Ownership/category checks and active-booking/issued-ticket protection run server-side. Edited offerings return to publication review. Provider views show local dates instead of raw UTC strings. |
| SI-11 | Home limits the scored candidate set to 300 after eligibility/radius/country filtering. Conversations return cursor pages of 50 with latest-message and unread information obtained in bounded SQL queries, with eager-loaded participants. Mobile can load earlier conversation pages. These changes bound application work; production-scale load acceptance remains a separate check. |
| SI-12 | Likes omits an absent/hidden age rather than displaying zero. |
| SI-13 | New mobile submissions include stable request keys. The backend serializes provider submissions, records a payload hash and response, replays the prior success and rejects reuse with different details. Place, event and availability submissions use this path. Successful forms close back to their refreshed review status. Keys remain optional for legacy clients. |
| SI-14 | Chat sync accepts up to 500 loaded message IDs and returns IDs removed by deletion or clear-history policy. The client removes them from loaded history, including rows outside the newest 50-message page. Each poll checks a rotating batch of up to 500 loaded IDs, so large histories are reconciled over successive polls without discarding intermediate pages. |

The signed Android update is built and validated; [download 1.0.2 (4024) for Play upload](https://ketua.sanaa.co/downloads/ketua-play-4024-2367ce2e34d1b38b/KETUA-1.0.2-4024.aab). See [the release report](../../releases/1.0.2-4024/README.md) for verification and distribution boundaries. The dedicated upload certificate matches the previous 4022 release.

The Profile header now has a labeled Settings action and direct Reservations, Tickets, Wallet and My services shortcuts. Explore labels the venue category “Date venues” and describes discovery beyond matching. Plans with no price for the selected period are unavailable for selection; no prices were invented.

## Verification

- Backend suite: **75 tests / 386 assertions passed**. New coverage includes radius/zero coordinates, stable feed pages and reverse blocks, unpaid deadlines/payment rejection, migration grace/paid retention, repeated confirmation, provider ownership/replay/review/issued tickets, availability changes, Kampala overnight filtering, conversation pagination and deletion outside the latest page.
- Flutter suite: **40 tests passed**, including nine new regressions for search races/failures, discovery rejection, valid distance initialization, retained Likes refresh, submission identity, existing-currency preservation, rotating deletion sync and photo retry/cleanup.
- Flutter analysis: **zero errors or warnings**, with existing and new informational style/deprecation findings recorded in the validation log.
- PHP syntax checks passed across 136 application/route/current migration files. Payment reconciliation smoke checks still pass with isolated fixtures.
- All eight affected admin pages passed 390px browser checks without JavaScript errors, and all eight also rendered against production data without mutations.
- The new `reservations:expire-unpaid` job appears in the five-minute scheduler. The additive `2026_10_30_210000_mobile_reliability` migration ran; it preserves existing paid records and financial history.
- OPPO recheck against the updated backend: after restarting KETUA without clearing data, the existing Play 4022 session returned to Home. The previously displayed 5,160 km suggestion was absent; the remaining visible suggestion was approximately 10 km away, consistent with the saved 25 km preference. Evidence: `/tmp/ketua-device-audit/37-backend-fixes.xml` and `.png`.

## Delivery boundaries

No real purchases, messages, bookings, service approvals or payouts were generated for testing. The OPPO still has its existing Play 4022 installation and user data. New mobile features require a Play-signed 4024 update; the upload key is not the device's Play App Signing key, so this work does not replace or uninstall that installation.

The provider share remains 100%, with no platform commission. Withdrawals remain disabled; enabling them still requires an operating payout process. Automated outbound transfers are not connected. Genuine production inventory, real payment/refund acceptance, provider delivery, push/SMS acceptance and iOS device validation remain external launch work. No empty catalog was filled with fictional offerings.
