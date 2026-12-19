# Live creator experience — 3 November 2026

## Implemented

- Spacious full-page live setup with Everyone/VIP selection, free or ticketed admission, formatted UGX pricing and a persistent Go live action. The form scrolls independently of the action.
- Full-screen live stage, safe-area controls, viewer count, host microphone/camera/flip controls and confirmation before ending the broadcast.
- Gift picker with illustrated symbols, coin balance, gift quantities, custom coin tips and the confirmed total before sending. Reduced-motion settings suppress gift motion.
- Animated gift celebration and a compact recent-gifts side feed. Events are keyed by server IDs, so a refresh/retry does not create another gift or replay the same celebration.
- Viewer comments with a bounded overlay. Hosts can pause comments, remove comments, mute/unmute comments and remove a viewer from the room. Viewers can open the existing reporting flow.
- Optional private requests attached to gifts. Only the sender and host receive the request text and status. Other admitted viewers see the gift without the private note.
- Host queue: accept, decline and mark done. A request is **charged immediately as a gift**. Accepting, declining or completing changes fulfilment status only. Gifts do not promise request fulfilment.
- Owned live tickets show Rejoin live; admission still checks the current settled receipt and invitation. Ended/removed states disable gift and comment actions.

## Money and access

The existing locked gift pipeline prices each gift on the server, multiplies the confirmed quantity and saves the debit, recipient credit, funding movement and live event in one transaction. Failed event persistence rolls back the entire operation. A unique sender/request identity and gift/event key prevent retry double charges. Old receipts remain recoverable after a room ends. Default one-gift payloads preserve the previous retry identity format.

Live interactions require successful admission, current paid-ticket status, current VIP invitation where applicable and ordinary block/QA checks. Direct calls to the generic gift endpoint with a room context must pass the same checks. Receiving a media token never grants viewers publishing or data-publishing permissions.

The server sends only a refresh hint through LiveKit after a transaction commits. Each phone fetches its authorized view. Ten-second catch-up covers missed hints and a separate snapshot carries request-status and moderation changes. Event requests are bounded; name lookups are batched, and live gift totals use an indexed context lookup. These changes do not constitute a capacity benchmark.

Gift receipts credit coins immediately. Only funded, eligible sources can become cash earnings. The existing 80% creator / 20% platform policy and admin-reviewed withdrawals remain in force; fulfilment actions never apply another fee. QA credits remain non-withdrawable. No real Mobile Money payment or withdrawal was submitted.

Applied migrations: `2026_11_03_050000_live_interactions`, `2026_11_03_060000_live_coin_tips`, `2026_11_03_070000_live_gift_lookup`. The one-coin tip is a catalog item priced at one coin, allowing an explicit 1–10,000 coin amount through the same audited gift path. Ordinary gifts allow up to 99 per delivery.

## Automated verification

- 138 backend tests, 730 assertions passed. New cases cover immediate charging, accept/decline/done without further charges, private notes, host-only actions, direct-API admission bypass, quantity and request-key conflicts, comment moderation, removal, receipt recovery, transaction rollback and funded cash-credit accounting.
- 89 mobile tests passed. The live-specific suite covers a narrow phone with a keyboard and larger text, gift-cost disclosure, insufficient coin prevention and reduced motion. The full suite was repeated after the persistent-action and interaction-guard polish. On-device testing also exposed stale status in an already-open request queue; a reactive snapshot subscription and regression test now cover that case.
- Analyzer: no errors or warnings. Existing style/info findings remain; the final log records the exact count.
- Existing auth, phone/Google flow, discovery, distance, paid Likes/notification privacy, content access, wallet/retry, tickets, creator services and withdrawals remain covered by the complete suites. Their previous native checks are documented in the sibling premium-experience and native-device audit folders.

## Native baseline: build 1.0.6 (4028)

OPPO CPH1933 hosted, TPS450M viewed. Dedicated QA accounts 50/51 only; original Play installations were preserved.

- Public live `78680376-f4de-4884-b65b-3ca97e5d97b3`, QA live review, started 00:10:32 UTC. Ticket price: 1,000 test UGX.
- The viewer paid once, watched changing camera frames and received audio. The owner explicitly confirmed physical speaker audio was clear enough.
- Rose (10) and Spark (25) were sent natively after paid admission. The first two receipts credited the host exactly 35 coins and debited the viewer exactly 35 coins. Another Rose (10) was sent during the leave/rejoin check, taking the session total to 45 coins.
- Viewer background/resume and explicit leave/rejoin preserved the same paid ticket. The viewer remained unable to publish camera, microphone or arbitrary data.
- Host published VP8 with a 1280×720 source and simulcast layers; viewer screenshots showed changing video. This verifies source publication and visible playback, not delivered FPS, latency or sustained 720p quality.
- The host ended the room. The room-status check confirmed no QA broadcast remained open.

Baseline balances: host 90,000 test UGX / 1,035 coins → 90,000 / 1,080; viewer 98,000 / 1,065 → 97,000 / 1,020. One ticket and three gifts explain the final session changes. Both QA cash-earning balances remained zero.

See `creator-stage/DEVICE-CHECKS.md` for the new interaction walkthrough and `creator-stage/` for receipts/screenshots.

## Product positioning

A gift animation alone is not a competitive advantage: [TikTok already supports paid LIVE gifting](https://support.tiktok.com/en/live-gifts-wallet/tiktok-live/live-gifts-on-tiktok). [WhatsApp offers guest calling, screen sharing, reactions and host admission](https://about.fb.com/news/2026/10/introducing-whatsapp-guest-calling/).

KETUA's strongest proposed focus is local creator commerce in one flow: discover a creator, buy public or VIP admission, pay locally through Mobile Money, send an optional gifted request and follow earnings through the 80% creator share. This is a product strategy, not a claim of superior video infrastructure, privacy, reliability or market uniqueness. KETUA's current SFU transport is not an end-to-end-encryption equivalent to WhatsApp.

## Release

Normal signed Android App Bundle: `evidence/mobile-release/1.0.7-4029/KETUA-1.0.7-4029.aab`. The upload certificate is checked against the previous release, the archive/signature and release manifest are validated, and all 70 arm64/x86_64 native libraries pass the 16 KB ELF alignment check. The final checksum and validation report are stored with the bundle. It has not been uploaded or published to Play.
