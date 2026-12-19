# KETUA • 90-day mission plan

> **20 December update** · [Implementation status](PROGRESS.md) · [Rollout and recovery](ROLLOUT.md) · [Current tracker](KETUA-mission-tracker.xlsx). The audit below preserves the 19 December baseline. The original candidate patch has been incorporated.

**DevOps, Laravel, Flutter and admin operations** · 19 December 2026 · Internal planning copy

> **Start with recovery. Ship discovery replay first.** Keep Pesapal as the default while building ObPay behind a switch. Expand only after both providers can resolve their own orders through a switch, restart and rollback.

## Decisions for the first week

| Priority | What the audit found | What to do next |
|---|---|---|
| P0 • Privacy | Two account cleanup tasks still await Firebase. The oldest is 45 days old. | Assign an incident owner today. Verify the provider outcome and stop unbounded retries. |
| P0 • Money | Six of eight top-ups are pending beyond the 30-day scan. One has no tracking ID. | Reconcile all six against merchant evidence before enabling a second provider. |
| P0 • Release | Production files differ from Git. A keystore and runtime files are tracked. Composer lists eight high-severity entries. | Preserve source, contain sensitive artifacts, patch and demonstrate a clean rebuild. |
| P1 • Discovery | 52 active pass rows cover 33 distinct pairs for nine non-demo, non-QA viewers. | Preview eligible profiles per person. Reset pass exclusions without deleting history. |
| P1 • Checkout | The server, admin checks, scheduled work and mobile checkout assume Pesapal. | Store the provider on each payment and build a phone-prompt experience in Flutter. |

## Why a reset alone will not solve empty decks

Of 34 accounts marked non-fake and non-QA, 21 met basic adult, visible, unblocked and discovery-enabled conditions and had an image row. **Only 16 also had both location fields populated.** This is an upper bound for that local pool. Valid coordinates, mutual preferences, distance, prior actions and privacy rules can reduce it further. Country mode has different rules. These counts do not measure daily active users.

A reset can restore choices for someone who passed on people. It cannot create local supply. Show an accurate preview before an admin acts. Help users complete a profile, fix location, adjust preferences voluntarily or request a new-match alert.

## Scope and limits

I reviewed the current working tree, active service and scheduler configuration, aggregate MySQL results under a read-only transaction, log counts, release evidence and public provider documentation. Tests ran in temporary copies without the production environment file. No production records, credentials, routes, deployment files or gateway settings were changed. No provider transaction, deletion, account sign-in, device trial or store submission was performed.

The schedule, targets, permissions and UI labels below are recommendations. The companion tracker turns them into owner assignments and acceptance checks. The optional patch is separate from the live application.

---

# Recover stuck work first

**Incident runbook** · Assign one named owner per case and record evidence in a restricted incident log.

## OPS-01 • Resolve account cleanup

The scheduler invoked cleanup every five minutes. From 14–18 December inclusive, application logs recorded **2,880 Firebase HTTP 400 retry events**. The two open tasks both await Firebase, with up to 13,010 attempts on one task. The scheduler can show DONE because the service catches per-task errors and the command exits successfully. The reason for the provider rejection is still unknown.

1. **Triage today.** Restrict access to case references. Verify the intended project, tenant if relevant, provider identity mapping, shared-account protection and deletion authorization. Inspect a sanitized provider error code through approved diagnostics. Never copy identifiers, tokens or response bodies into tickets.
2. **Separate failure classes.** Confirm already-absent identities before marking complete. Quarantine persistent validation or permission errors for review. Retry temporary failures with backoff, jitter and a maximum attempt count. Track file removal and identity removal separately. Preserve the existing shared-identity guard.
3. **Prove recovery.** Use disposable staging identities for success, already missing, denied, temporary outage and shared-identity tests. Resume only verified tasks through the normal deletion workflow. Confirm both case outcomes and zero overdue unassigned tasks. Alert on age even when the command exits successfully.

