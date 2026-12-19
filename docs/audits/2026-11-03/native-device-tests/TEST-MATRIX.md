# Native Android device tests — 3 November 2026 (Kampala)

Physical phones: OPPO CPH1933 (720 × 1600) and TPS450M (800 × 1280). Both retained their Play-installed `com.sanyu.ketua` (4025). Testing used a separate `com.sanyu.ketua.qa` app (4026); the refreshed wallet was installed successfully on both devices. The normal signed release is 1.0.5 (4027).

Dedicated accounts: QA Host (50, OPPO), QA Viewer (51, TPS450M). Each received a one-time ledgered UGX 100,000 test balance and 1,000 unfunded gift coins. These accounts are isolated from normal discovery, search, live-room access and gifting. Credentials remain outside the repository in a root-only secrets file. Test purchases permanently snapshot `cash_eligible: false`, including if an account's QA flag changes later. No provider settlement was fabricated, no real charge was submitted and no withdrawal was made.

## Observed native results

| Flow | Result and evidence |
|---|---|
| Invalid/new/existing phone routing | OPPO: empty number rejected; an unknown number opens registration; existing number opens password entry. No registration SMS sent. `01-empty-number.png`, `02-new-number-registration.png`. |
| Wrong password and valid sign-in | OPPO wrong password rejected (`03-wrong-password.png`); correct password signed in on both devices. Both completed remaining onboarding. |
| Wallet test credits | Both displayed seeded balances. `04-host-wallet-credit.png`, `05-viewer-wallet-credit.png`. |
| Wallet design and amount entry | Both phones loaded the refreshed wallet (`15-second-wallet-polished.png`); OPPO: compact balance card, shorter copy, quick amounts and Pesapal button; entering 25000 displayed 25,000. `account-polished.png`, `08-wallet-comma-entry.png`. Formatting changes presentation only; requests still use integers. |
| Coin pack | Viewer purchased 100 coins for 1,000 test UGX through the native wallet. One order and one credit; balance moved to 1,100 coins / UGX 99,000 before ticket and gifts. QA-only pack hidden from normal accounts. |
| Discovery and pass | Viewer liked host; host passed viewer, then saw the exhausted-deck state. To permit further testing, only the host's QA pass fixture was marked rewound in the database and the app relaunched. This is **not** an on-device verification of the Rewind feature. |
| Star and mutual match | Host with no Stars opened the purchase gate, bought five Stars for 10,000 test UGX, then sent one. Remaining purchased Stars: four. Both apps showed the match. `12-star-mutual-match.png`. |
| Two-way chat and receipts | Both phones sent and received text messages; each persisted once and was marked read. `13-two-way-chat.png`, ledger verification JSON. |
| Paid live creation and media connection | Host created a public room priced at UGX 1,000 and approved camera/microphone permissions. Self-hosted server confirmed host VIDEO and AUDIO publications and viewer connection. Camera view was dark; media quality and audible output were not established. |
| Ticket admission and reuse | Viewer confirmed UGX 1,000 ticket, joined, left and rejoined. Exactly one ticket/order; wallet charged once. `06-ticket-confirm.png`. |
| Gifts after buying admission | Viewer sent Rose (10 coins) and Spark (25 coins) after joining the paid room. Both persisted once. Viewer ended at 1,065 coins; host gained 35, ending at 1,035. `07-gift-after-ticket.png`. |
| Private free room and invitation | Host created a private free room, searched for and invited QA Viewer. Viewer refreshed the list and joined. Server confirmed both participants. `09-private-invitation.png`, `10-private-room-joined.png`. |
| End room | Host ended both rooms; viewer received the disconnect state. Both server rooms are ended. `11-room-ended.png`. |
| Explore, profiles, Earn and settings | Loaded natively. Viewer earnings screen showed the received Star separately from cash earnings; test-funded Star had no cash value. Category application options were visible. `14-earner-stars.png`. Application review and payouts were exercised by automated tests, not submitted on these phones. |

## Fixes arising from this session

- Coin purchases now credit legacy NULL wallets correctly and remain idempotent.
- Added public coin packs where none exist: 100 / UGX 1,000, 500 / UGX 5,000, 1,000 / UGX 10,000. Existing enabled catalogs are preserved; these starter prices are editable in the admin catalog.
- Added QA-only pack visibility and purchase checks; strengthened QA account separation and search visibility.
- Polished Your account, reduced copy, grouped amounts while typing, and retained pending payment recovery. Coin purchases always clear their busy state after failures.
- Pending cash earnings now exclude test-funded purchases, refunded orders, frozen funding accounts and blocked/test recipients. Historical QA gift audit records remain traceable but report zero pending/available cash.

## Financial observations

See `qa-ledger-verification.json`. Final host: UGX 90,000 test balance, 1,035 coins, four purchased Stars. Final viewer: UGX 98,000 test balance, 1,065 coins. Both report zero pending and available cash earnings. Original seed credit remains visible in the ledger; consumed credits were not silently restored.

The owner specified **80% creator / 20% platform for all withdrawals**, settled by admins. Configured gift/paid-Star, content and host shares to 8000 basis points and, after tests passed, enabled withdrawal requests. The share is applied once when earnings are released; requests reserve the resulting net balance without a second deduction. Approval sends no money. An admin records an external payment reference to mark a request paid. The seven-day hold, earning-category approval and source-funding checks remain. No historical released amounts were modified and no external payment was made. Production MySQL checks confirmed both QA accounts still report zero cash and reject withdrawal requests with HTTP 403 after requests were enabled; see `earnings-policy-verification.json`. Policy changes are recorded in `revenue-policy-configured.json` and `withdrawal-requests-enabled.json`.

## Automated verification and release

- Flutter: **70 tests passed**, including amount formatter/caret behavior, wallet typing and pending-payment recovery.
- Backend: **115 tests / 610 assertions passed**. Coverage includes funded/free Stars, continued gifting, recipient credits, idempotency, withdrawal holds, private access denial/revocation, paid admission and refunded-ticket denial. The 80/20 withdrawal test verifies UGX 15,000 gross → UGX 12,000 net, one request on retry, approval without payment, mandatory external reference, and idempotent paid confirmation. Automated assertions are not presented as additional native-device tests.
- Flutter analysis: no errors or warnings; 292 informational style findings remain.
- Signed normal AAB: `evidence/mobile-release/1.0.5-4027/KETUA-1.0.5-4027.aab`. Signature, package/version, bundletool, archive integrity and 16 KB alignment checks passed. No Play upload/publication performed.

## Limits and remaining production checks

- Pesapal checkout was previously opened up to the final Proceed screen (`../pesapal-before-proceed.png`); Proceed was never pressed. Actual debit, callback settlement, reversal and external withdrawal remain untested on-device.
- Native tests use debug QA builds on the current Wi-Fi network; these are not release page-speed or capacity benchmarks. Cold launches were slow and sometimes exceeded Android's launch wait. No numerical production loading-speed claim is made.
- No native uninvited/revoked participant test, cellular/TURN-only network test, long live soak, camera/audio quality assessment, background reconnection matrix, iOS run or load test was completed. TURN/TLS on 443 remains unconfigured.
- Google sign-in success was reported by the owner earlier; not independently re-certified in this native session. No broad claim that every feature is production-certified.
- OPPO has no screenrecord binary; evidence consists of screenshots and server/ledger observations.
- TPS450M disconnected repeatedly during APK updates; all reported live, matching and chat checks completed while it was connected. Original Play apps remained untouched.
