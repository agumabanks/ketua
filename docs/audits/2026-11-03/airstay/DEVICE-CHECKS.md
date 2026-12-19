# AirStay walkthrough and Events layout — 3 November 2026

Dedicated QA accounts: OPPO CPH1933 provider (50), TPS450M guest (51). Original Play installations were preserved. This is an app booking simulation using test wallet funds, not a real accommodation purchase or Mobile Money settlement.

## Events & tickets spacing

The live catalog uses a shorter header with a separate count badge row, consistent side padding and smaller vertical gaps. Ticket price/actions wrap on narrow screens. Bottom clearance follows the presence of the hosting button. VIP rooms no longer display the free-public-live entry allowance. All four tabs share the available width at ordinary text sizes; larger accessibility text uses scrolling so labels remain readable. A 320-pixel layout test with 150% text verifies the ticket action remains on-screen without layout exceptions; final device screenshots record the actual layout.

## Native AirStay flow

1. The OPPO submitted **QA Garden Stay** through the native listing form. The listing was pending/unpublished and absent on the guest phone before review.
2. The listing was approved/published through the real `PlaceController.save` admin review action, with an audit entry. The guest phone then discovered it in AirStay. The AirStay admin workspace and reservation review controls rendered successfully.
3. The OPPO added one room for **4 November 2026, 14:00 → 5 November 2026, 14:00, Africa/Kampala**, at **10,000 test UGX**. Stored UTC times are 11:00 → 11:00. The guest selected that night in the app and submitted a reservation request.
4. Both phones displayed the request. No debit occurred. Provider capacity changed from 0/1 to 1/1. Controller follow-up checks confirmed that retrying the same request returns the same reservation, a second QA guest cannot reserve the held room, and payment before admin confirmation is denied without creating an order.
5. The actual `PlaceController.review` admin action confirmed the reservation. The guest refreshed, selected Pay from my account and confirmed the purchase on the phone. One order and one provider sale were recorded. The guest wallet moved from **95,000 to 85,000 test UGX**, once. The provider phone showed confirmed/paid.
6. The guest cancelled through the native confirmation. The booking became cancelled/refunded, its order and sale were marked refunded, and the guest wallet returned to **95,000 test UGX**. Provider capacity returned to zero reserved. A second cancellation preserved the balance and the single refund receipt. The test listing was then withdrawn through the provider controller and is no longer published in Explore; its approval, booking and payment records remain intact.

QA listing/reservation ID: 999999002. Reservation reference: 6ae97f1b-3cc4-466b-9b10-4092d92ba9ae. These belong only to the dedicated test accounts.

## Approval and earnings boundaries

The provider's AirStay category permission was prepared as a narrowly scoped QA fixture with an audit entry. The cash-earner approval endpoint intentionally rejects test accounts; that restriction was preserved. Listing publication and booking confirmation used the actual admin controller actions. This is not evidence of a new cash-earner approval through that endpoint.

The sale snapshot saves **8000 basis points / 80% creator share** and `cash_eligible: false`. QA funds create no withdrawable cash earnings. Both QA accounts retain zero pending/available cash earnings. The provider's spending wallet stays at 90,000 test UGX; real creator revenue belongs in the earnings ledger, with service completion, funding verification, holding period and admin release. The funded sale/80% share/refund paths have automated coverage; this walkthrough did not release or pay real earnings.

## Bugs fixed during this check

- Test accommodation could previously appear to ordinary users. Listing discovery, direct availability, reservation requests and payment now enforce the test/normal account boundary and user blocks. Catalog audience checks fetch providers together instead of querying each card separately.
- Provider availability returned no reserved count, producing “null booked”. It now reports numeric active holds/bookings in one grouped query and releases cancelled/expired holds.
- The provider booking card now displays the booking price and says room/rooms for AirStay rather than treating the quantity as guests.

## Verification and release

155 backend tests / 814 assertions and 104 mobile tests passed. Analysis reports no errors/warnings; 315 informational findings remain. Test outputs and installed-build checks are stored alongside this file.

Android **1.0.11 (4033)** is prepared for a separate signed normal-package Play bundle. Its release validation report records signing identity, manifest, archive and native 16 KB ELF alignment checks. Building does not upload or publish the app.

The native guest was briefly in another application during the walkthrough. KETUA was restored; no actions in that unrelated application are counted as KETUA evidence. Subsequent test taps verify KETUA is foreground before proceeding. No real checkout submission, actual property stay, provider bank/mobile-money payout, iOS walkthrough or load benchmark was performed.

## Final installed screens and bundle

Both installed QA APKs were compared to the final artifact hash (`installed-builds.json` / `qa-artifact.json`). The artifact contains the exact final Events hub, live catalog and provider booking source bytes. On the final OPPO build all four tab labels are fully visible, including My tickets; that tab was opened successfully. The provider's retained booking shows **UGX 10,000** and **refunded · 1 room**. The guest reservation remains cancelled/refunded after restarting the updated app. Screenshots beside this audit record these final screens; unrelated foreground-app captures are excluded.

The signed normal-package upload file is `evidence/mobile-release/1.0.11-4033/KETUA-1.0.11-4033.aab` (213,269,027 bytes). SHA-256: `84aeb5475df3510c83dee16964318d306ef2edb83995c6a9a841b9e497845fb8`. Package/version, existing upload certificate, archive integrity, release manifest, absence of private signing files and 70 arm64/x86_64 libraries' 16 KB ELF alignment were verified. The builder also ran bundletool validation and signature verification. It has not been uploaded or published to Google Play.
