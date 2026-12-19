# Signed-in mobile experience audit — 30 October 2026

Historical findings below have now been remediated in backend/mobile source. See [the remediation and verification report](SIGNED-IN-FIXES.md) for current behavior and remaining delivery boundaries.

## Conclusion and scope

The signed-in navigation works on the connected OPPO, but the app is not verified end to end for every feature. This review found remaining functional defects, incomplete provider operations and launch configuration gaps. Prioritize the defects below before a broad rollout of the prepared 4023 update.

Two different builds are involved: the OPPO runs Google Play version **1.0.0 (4022)**; the current source and signed upload bundle are **1.0.1 (4023)**. Device observations apply to 4022. Source findings apply to the reviewed current source unless stated otherwise. The new category/provider forms were not installed over the differently signed Play application. One physical OPPO is reachable through two ADB identifiers; these are not two independently tested devices. No iOS device is connected.

This was an audit, not a remediation deployment. No production application logic, account preferences, approvals, messages, bookings, charges or payout settings were changed. Test fixture writes were isolated. The app installation, signed-in session and user data were preserved.

## Device results

The phone initially displayed the splash error “Unable to connect. Check your connection.” Tapping Retry recovered the existing signed-in session. Android reported a validated Wi-Fi connection. The underlying cause was not established; this single observation does not establish a server outage or permanent startup failure.

| Area | Observed on OPPO 4022 | What this establishes / limits |
|---|---|---|
| Home / Swipe | Profile cards and Pass, Like, Star, Rewind, Share and preferences controls render | Navigation/rendering checked; no likes, paid actions or shares were submitted |
| Explore | Six primary experience tiles render and route to their matching screens | Correct routing; no claim that empty inventory supports a completed booking |
| Party Tonight | Parties screen opens with empty state | Catalog read/render only |
| Dating venues | Budget/address filters and empty results render | No published venue to exercise quote/payment |
| AirStay | Stay collection filters and empty state render | No published stay to exercise dates/capacity/payment |
| Massage & spa | Spa collection and empty state render | No published service to exercise reservation |
| Reservations | Reservation empty state renders | No booking was created or cancelled |
| Events & tickets | Experiences screen and empty state render | No real event/ticket acceptance test |
| Likes | Sorting controls, count zero and empty state render | No incoming likes available to test like-back/unlock |
| Messages | Inbox and no-conversations state render | No real conversation available; no message or photo sent |
| Profile | Saved profile, photos, Edit, Earn and Plans entry render | Account data retained; no profile save performed |
| Earn | Earnings, listing, wallet and exclusives entry points render | Legacy application screen, not the new 4023 category form |
| Wallet | UGX balance, gift coins, reload amount and payment-check controls render | No checkout initiated and no charge authorized |
| Earnings | Existing application status and balances render | Explicitly reports withdrawals awaiting administrator setup |
| Settings | Account options and discovery preference screens open | No switches, preference values or account settings were saved |
| Discovery preferences | Saved radius is 25 km; gender and age controls render | Confirms the observed 5,160 km Home suggestion violates the displayed local radius |
| Plans | Gold price, currency/period selectors and current Free status render; Pro says “Price not set” | Catalog display only; no plan selected for purchase |
| Edit profile | Existing photos, cover order controls and form sections render | No photo was edited/removed and no profile was saved |
| Notifications | Personal/Platform tabs and “No updates yet” render | Notification list read only; delivery and tap routing require controlled provider testing |

Recent captured logcat contained zero `FATAL EXCEPTION`, `Unhandled Exception` or `RenderFlex overflowed` markers. This is a bounded log sample, not proof that every screen or failure path is crash-free. Private screenshots/UI dumps are retained locally under `/tmp/ketua-device-audit/` and are not included in public downloads.

## Confirmed defects and risks

Evidence labels: **device** = observed on the installed phone; **reproduction** = demonstrated with controlled isolated fixtures; **source** = traced reachable implementation, without deliberately triggering it on a live account.

