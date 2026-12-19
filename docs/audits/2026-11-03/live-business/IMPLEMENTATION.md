# Live business, events, connectivity and moderation — 3 November 2026

## Experience changes

- Three prominent quick gifts appear near the bottom of the viewer stage alongside the existing Gift and Request buttons. The shelf shows the coin balance and Add coins action. Tapping a featured gift opens its selected confirmation sheet; it does not silently charge.
- Gift celebrations use an eight-second sequence with an entrance, floating sparkles, a visible hold and a fade. A bounded queue plays gifts separately; the side receipt feed remains visible. Reduced motion keeps a static appreciation card.
- The comment overlay shows the latest five comments, with older entries fading. Comment delivery uses server-generated LiveKit refresh hints with short coalescing and a five-second catch-up, not an untrusted viewer-published message. Each read rechecks admission and privacy.
- Hosts see a LIVE dot, actual connected participant count and received gift coins. Viewers see Connected or a reconnect/end state. Hosts can hide the public count in the app while retaining their own count. This is a display preference, not a promise to hide participant metadata in the media protocol.
- VIP-room guests and Gold/Pro members create a host-only arrival event once per room. A banner and Android notification sound call attention to a new guest. Hosts can mute arrival sounds. Alert volume follows device settings; this does not override silence or Do Not Disturb. iOS uses the system alert path and was not device-tested.
- The gift request queue receives live snapshot updates while open. The earlier device-discovered stale-status bug has a regression test.

## Events and requests

- Chat has a Request a live action. A request creates a conversation card, is free, is idempotent, respects block/age/QA boundaries and has a daily limit. The recipient can accept/decline; an approved host can schedule an accepted request. A scheduled request is linked to one event, preserving retry identity and preventing duplicate scheduling.
- Scheduled live events appear in Upcoming with a countdown using the returned server time. VIP means paid admission, open to any eligible viewer who buys a ticket. Invitations promote the room; they never unlock admission. Gold/Pro membership does not waive a VIP ticket. Admission marks a paid ticket used, preventing self-refunds after an early-start broadcast has already been entered. Room removal and account blocks still apply. The countdown itself does not authorize entry.
- An approved host can start a scheduled live within 15 minutes of the start time and before its end. The server copies the approved schedule, title, audience, ticket price, cover and invitations. Existing tickets apply to that room. Free public scheduled events use the free daily allowance; VIP live events must have a positive price. A non-null event ID alone does not imply a paid admission.
- Organizers can promote their paid VIP event by inviting guests from My services. The host receives an arrival alert once a paying viewer is admitted. Invitations never replace payment; hosts can separately remove an admitted viewer from the room.
- Start-live and event-submission forms support cover photos. Uploads are bounded and re-encoded to JPEG without original metadata. Covers stay in private storage and require staff approval before display. Image review is a human workflow; the implementation does not claim automated nudity detection. An outdated review cannot approve a replacement image because its revision must match the currently stored cover.

## Media lifecycle hardening

The 4031 OPPO walkthrough caught a native SIGABRT in AudioRecordJava during a scheduled host start. Its complete native backtrace was unavailable, so the exact cause is not proven. Code review found overlapping disconnect/dispose calls and startup/teardown operations that could stop a subsequent room’s native recorder. Build 4032 serializes media operations across rooms, memoizes teardown, obtains camera/microphone permissions before initialization, explicitly selects communication audio policy and publishes microphone before camera. The SDK is pinned to 2.13.2 for that documented startup API. Three new tests cover serialization, single cleanup and cleanup failure recovery. This addresses the observed lifecycle race; short successful retries cannot prove a rare native crash eliminated. Native follow-up results are recorded in DEVICE-CHECKS.md.

## Connectivity

The root connection gate keeps the navigator, drafts and pending purchase identities mounted underneath its offline screen. It combines OS interface changes with a short, credential-free request to the Ketua connectivity endpoint. Wi-Fi alone does not establish reachability. Two failed reachability probes are required before showing an interruption, while a known absent interface can show No internet connection promptly. Resume/retry checks restore the same screen. Recovery does not resubmit a payment.

The plugin's [official documentation](https://pub.dev/packages/connectivity_plus) warns that interface availability is not proof of internet access. The implementation keeps ordinary request timeout/error handling in place. A server outage and an unreachable internet path both show Connection interrupted rather than falsely diagnosing the user's network.

## Admin controls

A Live & discovery moderation workspace supports reversible stream bans and discovery-only user hiding, with a reason and audit history. A stream ban removes the room from listing/admission/gifting and disconnects its media room. The expiry job retries recent banned-room cleanup without changing a banned state to ended. Unbanning permits host reconnection only while the original room is valid. It does not issue new credits or refund tickets automatically.

Discovery-only hiding removes profiles from swipe, nearby and random discovery and denies new swipe/Star actions. It preserves ordinary profile visibility and existing conversations. Full account block/ban/restore controls remain separate in the user directory.

Admin cover preview/review routes require the existing admin session checks and CSRF protection. Invitations also respect block lists and QA separation. The rendered moderation workspace and all Blade templates were checked. Gift sends lock the live room before current admission validation so a concurrent ban/end cannot race a new charge.

## Verification

- **152 backend tests / 796 assertions passed.** New cases cover VIP/Gold arrival deduplication, host-only alerts/count controls, ban/unban, independent discovery hiding, paid/open VIP listing, invited/Gold unpaid denial, no-invitation purchase and free-VIP setup denial, scheduled VIP price preservation and paid admission, request idempotency/host ownership/scheduling, reviewed covers and invalid-VIP cover denial and admin access.
- **102 mobile tests passed.** New cases cover unreachable Wi-Fi, offline recovery with a retained draft, in-flight probe sharing, visible quick gifts, five-comment fading, count display, countdown expiry, reduced motion and the existing open-queue snapshot regression. The narrow keyboard/form test was updated for the additional scrollable cover control.
- Analyzer: no errors or warnings; 315 informational findings remain.
- Rate limiting separates live event reads from financial actions. The live read budget and numeric group limits use the app identity rather than coupling people behind one network. Overall per-user burst and sustained limits remain in place. Chat polls every three seconds while active.
- Dedicated QA account balances and receipts are recorded beside this audit. No real Mobile Money submission, provider settlement, reversal or withdrawal was made.

## Release and practical limits

Android version **1.0.10 (4032)** is built separately from the original Play installs. The normal signed bundle, checksum, signing/manifest/archive validation and 16 KB native alignment report are stored under `evidence/mobile-release/1.0.10-4032/`. It has not been uploaded or published to Play.

Native walkthrough details are recorded in DEVICE-CHECKS.md. The owner clarified the paid/open VIP model after the first 4030 VIP walkthrough. Migration 090000 pauses any open legacy free VIP room until priced; access checks also reject invalid free VIP rooms, and their old receipts/balances are preserved. Historical 4030 invitation/free-room screenshots record that earlier model and do not describe the corrected release. The earlier paid-live session and owner-confirmed physical audio result remain in the sibling live-review audit. The two-device tests do not establish delivered FPS/latency, high-audience capacity, restrictive-network reliability, iOS behavior or real-money settlement. TURN/TLS 443 fallback, load testing, release performance profiling and interrupted-ticket policy remain on the production list.
