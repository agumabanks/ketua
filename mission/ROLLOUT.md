# KETUA release and recovery guide

**Release decision on 20 December 2026 — Hold provider activation.** The checkout serves live traffic. Build releases in a separate directory. Keep the application secret, personal data, signing keys and provider evidence outside the repository and meeting notes.

## 1. Check the current state

Run the following from the project root as the operator. The script runs local, read-only Artisan checks under the web account. Keep its output private because it contains financial aggregates.

```bash
runuser -u www-data -- ./mission/check-release.sh
```

A nonzero result needs investigation. The inbox status command returns 1 without an inbox table. After migration, check for overdue events, manual reviews and worker heartbeat. An open top-up alone can make the ledger report exit 1 during normal processing. Use `operations:health --json` for ongoing alerts and the full script at release review. A passing result still requires merchant, mobile and recovery checks.

## 2. Resolve incidents privately

| Owner | Evidence and action | Closure |
| --- | --- | --- |
| Identity support | For each held task, check the intended Firebase project, tenant, account presence, shared identity and current local reuse. Record a sanitized provider outcome and file cleanup state. | Confirm absence or complete an authorized retry after correcting the cause. Never clear attempts simply to restart the loop. |
| Finance | Under Payment Operations, review the six overdue cases. Check provider reference, tracking, amount, currency, ledger, reversal and statement. Escalate the untracked case by merchant reference. Route the deleted account through the liability or refund process. | Attach restricted case references and a second reviewer. Do not resubmit, credit or close from age alone. |
| Security | Restrict repository access and preserve a private snapshot. Identify the Android key owner and signing role, verify a recovery copy, assess session exposure and plan revocation or key rotation as applicable. | Remove runtime files and the signing key from tracking in a reviewed release branch. Check history exposure separately. Keep the live files intact during review. |

For a UTC order cohort, run `php8.2 artisan payments:audit-topups --date=2026-12-19` from the backend. Omit the date for all orders. Amounts use minor units. The report compares orders with their expected ledger entries. A missing fee is unknown. For daily close, separately compare provider settlement dates, fees, gross receipts, reversals, refunds, net deposits, unlinked ledger rows and wallet movements. Record differences with an owner and due date.

## 3. Prepare the backend release

1. Preserve all existing local work outside the web root. The first-pass rollback set is in `/var/backups/ketua-source-20261220-001618/`. Use `before/`, `manifest-v2.json` and `changes-v2.patch`. It covers only the 65 changed files. Take a consistent production database, media and secret backup. Rehearse a restricted restore, record recovery time and data loss window, and compare totals before cutover.
2. Build from the reviewed source including new files, the updated lock and the existing application work. Exclude host sessions, generated framework caches and obsolete development package manifests. In the new backend directory run `php8.2 /usr/bin/composer install --no-dev --prefer-dist --no-interaction --no-scripts --no-plugins` and `php8.2 /usr/bin/composer check-platform-reqs --no-dev`. Verify the installed and locked audits with `composer audit --no-dev` and `composer audit --locked --no-dev`. Regenerate the release package manifest with `php8.2 artisan package:discover`. Review the Agora and upstream Google autoload warnings before cutover.
3. On a restricted copy compare migration status with the four 19 December migrations. Rehearse discovery, routing, inbox and cleanup in that order. Check for long table locks, duplicate references and unexpected backfills. Record order counts, wallet totals and ledger totals before and after. Keep new top-ups quiescent and coordinate workers during the schema transition. MySQL schema operations can commit separately.
4. Only after the restore rehearsal and reviewed migration inventory, deploy the same four migrations during the release window. Keep replay disabled and routing on Pesapal. Verify the default route, order ownership, review flags, admin audit, ledger totals and old-client behavior. Inspect pending workers before restoring traffic. Compare the new release with the previous one under FPM and CLI.
5. Install the reviewed scheduler and rotation templates from `orange_backend/ops/` through host configuration management. Replace the existing scheduler entry to avoid duplicates. Check file ownership, PHP 8.2 extensions and heartbeat. Alert on command failures, overdue cleanup, pending top-ups, callback backlog and disk usage at 85%. Ensure repeated alerts for the same case are grouped.

## 4. Pilot discovery independently

- Set `DISCOVERY_REPLAY_ADMIN_IDS` to approved comma-separated administrator IDs. Set `DISCOVERY_REPLAY_ENABLED=true` only for the pilot release. Refresh configuration on all nodes.
- In the admin user detail page open the discovery preview. The path is `/admin/users/{id}/discovery/preview`. Use a consenting test viewer. Verify the counts, location, last reset and reason. Confirm once and retain the audit reference.
- On two compatible devices refresh Explore. Check revisit and dismissal, duplicate taps, newer swipes, report and block behavior, expiry, paid quotas and empty pools. Verify a marketing account cannot perform a reset.
- Disable the feature flag to stop replay delivery. Retain the history, suppression records and audit trail.

## 5. Pilot payments independently

- Assign `PAYMENT_ADMIN_IDS` narrowly. Store `OBPAY_API_KEY`, `OBPAY_MERCHANT_ID` and `OBPAY_WEBHOOK_SECRET` in server secret storage. Obtain them through the authorized [ObPay merchant account](https://obpay.online/dashboard/api-keys). Keep `OBPAY_ROLLOUT_APPROVED=false` through preparation.
- Set `OBPAY_CALLBACK_URL` to `https://ketua.sanaa.co/api/payments/obpay/webhook`. Confirm the public URL and certificate. Verify a signed test ping, the scheduled inbox heartbeat and the merchant check in `/payment-operations`. The app needs working shared cache locks across workers. The signed test is cached for seven days.
- Rehearse failure, duplicate delivery, stale status, wrong amounts, timeout, app restart, lost connectivity and provider switching with pending orders. Confirm one ledger effect and no automatic second prompt. Validate billing eligibility by store, region and product before enabling external collection. Complete the signed Android and iOS upgrade matrix.
- After finance and release approval set `OBPAY_ROLLOUT_APPROVED=true`, refresh configuration and sign in with fresh MFA. Within ten minutes choose the new provider, give a reason and confirm. The switch affects all compatible clients. Limit distribution of the compatible build for a controlled pilot. Earlier clients use Pesapal. Never request a mobile-money PIN in KETUA.
- If a discrepancy appears, select **Pause new top-ups** or switch new orders to Pesapal. Maintain both provider credentials, callbacks, status checks, workers and tables until outstanding cases close. Investigate held events before re-enabling new ObPay orders.

## 6. Roll back safely

Before migrations or provider changes, verify the recorded after-hashes and rehearse `git apply --reverse --check` with the v2 patch in an isolated release copy. Restore only unchanged files from the rollback set, verify the before-hashes, preserve unrelated work and use a coordinated release switch. Preserve bounded cleanup if reverting would restart old retries. After routing or replay data exists, use a compatible forward fix. Keep audit receipts, suppressed pairs and provider identities. Avoid a blanket migration rollback.