Evidence comes from `AccountDeletion.php:93–112`, `FirebaseAccounts.php`, `CleanupAccounts.php` and [Google’s project deletion API](https://cloud.google.com/identity-platform/docs/reference/rest/v1/projects.accounts/delete). A 400 alone cannot establish whether an identity still exists.

## FIN-01 • Close the six stale top-ups

The eight local orders comprise one settled, one failed and six pending. Five pending orders join to non-fake, non-QA accounts. Verify the remaining case separately. **Pending is an unknown payment outcome.** The count alone gives no basis for a credit, write-off or claim of lost funds.

| Case | Finance and engineering procedure | Completion evidence |
|---|---|---|
| Five tracked | Match merchant reference, tracking ID, currency and gross amount to provider records. Use the existing verified admin check only after confirming the order. It may change a balance. | One ledger credit per verified settlement, confirmed failure, or assigned exception with next review. |
| One untracked | Search the merchant statement by original reference. Escalate missing proof to provider support. Restore a verified tracking link under review when possible. | Verified link and matching balance, or a documented unresolved case. No replacement charge. |
| All orders | Compare ledger, wallet, reversals, provider totals and fees. Separate QA from real funds. Require finance sign-off. | Zero unexplained differences before ObPay rollout. Keep evidence through rollback. |

---

# Reset viewed profiles safely

**DISC-01 to DISC-04** · First release covers the Explore swipe deck. The action affects one viewer and preserves other people's choices.

## What the current app remembers

The Flutter pass calls `dislikedProfile`, which delegates to `MatchController::dislikeProfile`. It removes the viewer’s outgoing like and writes a pass. Explore excludes every target with **any** unrewound action and also excludes outgoing likes. The existing paid Rewind acts on the last eligible swipe and consumes allowance. Refresh also discards returned IDs already present in Flutter’s list.

Of the 52 non-QA, non-fake viewer pass rows, seven have an earlier active like or star against the same target. Setting every pass to rewound would still leave those older exclusions and would change what Rewind can undo. Use distinct targets and a separate replay rule.

## Proposed admin flow

1. **Users → User details → Discovery.** Show last refresh, ordinary eligible count, distinct replayable count, saved location status and a coarse reason when empty. Hide other people's identities and private reasons. Fetch the preview on demand.
2. **Reset passed profiles.** Show a confirmation such as “Up to 4 previously passed profiles can appear again. Likes, matches and blocks stay unchanged.” Require a case reason, user request or documented authorization, and a fresh preview. Disable when zero qualify. Start with one user at a time.
3. **Confirm and record.** Use the existing MFA session, `checkLogin`, `admin`, CSRF and a new explicit discovery permission. Deny marketing and other roles. Apply a per-viewer cooldown and return the new revision, eligible count and audit reference. Make retries return the original result.
4. **In the app.** Refresh on resume, Explore activation and manual refresh. Show “You can revisit people you passed” and a choice to view or dismiss. Offer a later self-service option after exhaustion with cooldown and an opt-out. Keep Rewind a separate premium benefit.

## Distinguish the different kinds of views

| Surface | Replay behavior |
|---|---|
| Explore profiles | Eligibility changes only for the selected viewer’s prior passes. Preserve current likes, matches, stars, blocks, hidden accounts, reports and premium usage. |
| Stories | Later, add a per-viewer “Watch again” list for unexpired, allowed stories. Preserve creator view history in `view_by_user_ids`. |
| Feed and short videos | Add a replay lane or reset the local feed cursor. Keep post counters, daily unique video views, creator payouts, paid unlocks and moderation intact. |
| Search, map and chat | Keep these outside the reset. A refresh must never reopen contact, publish location or restore expired messages. |

---

# Discovery implementation and tests

**Engineering specification** · All routes and schema additions on this page are proposed.

## One rule for preview and delivery

Extract the current matching filters from `UsersController::getExplorePageProfileList` into a shared query. Apply `ProfileVisibility::discovery`, current images, mutual age and gender, radius or Passport, QA separation, fake-profile policy and self-exclusion. Preserve the current incognito rules. Recheck at delivery because preferences and safety decisions can change.

1. Add a per-viewer revision and a replay batch table. Store actor, reason code, request UUID, viewer, expiry, revision and creation time. Store distinct candidate pairs with the latest active pass ID at preview. Index swipe history by viewer, target, rewound and ID. Check MySQL query plans first.
2. For each target, use the latest unrewound action. Require a pass, no current outgoing like, no match and no safety exclusion. For the pilot exclude any prior active star, even if subsequently passed. Ignore an older ordinary like only when the pass superseded it and no current relationship exists. Never regenerate a removed like.
3. The current report write records the target without a reliable reporter pair. Introduce a private reporter-to-target suppression on report and honor it in both paths. Conservatively hold targets with unresolved legacy safety ambiguity out of replay until reviewed. Never expose who reported whom.
4. Under the same viewer lock as swipes, recheck preview version, save batch and audit atomically and advance the revision. Return conflict for stale previews. Only an unchanged pass ID in a live batch may bypass the swipe exclusion. A new swipe consumes that grant permanently, including after a later undo. Prevent undo from crossing into old batches. Keep original swipe history and quota accounting intact.

## API and Flutter handoff

| Proposed operation | Contract |
|---|---|
| GET /admin/users/{id}/discovery/preview | Counts and coarse reasons, short-lived version bound to viewer and actor. Omit profile IDs. |
| POST /admin/users/{id}/discovery/resets | Preview version, reason code, UUID. Persist once per viewer and key. Audit write failure rolls back the change. |
| Existing Explore response | Add discovery_revision, empty_reason and replay availability. Check revision before local deduplication. Re-fetch without stale card IDs. |

Use the Flutter generation guard to discard old responses. Keep pending, failed and reserved actions until synced or explicitly resolved. Clear cached cards, page controllers and undo state only for the affected account. A fresh request still excludes in-flight IDs. Older builds may need to reopen Explore. Pilot with revision-aware clients.

**Acceptance** • Test two users and two devices, repeated passes, like then pass, a new pass during confirmation, paid actions, both directions of blocking, reported and incognito profiles, no location, zero candidates and stale responses. Disabling replay must immediately stop delivery without restoring old database snapshots.

---

# Let admins switch payment providers

**PAY-01 to PAY-03** · Start with UGX mobile-money top-ups. Keep wallet spending, subscriptions, digital goods, refunds and creator withdrawals under separate controls.

> **A provider switch changes only new orders.** A Pesapal checkout started at 09:00 still settles through Pesapal after an admin selects ObPay at 09:05. Reverting at 09:10 leaves ObPay responsible for its own pending orders.

## Admin → Payments → Providers

Show a radio choice for **Pesapal**, **ObPay** or **Pause new top-ups**. Display the current default, eligible app versions, last successful check, last callback, pending count and oldest pending age by provider. Make clear which users will stay on Pesapal. A pause must leave status, callbacks and reconciliation available.

- Restrict changes to designated payment admins with recent MFA, CSRF, a reason and a version check. Show old and new settings and require confirmation. Record before and after values, actor and timestamp in the same transaction. The current best-effort admin log alone can silently lose a record.
- Show a masked merchant identifier and readiness results only. Store API and webhook secrets separately outside Git, the app and public files. Configure them through the server’s approved secret store. The admin can run a non-charging check. Show failures without dumping headers or payloads.
- Block activation until credentials, merchant identity, callback checks, compatible client, worker health and finance approval are current. Distinguish “accept new orders” from “verify existing orders.” Keep old credentials available for reconciliation through controlled rotation.

## Backend migration sequence

| Phase | Deliverable and safety check |
|---|---|
| Expand | Add versioned routing settings, a provider field on top-ups, provider reference, initiation state, next check time and a durable event inbox. Keep current IDs and ledger uniqueness. Add provider-scoped reference uniqueness before relaxing global tracking constraints. |
| Backfill | Prove provider provenance from order history. Assign verified historic top-ups to Pesapal, including old pending orders. Hold ambiguous rows for finance. Leave internal purchases provider-neutral. Compare counts and balances before and after. |
| Route | Keep the user and idempotency key check. Resolve an existing order before provider availability checks. For new orders, lock the route version, persist provider and reference, then initiate once outside the DB transaction. A missing URL is never a reason to submit again. |
| Verify | Route wallet availability, initiation, status, callbacks, admin verification and scheduled work through a common provider service. Normalize results before calling the shared ledger. Preserve Pesapal IPN and return URLs. |
| Roll back | Switch new orders to Pesapal or pause. Retain both adapters, callback routes, schema and workers until all open cases close. Never roll back to a binary that treats every order as Pesapal. |

Keep old clients on Pesapal while allowed and healthy. If an old build cannot use the active route, return an explicit update or unavailable message. Never silently send an already-started payment to another provider.

---

# ObPay checkout and verification

**PAY-04 to PAY-06** · The public [ObPay developer reference](https://obpay.online/docs) documents Uganda mobile-money prompts. The private [API keys page](https://obpay.online/dashboard/api-keys) was not accessed. No ObPay credentials were used or validated.

## Server and mobile contract

1. **Prepare.** Use the [authentication guide](https://obpay.online/docs#authentication) and server-side GET /ping to verify merchant identity. Keep KETUA’s UGX 1,000–1,000,000 range and integer UGX units. Confirm the payer’s number and name, normalize the number, and omit placeholder email addresses. Never collect a mobile-money PIN in KETUA.
2. **Initiate once.** Use [POST /collect](https://obpay.online/docs#collect) with a saved unique reference of at most 40 characters, such as the order UUID. Save the original gross amount. If a timeout or HTTP 202 leaves submission uncertain, keep that reference and verify. Do not retry the charge, even after a lookup returns 404.
3. **Guide the payer.** Add provider, order ID, state, next action, masked number and next check time to the response. Persist the key before sending. Show a phone approval message only when a prompt was sent. For Pesapal keep the restricted HTTPS checkout. If ObPay supplies no usable next action, show “Checking payment” and recover by reference. Keep ObPay hosted redirects off until their hosts are verified.
4. **Resume.** Display all unresolved orders with amount, provider, time and a check button. Reopen after process death or network loss. Apply provider cooldowns and server throttling across all callers. For pending ObPay lookups, wait at least 30 seconds between calls, then back off. Never imply that closing the app cancels a charge.

## Safe settlement

Use a dedicated POST /api/payments/obpay/webhook. Verify the [signature](https://obpay.online/docs#webhooks) over the untouched body using the separate signing secret, HMAC-SHA256 hex and a timing-safe comparison. Reject invalid requests. Persist valid deliveries before acknowledging. Deduplicate events, accept tests without credit and quarantine unknown references. Restrict work to collection events.

Independently [look up the transaction](https://obpay.online/docs#status) using the saved reference. Verify merchant context, collection type, reference, currency, gross amount and final success. Record fees separately. A prompt, redirect or signed notification cannot authorize a credit by itself. Lock user and order, credit once, and retain an immutable ledger entry. Conflicts go to review. Handle a verified reversal once through a compensating entry and retain the existing negative-balance freeze.

Replace the ten-minute job’s 30-day cutoff and oldest-updated batch of 50 with due-time scheduling. A successful recheck of an already settled order can leave its timestamp unchanged and crowd out later cases. Use separate pending and reversal queues, update the next check on every attempt and send aged or untracked orders to review. Keep a daily statement comparison independent of webhooks.

Keep [Pesapal IPN](https://developer.pesapal.com/how-to-integrate/e-commerce/api-30-json/registeripn) and [tracking-ID verification](https://developer.pesapal.com/how-to-integrate/e-commerce/api-30-json/gettransactionstatus). Preserve the provider-specific status mapping. [ObPay refunds](https://obpay.online/docs#refunds) require support review. Track each refund and its evidence separately from an internal wallet refund. Never substitute a payout.

---

# Test and release the payment switch

**PAY-07 and REL-02** · Treat merchant readiness, ledger correctness and store distribution as three independent gates.

## Test matrix

| Scenario | Required result |
|---|---|
| Same key, double tap, two devices | A single persisted order and at most one initiation. A changed amount on the same key returns a conflict. |
| Switch during checkout, then revert | Each original provider still verifies its own order. New compatible orders follow the latest setting. A pause blocks only new initiations. |
| Callback before response, duplicate or replay | Valid early events survive a process restart. Status, admin and worker races produce one credit. Duplicate deliveries acknowledge safely. |
| Wrong reference, amount, type, currency or signature | No balance change. Separate rejected messages from authenticated discrepancies requiring finance review. |
| Lost network, 202, late 404, missing URL | No duplicate prompt. Show unresolved status across restart. Respect provider cooldown. Unknown orders stay visible to support. |
| Late success, reversal, spent funds or deleted user | No state regression from stale events. A verified reversal debits once. Freeze a negative balance. Deleted-account funds go to review. |
| Worker or provider outage | Backlog retained durably. Recovery drains oldest due cases fairly. No fallback charge. Totals reconcile by provider and currency. |
| Old app, new app, marketing account | Legacy app receives a compatible action or clear refusal. New app handles a prompt. Marketing cannot view payment details or change routes. |

## Staged launch

**Lab.** Use deterministic provider fakes, Pesapal demo and [ObPay local simulation](https://obpay.online/docs#testing). ObPay documents no external no-money sandbox API. Its simulation cannot prove network delivery or settlement. Use a controlled destination for signed tests. ObPay’s test-ping operation can notify every active destination for the merchant.

**Controlled acceptance.** After operator authorization and agreement with the provider, verify a small real collection on each intended network, including MTN and Airtel, and reconcile gross, fee, net and wallet receipt. Test rollback with an open order. Obtain finance sign-off. No live collection was made in this audit.

**Distribution.** Classify subscriptions, stars, coins, paid content and online live access separately from physical stays and in-person events. Review each platform, storefront and applicable exception under [Google Play Payments](https://support.google.com/googleplay/android-developer/answer/9858738?hl=en) and [Apple §3.1](https://developer.apple.com/app-store/review/guidelines/#in-app-purchase). Prevent an externally funded balance from bypassing required billing. Gate each product server-side until its compliant purchase flow is confirmed.

**Pilot.** Start with named consenting testers, then a small eligible cohort. Use transaction counts and manual review at this volume. Require a reconciled trading day and at least ten verified pilot transactions before expansion. Pause on one duplicate, wrong credit, lost order or unexplained mismatch.

---

# Make deployments reproducible

**OPS-02 to OPS-05** · The working directory is a production checkout. Preserve the running state before cleaning up source control.

## Protect the source and build pipeline

- Git HEAD was `2efbd7f`. Within `Orange/lib` and `orange_backend/app` alone, 124 tracked files were modified and 96 files were untracked. The validation workflow was untracked too. Create a reviewed source snapshot in a private staging repository. Explicitly include migrations, tests, local plugins and infrastructure. Avoid blanket staging, reset or cleanup in production.
- Git tracks a keystore, 53 session files, 182 cache files and three compiled views. Treat these as potentially sensitive. Restrict repository access, evaluate prior distribution, determine whether the keystore is used, compare public certificate fingerprints to the authorized [Android signing identities](https://developer.android.com/studio/publish/app-signing), then plan revocation or rotation as applicable. Preserve upgrade continuity. No key material or session content was inspected.
- Stop tracking generated files in a clean clone. Coordinate any history rewrite with repository owners. Add secret scanning, artifact allowlists, protected reviews and signed, immutable release artifacts. Rebuild and restore a release from the reviewed commit before replacing this checkout.

## Runtime and dependencies

Nginx points at Laravel public with PHP 8.2 FPM. Cron uses the system PHP CLI, observed at 8.4.17. CI specifies 8.2. Align the web, scheduler, worker and test runtimes at a supported, validated patch level. File cache and sessions plus synchronous queues are configured. Before using asynchronous payment jobs, deploy supervised workers, durable storage, retries, failed-job review and shared locks. Test that background traffic cannot starve the API.

The [Composer audit](https://getcomposer.org/doc/03-cli.md#audit) of the production lock reported **33 package-advisory entries** across eight packages, including 8 high, 20 medium and 5 low. Installed versions match those lock entries. This is a dependency inventory result. Applicability and incident impact need separate assessment. Prioritize high entries and review the remaining set in staging. Re-lock, rerun the audit and exercise auth, payment, mail, media and admin regressions. Track each exception with owner and expiry.

## Recovery and capacity

The filesystem was 82% used with about 71 GiB available. Application and scheduler logs were roughly 64 and 33 MiB. Check rotation and growth across media and release artifacts. Alert at 85% and 95%, and on forecast depletion. Do not remove active media. Monitor LiveKit separately from Laravel.

Propose encrypted off-host backups of MySQL, media, private storage, deployment manifests and recoverable key versions. Test an isolated restore monthly with outbound payments, notifications and identity deletion disabled. Verify chat decryption, media access, wallet totals and event deduplication. Target a 15-minute database recovery point and two-hour service restore. Existing restore capability and off-host coverage were unverified.

---

# Improve the product on both sides

**Product backlog** · Prioritize fewer dead ends, safe conversations and clearer payment outcomes. Sequence new features behind the recovery work.

| Admin capability | What the user gets | Decision metric |
|---|---|---|
| **Discovery health** shows coarse empty reasons, eligible counts and pass history totals. Suppress small audience breakdowns. | “Update location”, “Edit preferences”, “See passed profiles” or “Notify me” according to the actual cause. | Empty sessions that reach a usable card within 24 hours. |
| **Local supply dashboard** measures where onboarding stops and the proportion with a usable photo and location. | A short checklist with photo quality guidance, location permission recovery and optional interest prompts. | Profile completion and time to first eligible card. |
| **New-match alerts** cap frequency and respect quiet hours, hidden users and preference changes. | Opt in to an alert only when fresh eligible profiles arrive. A discreet notification opens the refreshed deck. | Return to a new card, opt-outs and failed deliveries. |
| **Trust and safety inbox** combines report assignment, response deadlines, case history and appeal outcomes. | Report and hide in one step, receive a private case receipt, manage blocks and see a safe status. | Time to first action and repeat exposure after reporting. |
| **Payment support timeline** shows masked events, provider, verification, fee, age and next owner. | A receipts inbox with copyable support reference, pending recovery and separate wallet and provider refund states. | Time to verified resolution and duplicate-charge complaints. |
| **Live and creator operations** surface room health, moderation, ticket access, payout holds and approval reasons. | Rejoin an entitled room after reconnect, see an itemized earnings statement and understand holds. | Successful rejoins without a second debit, and payout disputes. |

## Mobile quality before expansion

- Test on a low-memory Android phone and an iPhone. Cover 200% text, screen readers, dark mode, weak connectivity, permission denial, logout and account switching. Verify drafts, payment state and swipe queues stay with the correct account.
- Profile first-card time, image memory, dropped frames and background data. Offer data saver, lower media prefetch and Wi-Fi-only video autoplay. Verify that calls, audio and camera resources release after navigation.
- Review chat’s three-second foreground polling under load. Measure overlapping requests and battery use. Add cancellation, backoff and delta sync before choosing a push transport. Keep message content and precise coordinates out of telemetry.
- Exercise sign-in, onboarding resume, swipe, match, chat, purchase, reservation expiry, ticket check-in, creator access and account deletion on upgrades. Chat text protection at rest does not establish end-to-end encryption.

---

# Run the 90-day mission

**Suggested staffing** · One backend lead, one Flutter lead, a DevOps owner and shared QA, product, support and finance. Assign named owners at kickoff. The windows are estimates and can overlap where dependencies allow.

| Window | Work and accountable team | Exit decision |
|---|---|---|
| Days 0–3 | Operations owns deletion triage, finance owns six payment cases, release lead preserves the checkout. | Every incident has evidence, an owner and a next check. Hold new gateway traffic. |
| Days 4–14 | Release lead rebuilds staging, fixes tests, patches dependencies and rehearses restores. Product approves replay and payment scope. | Clean build, test baseline, no unaccepted high findings and a demonstrated rollback. |
| Days 15–30 | Backend and Flutter deliver discovery preview, revision, safe replay and empty-state guidance. Payments team prepares provider fields with Pesapal unchanged. | Two-device replay and safety matrix pass. Existing order and balance totals match. |
| Days 31–45 | Backend ships provider routing in staging, durable callbacks and an exception queue. Flutter adds direct prompts and receipts. | Full payment matrix passes against fakes and demo. Finance closes or documents historic cases. |
| Days 46–60 | QA runs upgrade, provider and rollback drills. Finance and release lead approve an eligible pilot if gates pass. | No unmatched money, unresolved critical issues or unsupported client paths. Otherwise keep Pesapal. |
| Days 61–90 | Product iterates on supply, safety, rejoin and low-data features. Operations proves recovery again. | Review results weekly, expand only when evidence supports it, retire ineffective changes. |

## Operating dashboard and stop rules

**Proposed targets.** Capture seven days of baseline counts first. With this small audience, report raw counts and denominators alongside percentages. Avoid experiments that would expose identifiable users.

- **Operations** · Page on a missing scheduler heartbeat for five minutes, overdue cleanup beyond 24 hours, a missed backup or a payment worker backlog older than ten minutes. Aim for 99.9% monthly API availability and p95 Explore under 800 ms at an agreed staging load.
- **Discovery** · Count valid empty responses separately from errors, location failures and loading. Measure unique replay grants, actual cards rendered, subsequent matches and reports. Aim for 20% fewer unresolved empty sessions from baseline. Disable replay on any visibility or quota violation.
- **Payments** · Track initiated, uncertain, verified, credited, reversed and aged orders by provider. Reconcile daily. Alert on any duplicate or amount discrepancy and assign unresolved orders after 30 minutes. Use the original reference in every investigation.
- **Mobile** · Target 99.5% crash-free sessions and p95 first usable card under three seconds on the agreed test network. Compare app versions. Halt rollout on a reproducible purchase, sign-in or data-loss regression.

Daily incident review belongs to operations and finance. Weekly product reviews compare the metrics with support cases. Require a named release approver, a rollback owner and a recorded go/no-go decision for each launch.

---

# Evidence and verification record

**Audit date** · 19 December 2026 · Counts are a point-in-time internal snapshot. Paths below are relative to the project root or the named application.

## Independent checks in an isolated copy

| Check | Result and interpretation |
|---|---|
| Laravel 12.75.0, PHP 8.2.34, PHPUnit 11.5.57 | Baseline 220 tests, 1,144 assertions, five marketing setup errors and two phone registration failures. SQLite in memory. |
| Candidate patch | Correct test-only schema and seed rows, then render the username with an escaped at-sign in Blade. All 220 tests passed with 1,188 assertions. Patch applicability checked. No deployment. |
| Payment smoke | Existing SQLite smoke passed for mismatched amount, duplicate settlement, duplicate reversal, billing aliases and checkout port validation. No real network settlement tested. |
| Flutter 3.47.0, Dart 3.13.0 | Locked dependency resolution succeeded. 132 tests passed. Analysis reported three warnings and 375 informational items. No analyzer errors. |
| Release evidence | Source version 1.0.17+4039 matches the Android validation record. That record says not uploaded. Store status today, signed upgrade, iOS build, device and carrier acceptance remain unverified. |

The five marketing tests attempted to add existing fields. Aligning the schema exposed an inconsistent seed row and a literal Blade expression in the clients list. The phone fixtures lacked timestamps written by registration. These failures do not establish a production registration outage. See `registration-marketing.patch` for the tested four-file change. Review in a clean branch before applying.

Flutter warnings cover an unnecessary null comparison in `earnings_withdrawal_screen.dart:351`, an unused import in `paid_protection_test.dart:3` and a missing superclass call in `video_preloading_test.dart:22`. Fix these and prevent new warnings in CI. Pin the SDK and add MySQL migration, lock-contention and signed upgrade checks to the SQLite and widget suites.

## Where to start in the code

| Area | Primary files and entry points |
|---|---|
| Discovery | Laravel app/Http/Controllers/UsersController.php:264–370 and 712, MatchController.php:145–168, ReportController.php:19–51, app/Services/ProfileVisibility.php and DiscoveryRadius.php. |
| Admin and Flutter | Laravel routes/web.php:76–78, AdminUserProfileController, AdminActivityLog. Flutter lib/screen/explore_screen/explore_screen_view_model.dart:56 and 250–300, widgets/full_image_view.dart. |
| Ledger and routing | Laravel routes/api.php:223–233, CommerceController.php:5–16, ExploreOperationsController.php:64–77, Commerce.php:30–36, KetuaPesapal.php and Console/Commands/ReconcilePayments.php. |
| Mobile wallet | Flutter lib/screen/commerce/account_wallet_screen.dart:81–194 and 469–474, commerce_api.dart and lib/utils/network_guard.dart. |
| Release and recovery | .github/workflows/validation.yml, orange_backend/app/Console/Kernel.php, docs/security/2026-12-03-hardening.md and evidence/mobile-release/1.0.17-4039/validation.json. |

**Review package** · MISSION.md is the editable plan. The tracker carries priorities, dependencies and exit checks. The patch addresses only the verified baseline defects. Replay and provider routing remain planned features.