| ID / priority | Finding and user impact | Evidence | Required correction |
|---|---|---|---|
| SI-01 / High | Home discovery does not enforce the saved distance preference. It filters age/gender but ranks all eligible profiles without a radius filter. The phone displayed a profile approximately 5,160 km away while its saved discovery radius was 25 km. | Device: Home and preference screen; source: `UsersController::getExplorePageProfileList`, `scoreRecommendations` | Apply the chosen distance server-side with an explicit missing-location policy. Define how Passport overrides local discovery; do not silently expand radius. |
| SI-02 / High | Failed Android photo-send retry loses the file. `_photo()` retains `_pendingPhoto` and its key after an unconfirmed send, then unconditionally deletes `selected.path` in `finally`. The next retry references a missing file. | Source: `server_chat_screen.dart`, `_photo`, especially deletion around line 707 | Retain the private temporary file until confirmed delivery or explicit discard; preserve the same idempotency key; clean up on success/discard. Add a real failed-upload/retry test. |
| SI-03 / High | Search results can mix different queries. Once the debounce starts a request, changing the query does not invalidate it. A delayed Alice response is appended after Bob results while the field still says Bob. Failures also lack `try/finally`, timeouts and a disposed-state guard. | Two-response reproduction passed; `search_screen_view_model.dart` around lines 59–103 | Use a query generation/token, capture query/filter/offset, ignore obsolete responses, handle errors and disposal, and expose Retry. |
| SI-04 / Medium | Home treats a rejected discovery response as an empty deck. `exploreScreenApiCall` reads `value.data` without checking `value.status`; `FullImageView` has a generic no-data state with no clear reason or recovery action. | Isolated rejected-response reproduction; `explore_screen_view_model.dart`, `full_image_view.dart` | Distinguish loading, no matches, offline, profile completion, authentication expiry and server rejection. Add Retry and preferences actions. |
| SI-05 / High | A confirmed unpaid reservation consumes capacity indefinitely until staff/guest intervention or service time. Only the initial `requested` hold has a 24-hour expiration; `confirmed` reservations count regardless of payment age. A 30-day-old unpaid confirmation still occupied the only future slot in a fixture. | Reproduction: one test/two assertions; `PlaceController::slots`, `reserve`, `review` | Add an agreed payment deadline and explicit expired state, transactional expiry/release, and a reconciliation-safe checkout boundary. Show the deadline in mobile/admin. |
| SI-06 / Medium | Retained Likes does not refresh on returning to the tab or after returning from Gold purchase. The screen loads in `initState`, manual refresh or like-back only; the dashboard badge can change independently. | Source: `incoming_likes_screen.dart`, dashboard retained tabs | Refresh on tab activation, resume and purchase return, preserving sort/scroll and debouncing requests. |
| SI-07 / Medium | Feed “load more” has no real pagination contract. Mobile sends no cursor/offset; backend returns a random set capped at 50. Repeated requests shuffle/deduplicate overlapping rows, do not guarantee older coverage and have no end condition. Loading a populated feed also lacks an in-flight guard. | Source: `FeedScreenViewModel::fetchFeedData`, `UsersController::fetchHomePageData` | Add a stable cursor/order, has-more flag and request guard. Keep explicit refresh distinct from pagination. |
| SI-08 / Medium | The distance slider permits zero while profile update validates a minimum of one. Selecting the lowest value produces an unsavable preference. | Source: `find_matches.dart` (`Slider.min=0`), `UsersController` profile validation (`min:1`) | Align the slider, local validation and API bounds; test the minimum value. |
| SI-09 / Medium | “Party tonight” always ends at tomorrow 06:00 in device-local time. At 01:00 it includes another day's parties through the following morning, and travelers use their phone timezone rather than a venue policy. | Source: `experiences_screen.dart` around lines 61–66 and its build-time filter | Define the nightlife window, including the before-06:00 case and venue timezone. Apply one shared rule on the server and display the timezone. |
| SI-10 / Medium | Provider management is incomplete for ongoing operations. New mobile screens submit places/events and add slots, but cannot edit/resubmit existing rejected offerings, withdraw an event, or change/disable existing availability. Booking summaries are buried in the listing-submission screen and omit booked slot dates in the owner API. | Source: `provider_services_screen.dart`, `ListingRequestScreen`, `PlaceController::ownerReservations` | Add a provider workspace with category status, guest itinerary, service details, edit/resubmit and safe availability withdrawal. Keep changes to sold/booked terms protected. |
| SI-11 / Medium | Several core endpoints materialize unbounded datasets before filtering/returning: Home loads all matching profiles plus photos and ranks them in PHP; conversation listing loads every conversation and runs latest-message/unread queries per row. Growth increases memory, query count and first-screen latency. | Source: `getExplorePageProfileList`, `scoreRecommendations`, `ChatController::conversations` | Bound/paginate candidate queries and conversations, batch latest/unread retrieval, then measure realistic data volumes. No production load test was run. |
| SI-12 / Low | Incoming Likes renders `fullname, user.age` directly. A hidden/absent public age becomes zero in `UserData.age`, producing a misleading “name, 0”. | Source: `incoming_likes_screen.dart`; `UserData.age` | Use the shared age-aware label and omit missing/hidden ages. |
| SI-13 / Medium | Provider offering submissions lack idempotency keys or a completed-state transition. A lost response followed by retry can create another pending place/event; after success, unchanged forms can submit again. | Source: provider event form and listing submit; corresponding insertion endpoints | Add per-submission request keys and payload matching, return the existing submission on replay, then show its review status. |
| SI-14 / Medium | Previously fetched older messages can survive a later server deletion. `_load()` preserves every local row older than the newest fetched page and the backend excludes deleted rows rather than returning tombstones. An already-loaded older deleted message is not reconciled away by normal polling. | Source: `server_chat_screen.dart` around lines 293–299; `ChatController::messages` | Return deletion/clear events or a sync cursor and reconcile loaded/cache rows. Test deletion of a message outside the newest 50. |

