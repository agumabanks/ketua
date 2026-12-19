# App assessment — 3 November 2026

**Overall: 7/10, provisional.** This is an engineering/product judgement from the audited flows, dedicated QA-device walkthroughs and automated checks. It is not a market benchmark, a full security certification or proof of readiness at production scale.

| Area | Score | Evidence and practical limits |
|---|---:|---|
| Auth and onboarding | 7.5/10 | Number normalization, existing/new-user routing, session/onboarding recovery and Google failure recovery have regression coverage. The owner confirmed Google sign-in working earlier. This review did not run every identity/provider/network combination again. |
| Discovery, swipes and distance | 7/10 | Existing backend/mobile regression coverage and prior device checks cover matching, quota/retry behavior, profile visibility and location presentation. Real movement, sparse regions and long-term recommendation quality need field data. |
| Messages, Likes and Explore | 7.5/10 | Improved navigation/inbox, anonymous paid-Likes previews, notification redaction, current-plan checks and action-first Events/VIP access. Earlier native checks cover both phones. Some legacy screens still need consistency work. |
| Wallet and creator earnings | 7/10 | Locked balances, server prices, retry receipts, funded-source tracking, 80% creator share and admin withdrawal controls are tested. QA receipts reconcile. No real provider settlement, reversal or admin cash payout was submitted. |
| Live experience | 7/10 | Two phones demonstrated paid admission, changing video, owner-confirmed clear audio, rejoin, continued gifts, comments and optional gifted requests. Gift grid/overlay, request queue, camera controls and ended-state guards have been added. Scale, cellular recovery and long broadcasts remain unmeasured. |
| Loading and responsiveness | 6.5/10 | Shared in-flight metadata loads, session-isolated preloading, retained tabs and smaller thumbnail decoding are implemented. Debug/ADB timings are not suitable for production speed claims. Release cold-start/page-transition p50/p95 measurements remain outstanding. |
| Production operations | 5.5/10 | Self-hosted streaming, expiry/reconciliation tasks and financial audit trails exist. Restrictive-network fallback, concurrent-audience capacity, end-to-end real payment exercises and interruption/refund operations need verification. |

## Before a wider paid launch

1. **Run controlled real-money acceptance tests once authorized.** Mobile Money success, failed/cancelled checkout, duplicate/delayed callbacks, reconciliation, refund/reversal and one admin-settled withdrawal. Current instruction permits no real payment submission; simulated/QA success is not a substitute for this evidence.
2. **Verify difficult networks and capacity.** TURN/TLS on port 443 is not currently configured. Test restrictive mobile/corporate networks, Wi-Fi/cellular handover, reconnects and sustained 30–60 minute broadcasts. Load-test intended audience sizes in a controlled environment; the current two-device result cannot establish server capacity or bandwidth cost.
3. **Set and operationalize interrupted-ticket policy.** Define what viewers receive if a paid host never starts, disconnects early or cancels. Existing admin refund/release paths need an explicit policy, clear user receipts and operational reconciliation. Set a practical minimum withdrawal and support process for manual settlements. Optional gifted requests remain gifts and do not imply fulfilment refunds.
4. **Measure the actual release experience.** Profile cold/warm launch and key pages on lower-cost devices and slower connections. Inspect Play-delivered download size and remove obsolete media dependencies when verified safe; the multi-ABI bundle size is not the per-device Play download size.
5. **Exercise moderation and support operations.** Test report handling, abusive/repeated comments, removal/rejoin denial, user blocks and admin incident response with multiple accounts. Room host moderation is implemented; its presence alone does not prove staffing or response quality.

## Product work after those checks

Creator goals, richer commissioned gift artwork, co-host/guest slots, live schedules/reminders, sensible interruption receipts and creator retention/earnings analytics would deepen the business. They should follow measured viewer-to-ticket conversion, gifting conversion and creator repeat-hosting data.

The strongest positioning is **local creator commerce**: Mobile Money funding, clear UGX pricing, public/VIP tickets, optional gifted requests and an understandable creator share in one app. A claim of better general video quality, privacy or reliability than established calling/live services would require evidence we do not yet have.
