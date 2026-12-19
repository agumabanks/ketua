# Mobile experience and paid-access audit — 3 November 2026

## Delivered changes

- First-party top-up buttons and payment copy now say **Mobile Money**. The verified payment processor, callback URLs, trusted-host checks and reconciliation remain in place. The externally hosted checkout may display its own processor branding.
- Messages: search, unread filtering, photo/initial avatars, new-connection strip, clearer message previews and timestamps, quieter conversation wallpaper and updated message bubbles. Profile image paths resolve through the existing canonical image URL helper. Inbox timestamps now include UTC offsets so local dates and times display correctly.
- Likes: clear Gold action, anonymous preview cards, compact sorting and photo cards for verified paid access. Confirmed mutual matches leave incoming Likes. Existing matches retain ordinary matching/chat access.
- Explore: a prominent **Events & tickets → Watch live** route, separate VIP and My tickets shortcuts, a compact places grid, connection categories and direct creator/earning actions.
- Events & tickets: **Live now / VIP rooms / Upcoming / My tickets**. Live-room cards show free or ticketed admission, and VIP cards retain invitation checks. The live list refreshes its metadata periodically while visible.
- My services: creator dashboard, offering/booking counts, separate Offerings and Bookings views, creation menu, review/publication badges, availability and existing editing/withdrawal controls. Approval and booking safeguards remain server enforced.
- Navigation: original vector-painted tab marks, shorter Chats/Me labels, active-tab treatment, badges and consistent header buttons.
- Back controls: a full **56 × 56 logical-pixel** target around the compact arrow. Applied to shared legacy round controls, bare arrows and the wallet/events/services/chat flow. Overlapping title padding was corrected in custom headers. Standard Material controls retain padded targets.

## Paid-access corrections

1. **Notification leak:** free-plan like notifications now return no liker object, image, actor ID, profile target or legacy name-bearing message. Fresh pushes use generic copy. Paid notification identity is checked against current plan and profile visibility. Restored mobile notification snapshots mask like identities pending a fresh response; locked rows open the plan sheet.
2. **Public profile side channel:** unmatched incoming-Star flags require paid Likes access. Internal recommendation scores are no longer returned. Mutual-match relationships remain visible as part of normal matching.
3. **Paid content:** an unlock row alone no longer grants media access. A matching settled order must belong to the same viewer and content item. Refunded, wrong-buyer, wrong-item and orphan unlocks fail; blocked/hidden creators and frozen accounts are checked. Checkout applies the same visibility policy before charging. A refunded unlock can be purchased afresh, updating its receipt exactly once without granting access from the refunded order. Media remains private and is downloaded with current authorization, without a persistent offline unlock cache.
4. **Plan status:** only recognized Gold/Pro plans grant premium access; frozen and expired subscriptions are consistently treated as free.
5. **Incoming Likes:** visibility checks now cover QA separation, blocked/hidden/incognito profiles and age policy. Mutual matches are excluded before pagination/counting.

Payment amount validation, retry identities, refunded ticket admission, private-room invitation/revocation, creator earnings and withdrawal safeguards remain covered by the backend suite. This documents the audited paths; it is not a claim that every possible production abuse case is eliminated.

## Daily live access

The owner confirmed a maximum of **three free live events per day** for free-plan accounts. Admissions are recorded against unique user/day/room keys under the same user-row lock used for entitlement changes. Rejoining the same room does not consume another entry. The day resets at **midnight Africa/Kampala**.

Gold/Pro access and valid purchased live tickets remain usable after the free allowance is exhausted. VIP invitations and paid tickets are still independently required where applicable. Host access is exempt. A denied fourth free admission returns no media grant and opens the shared recharge/upgrade flow. Adding money alone does not silently create a live entitlement; users can use funds for tickets or a plan.

Migration `2026_11_03_040000_live_daily_admissions.php` was applied. The quota applies to new admissions; it does not charge money or alter existing balances.

## Loading behavior

- Visited dashboard tabs and scroll/deck state remain retained.
- A short-lived, session-isolated metadata cache shares in-flight inbox, live-catalog and provider-workspace requests. Results are copied to prevent cross-widget mutation. Changing identity/token clears the cache.
- Dashboard warms inbox/matches and live metadata after initial rendering; inbox and matches load concurrently. Settings and signed-in profile requests now run concurrently at startup.
- Pull-to-refresh, returns from actions and app resume revalidate appropriate data. Admission, purchase, private media and paid Likes identities are not authorized from this metadata cache.
- Profile thumbnails use bounded decode sizes and normalized URLs. Empty photo values render a placeholder immediately rather than starting an invalid image request.

No numerical production page-speed claim is made from debug builds or ADB timings. Release cold starts, slower cellular networks and production load still need separate measurement.

## Verification

- **128 backend tests / 679 assertions passed.** New coverage: redacted notifications, current/expired/frozen/unknown plans, public Star/ranking privacy, mutual-Likes removal, paid-content refunds and purchase matching, three unique free admissions, rejoining, paid-ticket/premium exceptions, invitation denial and Kampala midnight reset.
- **84 mobile tests passed.** New coverage: shared preloading, session isolation, concurrent startup, inbox filtering/search, locked payload rendering, background identity masking, responsive Explore/navigation, VIP filtering/prices, honest recharge copy, services tabs peripheral back-button taps/navigation and single actionable navigation labels for accessibility.
- Analyzer: no errors or warnings; **297 informational findings** remain.
- Production MySQL checks used dedicated QA accounts only. A temporary Gold subscription and frozen/expired states were checked inside an uncommitted transaction and rolled back. Free responses omitted liker identities; paid access returned them; expiry/freeze removed access. See `production-access-verification.json`.
- QA actor 52 was added solely to provide an unmatched incoming like to QA Host (50) and QA Viewer (51). No money was created and no external push was sent. Existing real users were not altered.
- Native Android walkthrough: OPPO CPH1933 and TPS450M retained their original Play installs. Separate KETUA QA builds were used. Updated Likes/Messages loaded on both; Explore, Events/live allowance, recharge, Mobile Money wallet and services were inspected. `DEVICE-CHECKS.md` records final back/notification checks and screenshot evidence.

## Release and remaining limits

Normal signed release: **KETUA 1.0.6 (4028)**, `evidence/mobile-release/1.0.6-4028/KETUA-1.0.6-4028.aab`. The final artifact validation and test logs are stored beside it. No Play upload or publication is performed.

No real Mobile Money debit, provider settlement, reversal or withdrawal was submitted. Creator/platform policy remains 80%/20% with admin review and external settlement. Real media quality, cellular/TURN-only reliability, iOS, release loading benchmarks and production capacity remain outside this verification. Earlier live transport/device results are in the separate native-live audit; this turn's UI and quota checks do not add a new media-quality certification.
