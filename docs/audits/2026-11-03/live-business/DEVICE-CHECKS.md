# Native checks — OPPO CPH1933 and TPS450M

Dedicated QA Host (50) and QA Viewer (51); original Play installations preserved. No real payment submission or withdrawal. The final installed APK hashes are in `installed-builds-final.json`.

## Build 1.0.8 (4030), before the owner's VIP correction

- Host started a QA VIP room. The viewer could not see that invitation-only test room until invited. This was the earlier model; the owner subsequently required open, always-paid VIP admission. It is superseded by the paid VIP model in 4031/4032.
- The viewer joined and the host received one VIP arrival event. `vip-arrival.png` captures the host banner. Physical alert volume was not independently confirmed; the owner's reply instead clarified the required VIP business rules.
- Quick Rose (10) and Crown (250) confirmations sent two gifts. Sender coins: 920 → 660; recipient: 1,180 → 1,440. `after-crown.json` records exactly two gift receipts / 260 coins; QA cash earnings remain zero.
- Both devices showed the gift receipt feed. Screenshots capture the Crown celebration, five latest fading comments, visible quick gifts, Add coins and the persistent Gift/Request actions. Six QA comments were seeded through the authorized controllers using the two QA actors to exercise the visible comment stack; this is distinct from typing all six manually.
- Hiding the public viewer count changed the viewer header to Connected while the host retained its own actual count. The device labels and `count-hidden.json` confirm the setting.
- A test artwork cover was uploaded through the real cover service/controller using the QA host, held pending, then approved. The phone's room catalog displayed the approved image. The native image chooser opened and was cancelled; a complete native gallery selection/upload was not established in that attempt.
- Rejoining the same QA room produced no second VIP arrival receipt or extra free admission. The admin ban disconnected the room and disabled viewer actions. That earlier free VIP room remains historical/banned and is not restored as a free room.

## Internet interruption and recovery

The initial attempt to turn both radios off dropped the ADB link before usable evidence was captured. The owner restored the second phone's connection.

A second check kept Wi-Fi and the testing link available while temporarily making DNS reachability fail and disabling cellular fallback. The native app displayed Connection interrupted (`reachability-screen.png`). Original DNS and mobile-data settings were restored and verified by the test's finally handler (`reachability-test.json`). The phone returned to the same VIP catalog (`connection-restored.png`) and loaded the newly available room.

The separate automated test verifies the No internet connection state for absent interfaces and retained drafts under the overlay. The native evidence verifies the unreachable-network state and recovery, not every offline/network combination.

## Build 1.0.9 (4031), corrected VIP model

- VIP is always paid for viewers, including invited and Gold/Pro accounts. Anyone otherwise eligible can buy a ticket; invitation is not required.
- Both phones were updated and their installed APK hashes verified against the final source-checked QA artifact.
- The viewer created a live-event request in chat. The host saw its conversation card, accepted it and opened scheduling. Subsequent receipts/screenshots in this directory record the scheduling, paid-entry and moderation follow-up.

See the final QA ledger snapshots for exact order/gift counts. Native/debug/ADB timing is not used as a release performance benchmark. The earlier paid public-live test and owner-confirmed clear physical audio are documented in the sibling `live-review` audit.

## Paid VIP receipts and the native crash finding

The host accepted a viewer’s chat request and submitted QA acoustic VIP (event 7) through My services. Its initial future schedule showed a native countdown. Before any ticket existed, a QA-only admin operation approved it and moved the schedule into the current test window; this is explicitly recorded in qa-event-review.json. A promotional invitation was revoked. The viewer could still discover the paid room and was denied admission before purchase. The viewer then bought one 1,000 QA-UGX ticket, which was marked used on admission. The host received one arrival event. Subsequent re-entries reused the same settled ticket without another charge or arrival receipt.

During the initial 4031 start, OPPO aborted in AudioRecordJava at 01:58:18 UTC (04:58:18 on the phone). That initial session is not counted as a clean live pass. A full native backtrace was unavailable; camera/microphone permissions were already granted. The process restarted and a later session published healthy audio/video. A Rose (10 coins) was sent through the native gift confirmation after paid entry; another 50-coin Heartbeat is present in the receipts during the owner’s device interaction. The ledger records these as two gifts, totaling 60 coins, once each. QA credits produce no withdrawable cash earnings.

## Build 1.0.10 (4032), media lifecycle follow-up

Both phones were updated and cold-launched. Installed APK hashes match the final QA artifact. The compiled media/VIP source matches executable source; a comment and analyzer suppression were omitted from cached kernel source, as noted in installed-builds-final.json.

Three native host starts published active, unmuted Opus audio and VP8 camera video. The first followed an app cold launch; the next two followed native shutdown and admin ban/restore respectively. They are short tests, not three independent long cold-start sessions. The original OPPO process remained running through these cycles with no further observed native abort. The viewer rejoined with the existing ticket. Native End live confirmation closed the room and the viewer showed Live ended. Microphone mute/unmute, camera off/on and camera switching were exercised; server snapshots record the corresponding track states. Admin banning then disconnected host and viewer; after restoring it, the host started the same scheduled event again.

The original native abort’s exact cause is unproven. The serialized startup/teardown fix addresses an identified race; these successful retries do not establish that every rare device/audio failure is eliminated. Long-session and more-device coverage remain required.

The final viewer screenshot (`paid-vip-connected-final.png`) shows Connected, a rendered camera picture, the two prior gift receipts, 600 remaining QA coins, three visible quick gifts and persistent Gift/Request actions. The host screenshot shows LIVE and 60 received gift coins. These establish the final picture/state on these two devices, not delivered FPS or latency. Physical VIP alert loudness was not independently confirmed.

## Final cleanup and balances

At 02:27 UTC the host ended the final live through the native confirmation. No QA live room remained open and the media server returned no QA media rooms (`media-final-closed.json`). Android reported no active camera clients, with the QA camera disconnected; native AudioRecord logs show stop/pause completion. The same OPPO process (10082) survived all three 4032 starts. The final crash buffer contains the earlier 4031 abort and no later QA abort.

The final QA ledger is host 50: 1,500 coins and 90,000 test UGX; viewer 51: 600 coins and 95,000 test UGX. Event 7 has one confirmed/used 1,000-test-UGX ticket and two gifts totaling 60 coins. Across re-entries neither the ticket nor gifts duplicated. Both QA accounts have zero pending/available cash earnings, because test funding is not withdrawable. The ticket snapshot uses the configured 80% creator share. Funded production earnings are covered by automated settlement tests; this walkthrough did not make a real Mobile Money payment or a withdrawal.
