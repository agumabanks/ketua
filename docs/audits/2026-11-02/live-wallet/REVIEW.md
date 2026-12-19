# Live, gifting and wallet audit — initial verified findings

## Device checks

Both connected devices run KETUA 1.0.3 (4025): OPPO CPH1933 and TPS450M. The OPPO is signed in; the TPS450M is on the welcome screen. Read-only navigation checked Swipe, Explore, Profile and Wallet on the OPPO. Wallet loads balances and restores a pending UGX 10,000 checkout. No payment was approved or submitted during this audit.

Android activity cold-launch measurement: OPPO 1,490 ms, TPS450M 3,074 ms. These are launch measurements, not page-data latency or complete Flutter frame benchmarks. The collected native gfxinfo sample is insufficient to draw a page performance conclusion.

## Fixed in mobile source

- Live gifts now call the server-authoritative sendGift endpoint with live context, catalog price confirmation and the existing persisted retry key. The old path posted a Firestore animation and called generic coin deduction, bypassing gift funding and recipient cash credits.
- A single in-flight gift guard prevents repeated taps. Animations occur after the server receipt; animation failure cannot turn a committed gift into a reported failed payment. Firestore comment IDs derive from transaction IDs to avoid duplicate comments on retries.
- The visible sender balance uses the backend receipt. An insufficient balance now produces a useful message instead of doing nothing. Gift requests have a 30-second network timeout.
- Audience mode no longer starts a local camera preview or publishes microphone/camera tracks. Agora event listeners are registered before joining so initial remote-user events are not missed.
- Wallet refreshes a pending payment on app resume and clears stale verification errors before retrying.

## Confirmed production blockers — unresolved

- Backend config reports live_enabled=false and no configured Agora signing certificate. Pesapal configuration reports configured=true; this does not prove a real payment succeeds.
- Existing live discovery publishes the host's Agora publisher token in Firestore and viewers reuse it. Private or paid access must use separately minted short-lived audience tokens after server-side entitlement verification. Do not enable paid/private rooms using the shared-token design.
- Existing live viewer billing is a client-side per-minute coin timer, not a durable admission ticket. Explore live-category event tickets exist, but are not connected to RTC admission. Paying an Explore ticket currently does not establish a secure live-room entitlement.
- Private-room invitation/membership enforcement, disconnect/rejoin and ticket refund/reversal handling need a server-managed room/admission lifecycle and paired device verification.
- Firestore host collectedDiamond is display metadata, not an authoritative earnings balance. Monetary earnings must be read from gift_cash_earnings and the existing creator-share/withdrawal workflow. Free/unfunded coins must never create cash earnings.

## Validation

Full mobile suite: 67 tests passed. An additional wallet lifecycle regression passed separately, confirming balance refresh on resume and observer cleanup on disposal. Targeted backend product-credit suite: 11 tests, 81 assertions passed, including live gift retry deduplication, recipient funded-value attribution and continued gifting. Targeted security/product suite before the new live regression: 17 tests, 88 assertions passed. Focused analyzer: no errors or warnings, informational style findings only.

Two-person broadcast/private-room tests and real Pesapal settlement remain unverified. The user has authorized using both devices; the payment spending limit and Agora configuration location have been requested. No Play release or installed app was replaced with these source changes.
