# Mobile Explore and admin coverage

Historical baseline: the gaps below were recorded before implementation. See [the implementation and verification report](EXPLORE-OPERATIONS-IMPLEMENTED.md) for the current behavior and remaining release requirements.

Source and read-only database review, 30 October 2026. This maps current code, not a claim of end-to-end device/payment acceptance. No listings, events, bookings, tickets or payments were created or changed.

## What AirStay currently controls

`/airstay-admin` is the accommodation-only administration surface for the Places subsystem (`category=stay`). It supports listing creation/editing, title/description/address/coordinates/inclusions/cover URL, nightly price range, currency, review notes, approval and publishing. A selected listing supports adding exact-price availability with capacity. The reservation desk supports confirming, rejecting or cancelling existing member requests and recording review notes. Listings and reservation APIs read these same tables.

The underlying booking logic locks the listing during capacity allocation, allows consecutive AirStay nights up to seven slots, requires 24-hour night slots, holds requested capacity for 24 hours, and prevents confirmation of started/disabled/missing slots. It does not collect money for place reservations. Admin-created listings have no host assignment field; a member-submitted listing retains its owner ID. Owner-facing mobile booking views are informational; administration confirms requests.

This is not a complete accommodation operations system. Existing slots cannot be edited/disabled through the current admin UI. There is no multi-room inventory model, image gallery, seasonal pricing calendar, cancellation-policy engine, accommodation checkout, venue refund flow or accommodation-host settlement/payout workflow. The desk currently displays request creation time, quantity and quote rather than a full guest itinerary with booked slot dates. Records are bounded latest lists, not fully paginated operational history.

## Mobile-to-admin map

| Mobile feature | Source of truth / transaction path | Current admin coverage | Material gap |
|---|---|---|---|
| Party tonight | Experiences, `category=party`; mobile filters upcoming starts before next 06:00 in device-local time | Experiences editor: title, venue, dates, capacity, price, publish/demo flags | No distinct party queue, attendee/ticket operations or venue-local timezone policy |
| Dating tile | Places, `category=date` (date venues, distinct from profile matching) | All places collection/filter, listing details/approval, availability, reservation decisions | No dedicated date-venue admin app/submenu or slot editing |
| AirStay | Places, `category=stay` | Dedicated stay collection, listing editor, availability creation, reservation decisions | Accommodation operations and settlement gaps listed above |
| Massage & spa | Places, `category=spa` | Same Places workflow using per-session prices | No therapist/resource calendar or separate spa operations UI |
| Reservations | Places reservations across date/stay/spa; member can cancel | All places reservation desk, plus stay-only desk in AirStay | No unified searchable booking history, full itinerary display, or payment/refund management |
| Events & tickets | Experiences, `category=event`; free reservation endpoint or paid wallet ticket purchase | Experiences editor controls publication, time, price and capacity | No attendee registry, ticket lookup/check-in, ticket cancellation or event refund UI |
| Live events | Experiences, `category=live` | Experiences editor | An event record does not create a live broadcast; streaming is a separate provider-dependent feature |
| My tickets | `experience_tickets` joined to experiences | No dedicated ticket-administration screen | No support lookup, admission check-in/revocation or ticket history screen |
| Creator exclusives | Private premium content, wallet unlocks, creator sales | Premium paid-content creation/edit/publish/price/media fields | No consolidated content sales/dispute dashboard; creators cannot publish this catalog from the reviewed mobile screen |
| Community feed / stories | Post/story APIs | Community posts/stories and per-user content removal | Separate workflows from Places/Experiences; not controlled by AirStay |
| Short videos | Short-video feed/upload/likes/view APIs | No dedicated admin route/page found | Moderation queue and takedown UI absent |
| Earn | Earner application, funded-gift/content earnings, released balance and withdrawal request | Earn application review, release, policy and external payout recording | Venue/event-host settlements are not integrated with this earning flow |
| Wallet, plans, Super Likes, gifts | Pesapal top-up → cash wallet → purchase; gift coins are distinct | Premium catalogs, plans/currencies, gifts; per-user wallets and latest orders; earning payouts | No dedicated global payment/ledger/reconciliation-support dashboard |

Explore's relationship-goal cards additionally link to dating discovery, with catalogs under Discovery. They are not venue reservations. Boost is a coin-debit profile-visibility feature, not a place or event promotion tool.

## Ticket payment distinction

The current mobile Experiences screen sends paid tickets through `confirmAccountPurchase(kind: ticket)` and `Commerce::price/apply`, which validates publication/demo state, enabled currency, event capacity and existing tickets, then issues the ticket after wallet purchase. Free events use `ExperienceController::reserve`. The free-reservation endpoint intentionally rejects paid events; that rejection does not mean the wallet ticket path is absent. Both the Experiences admin explanatory text and the paid-event rejection message still say checkout is unavailable until configured, which is outdated/confusing relative to the wallet purchase path. Successful real-money ticket acceptance was not executed in this review.

Place reservations have a different contract: request/confirm/cancel with no online payment. Confirming an AirStay reservation does not debit a wallet or create host cash earnings. Approving an earning application also does not turn a place listing or event ticket into a host settlement.

## Current production content

Read-only aggregate checks found zero place listings (all three categories empty). Experiences contained one party, one event and one live-event record; all three were previews, with no currently published, unended record. This explains empty live catalogs without implying that the admin feature itself is absent. No sample or fictitious listings were published to fill them.

## Suggested implementation order

1. Make the app navigation mirror the mobile feature areas: dedicated Places date/spa sections and Experiences party/event/live/ticket sections; retain AirStay as its own app.
2. Add operational booking tools: searchable reservations with stay/slot dates, guest/host context, status/history, and safe slot editing/withdrawal against booked capacity.
3. Add ticket operations: attendee list, ticket lookup, admission/check-in, and defined cancellation/refund behavior linked to wallet orders.
4. Define venue/event commerce policy before implementing checkout and host settlements; do not reuse creator earnings without an explicit business rule.
5. Add global payment support/reconciliation visibility and short-video moderation.
6. Replace stale ticket-checkout wording and validate complete flows with disposable fixtures and controlled device/payment acceptance.

## Reviewed code

- `Orange/lib/screen/explore_screen/explore_hub.dart`
- `Orange/lib/screen/explore_screen/places_screen.dart`
- `Orange/lib/screen/explore_screen/experiences_screen.dart`
- `Orange/lib/screen/profile_screen/earn_screen.dart`
- `orange_backend/app/Http/Controllers/PlaceController.php`
- `orange_backend/app/Http/Controllers/ExperienceController.php`
- `orange_backend/app/Services/Commerce.php`
- `orange_backend/app/Http/Controllers/CommerceAdminController.php`
- `orange_backend/app/Http/Controllers/ShortVideoController.php`
- `orange_backend/routes/api.php`, `orange_backend/routes/web.php`
- `orange_backend/config/admin_apps.php`
