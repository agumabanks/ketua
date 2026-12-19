# Self-hosted live implementation — 3 November 2026

Follow-up: native Android tests were subsequently completed using separate QA apps on both phones. See [the native test matrix](../native-device-tests/TEST-MATRIX.md) for paid/private rooms, gifts, matching, wallet changes and exact remaining limitations. The transport-only observations below describe the earlier stage of this audit. The newer signed normal release is 1.0.5 (4027).

## Checkout boundary

The OPPO resumed an existing UGX 10,000 Pesapal checkout and reached the final mobile-money form. The provider showed the merchant and amount, MTN/Airtel/card options and the Proceed button. No mobile-money number was entered, Proceed was not pressed, and no charge or real settlement was attempted. The saved screenshot is `../pesapal-before-proceed.png`. Payment settlement/reversal behavior is verified by backend tests, not by a real debit.

## Running infrastructure

LiveKit 1.13.11 runs as the dedicated `ketua-livekit` systemd user. The downloaded archive matches the official release checksum. Private signing material is outside the repository in `/var/lib/ketua-secrets/livekit.json` and the service config in `/opt/ketua-livekit/config.yaml`.

- TLS signaling uses the existing `ketua.sanaa.co` certificate and `/rtc` reverse proxy.
- The administration API binds only to 127.0.0.1:7880; it is not publicly proxied.
- ICE media uses UDP 7882 and TCP 7881. Authenticated TURN/UDP is enabled on 3478.
- Media candidates are restricted to the public eth0 interface; Docker networks are excluded.
- Automatic room creation from client tokens is disabled. Laravel creates rooms after admission checks.
- The legacy Agora feature flag remains disabled.

The server setup follows the official [deployment](https://docs.livekit.io/transport/self-hosting/deployment/) and [ports](https://docs.livekit.io/transport/self-hosting/ports-firewall/) references and the pinned release config sample. This is self-hosted LiveKit, not a LiveKit Cloud or Agora subscription.

## Admission and accounting

The new `live_rooms` and `live_room_members` tables hold room ownership, expiry and invitation state. Approved adult live hosts can create public/private rooms with free entry or a UGX admission price. Paid rooms use the existing event ticket, cash wallet, creator sale and revenue-share ledger. Admission is available during a broadcast; an existing settled ticket covers reconnects. Private room metadata is excluded from generic Explore event listing.

Laravel issues two-minute, room-scoped tokens. Audience grants cannot publish camera/microphone tracks or data. A paid viewer needs a confirmed ticket backed by their matching settled order. Blocked connections, refunded tickets, expired rooms, revoked invitations and stale host heartbeats prevent new admission. The scheduled live command rechecks connected participants and removes revoked/ineligible viewers; this is bounded by the scheduler interval, not instantaneous.

New live gifts go through authenticated room admission and the existing funded gift transaction. Ticket purchase and gift purchase are distinct. Gift requests use the encrypted pending-operation journal so retries reuse a delivery key across navigation/restarts. A lost gift receipt can be recovered even after the room has ended without another debit. Recipient cash attribution uses the established funding lots, creator share, seven-day hold, release and withdrawal workflow. Approved live hosts qualify for funded gift earnings; suspended services do not. Free/unfunded coins do not create cash earnings.

## Device verification

Both connected Android devices were used with short-lived, isolated browser test pages and synthetic tracks. No physical camera or microphone was activated. The OPPO published audio and a moving video pattern; the TPS450M subscribed to both tracks and decoded video (213 frames in the final configuration sample). Server participant state confirmed host publishing permission and viewer publishing disabled. Deleting the test room disconnected the viewer. Temporary pages, tokens and their Nginx serving location were removed afterward.

This verifies the self-hosted transport on the connected network, independently of the installed native app. The installed Play app was not replaced. The new Flutter room screen requires an updated mobile release; native paid/private room flows have not yet been run on the phones.

## Remaining validation limits

No real debit, provider settlement or withdrawal was made. Camera/microphone hardware, native reconnect/background behavior, cellular networks, TURN-only networks, iOS and production-scale capacity remain unverified. TURN/TLS on port 443 is not configured; restricted networks that block the configured media ports still need that fallback. Room end/refund operations retain the existing seven-day host payout hold and administrative refund workflow; interrupted broadcasts do not automatically refund tickets.

## Release validation

Backend suite: **110 tests, 575 assertions passed**. The added regressions include buying admission after a broadcast starts, one debit on ticket retries, live-host ticket revenue attribution, audience-only admission grants, private invitation/revocation, stale host denial, refund rejection, non-owner end denial, room-creation retry recovery, continued funded gifting and recovery of a lost gift receipt after room closure.

The Android debug build and signed Android App Bundle build passed. The new bundle is **KETUA 1.0.4 (4026)** at `evidence/mobile-release/1.0.4-4026/KETUA-1.0.4-4026.aab`; no Play upload or publication was performed. Both installed devices use Play signing, so their apps were preserved while the self-hosted media path was tested in isolated browser pages.

Final mobile suite: **68 tests passed**; the focused analyzer has no errors or warnings. The signed bundle passed archive integrity, package/version/target-SDK checks, release manifest and upload-certificate checks, bundletool validation, Java signature verification and 16 KB ELF alignment checks for all **70** packaged 64-bit native libraries. Standard self-signed upload-certificate/no-timestamp warnings remain; no Play acceptance is asserted before upload.

Bundle SHA-256: `79b9f824c31e4d41f36563099d36637e126523e40dc9cc0593c84842fbdae21a`.
