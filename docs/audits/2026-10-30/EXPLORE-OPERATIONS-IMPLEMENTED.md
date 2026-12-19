# Explore operations implementation — 30 October 2026

This supersedes the gap inventory in `EXPLORE-ADMIN-COVERAGE.md`. Backend source and the two additive migrations are applied on this server. A signed Android 1.0.1 (4023) upload bundle has since been built and validated using the previous release's upload identity; see [the release report](../../releases/1.0.1-4023/README.md). It has not been submitted to Google Play because no publishing connection is configured. iOS still needs a Mac/Xcode release build.

## Admin and provider workflows

- The app launcher now includes AirStay, Places, Experiences, Earn and Community. The sidebar shows the selected app's sections. Places has date venues and spa; Experiences has parties, events, live-event records and ticket operations.
- Earn applications record individual service categories, the proposed service plan and the applicant's justification. Admins can approve, decline or suspend each category separately, with review notes. Approval for one category does not grant another category's publishing or payout rights.
- Supported categories are AirStay, events and tickets, parties, massage and spa, date venues, content creation, live hosting and other services. “Other” records a proposal for manual review; it does not invent a checkout product.
- Approved providers can submit places, availability and events from the updated mobile interface. New offerings await separate publication review. Admins can assign an approved provider to an offering.
- Admins can edit unbooked availability, disable unused slots, review reservations with their booked dates, and search ticket holders. Ticket check-in and cancellation have explicit controls. Paid reservations prevent unsafe changes to their inventory; sold events retain their commercial terms.
- User details provide block, ban and explicit restore actions with a reason. Blocking or banning revokes API tokens and removes the provider's offers from public Explore. Ordinary profile editing cannot silently lift a ban. Short videos have an admin hide/restore queue.

## Payment, refund and payout behavior

Guests use their existing cash wallet, funded through the existing Pesapal top-up flow. A paid place reservation must be confirmed before wallet payment. Paid event tickets use wallet checkout. Purchase requests validate the quote, ownership, currency, publication, category approval, capacity and future service time. Order replay does not create a second charge or host sale.

Host revenue is recorded against the paid reservation or ticket, with the service category and agreed provider share captured on that sale. **The owner selected 100% to the provider with no platform commission.** Production `host_creator_bps` is now 10000, verified after saving and recorded in the admin audit log. The missing-share checkout gate is resolved; offering approval and the other checkout requirements still apply. Existing content and gift shares were not changed.

Eligible cancellation before arrival/event start returns the full payment to the original cash wallet once. Used tickets, started services and payouts already in progress require support review. This is a wallet refund, not an outbound refund to the original mobile-money or card account.

Host earnings require both service completion and the seven-day payment hold, followed by admin release. Only approval for the sale's category unlocks that income. Users request withdrawals in the app; admins review requests, transfer funds externally and record the payment reference. **Automatic bank/mobile-money disbursement is not integrated.** The payments desk can inspect orders and read verified Pesapal top-up status; it cannot invent a settlement by manually crediting a payment.

Accounts with active paid bookings/tickets or pending withdrawals cannot be deleted until their obligations are resolved. Financial records are retained.

## Compatibility and rollout

The migrations `2026_10_30_190000_explore_operations` and `2026_10_30_200000_scope_host_earnings_categories` have run. Existing earner approvals are preserved as creator approvals; existing approved member-owned venues receive their corresponding service approval. Existing note-only earning applications remain accepted as creator requests. API additions preserve existing response fields and the original top-up, plan and coin purchase paths.

The connected OPPO's Google Play installation and app data were retained. Its existing Explore and AirStay screens were inspected; the empty AirStay catalog is consistent with the actual production inventory. Additional device navigation was stopped when the foreground changed away from the app. The new provider/application/payment forms were not installed over the differently signed Play build.

No fictitious production listings, approvals, purchases, refunds or payouts were created for testing.

## Verification and remaining release work

- Backend suite: **62 tests, 341 assertions**, including wallet purchase/replay/refund, category isolation, moderation, inventory protection, payment release and the withdrawal lifecycle in isolated fixtures.
- Flutter suite: **31 tests passed**, including service category selection and required application justification.
- Android debug APK built successfully. Flutter analysis reports 214 informational findings, zero errors or warnings.
- Eight admin operations screens passed browser checks at 390px width with no JavaScript errors. Render checks also verify non-admin access denial. PHP syntax checks passed for 130 application, route and current migration files.

The provider share is configured at 100%; publish signed Android/iOS updates for the new mobile interfaces. Real Pesapal payment acceptance, actual outbound transfers, iOS device behavior and SMS provider delivery remain unverified. Live broadcast functionality still depends on external streaming-provider configuration; a live-event ticket record does not provision a broadcast. Production catalogs require genuine approved offerings.