The source findings above are not all covered by the existing passing suites. A passing suite does not establish the absence of these defects. Prior fixes remain documented separately; this review does not claim that earlier addressed bugs have reappeared.

## Production readiness limitations

Read-only configuration checks confirmed `host_creator_bps=10000`, **withdrawals_enabled=false**, **zero published approved places**, and **zero published, non-preview, unended experiences**. Therefore:

- The 100% provider share is saved, but withdrawal requests remain deliberately unavailable. An operating payout process, support ownership and reconciliation must be ready before enabling them. No payout flag was changed during this audit.
- AirStay, spa, date-venue and event empty states correspond to real inventory, not merely hidden mobile routes. Genuine approved offerings are needed to verify and launch those features. No fictitious inventory was published.
- Outbound transfers remain external/admin-recorded. Automated mobile-money or bank payouts are not connected.
- The prepared 4023 update has not been distributed through Play. A Play-signed internal-track build is needed to test upgrades without replacing the current signing identity or uninstalling users' app data.
- The device's plan catalog displays an unconfigured Pro price for the selected currency/period. Complete intended catalog pricing or hide unavailable combinations; do not present a missing price as a purchasable plan.
- iOS, SMS delivery, real Pesapal completion, service delivery, refunds on a real funded account, external payouts, concurrent devices and push delivery remain acceptance gaps. No live charges, SMS sends or messages were initiated.

## Product and interface improvements

**Home:** Keep the swipe interaction, but prioritize trustworthy filters, a clearer empty/error state and visible unsaved-swipe recovery. Make Boost availability clear before opening its dialog. Label icon-only controls for accessibility. Preserve card/deck state across tab changes and avoid silent radius expansion.

**Explore:** Replace the generic dating-oriented introduction with discovery of places, events and connections. Rename the venue tile “Date venues” so it is distinct from matching. Show live inventory/availability cues and meaningful empty-state actions. Offer search by destination/date/party size, a clear per-night or per-session price and an itinerary. The present AirStay flow is slot selection rather than a date-range accommodation experience; photos, check-in/out information and booking support should be part of the intended premium experience.

**Likes and Messages:** Refresh counts and lists consistently. The inbox needs a visible unread summary, avatars, last-message time and search as conversation volume grows. Notification taps currently open the general notification screen; add explicit, authenticated destinations for chat, reservation and earning updates. Do not treat notification receipt as proof an underlying action succeeded.

**Profile and Earn:** Put Settings/Account under a labeled gear/menu, rather than only an unlabeled image button over a photo. Keep Edit profile secondary to an account summary with Reservations, Tickets, Wallet and My services. Show provider category approval, publication status and the next action together. Explain “available”, “held”, “pending review” and “withdrawal requested” as separate money states. Show dates in the user's local time with timezone context rather than raw UTC database strings.

**Payments and support:** Explain refunds and payment deadlines before purchase, provide payment/order references that can be copied to support, and retain exact error reasons for cases needing review. Continue to keep gift coins separate from cash. A wallet screen opening is not evidence that provider checkout or bank/card challenge redirects have completed successfully.

## Verification and recommended order

Baseline rerun: **31 Flutter tests passed**; **62 backend tests / 341 assertions passed**. Additional isolated audit probes reproduced **two mobile defects** and **one unpaid-capacity defect (two assertions)**. Probe sources/logs are in `signed-in-reproductions/`; they assert the observed defects and are intentionally outside the regular suite. No application fixes were applied in this audit.

1. Correct SI-01, SI-02, SI-03 and SI-05, then add regressions for the actual failure paths. Address SI-04 so operational/authentication failures are actionable.
2. Correct refresh/pagination, the invalid preference boundary, and older-message deletion reconciliation. Add provider edit/resubmit/availability operations with the same ownership/category and sold-inventory protections.
3. Prepare genuine approved test inventory and disposable accounts, then verify both guest and provider flows, including replay, cancellation, payment hold and support review. Establish the payout operating process before changing its disabled flag.
4. Build a new version after corrections, upload to the existing Play application's internal track, and verify upgrade/session preservation on the OPPO plus another device. Complete iOS signed-build acceptance separately. Do not describe 4022 device navigation checks as validation of the new 4023 forms.
