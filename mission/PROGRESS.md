# KETUA delivery report

**20 December 2026 · Africa/Kampala · First implementation pass**

The source changes are in the live checkout at `/var/www/ketua.sanaa.co`. Web requests and scheduled commands can use the updated PHP code now. Four migrations remain pending. Discovery replay is off, Pesapal remains the default and no mobile build has been published. The 19 December PDF and audit ZIP preserve the baseline. Use this file, the updated workbook and `ROLLOUT.md` for current status. The historical registration patch is already incorporated.

## What changed

| Area | Available in source | Remaining release work |
| --- | --- | --- |
| Discovery | An authorized administrator can preview one viewer’s eligible past passes, confirm a reason and receive an audit reference. The preview expires in five minutes. One reset per day gives up to seven days to revisit eligible profiles. | Migrate, assign permitted admins, verify on devices and enable for a controlled pilot. |
| Flutter Explore | The viewer can revisit or dismiss the offer. A new revision refreshes the deck while preserving pending swipes. Current safety and location rules still apply. | Verify two-device refresh, offline swipes, revocation and expiry in signed builds. |
| Payments | Payment Operations supports Pesapal, ObPay or pausing new top-ups. Each order keeps its original provider. Legacy apps stay on Pesapal when ObPay is selected. Signed ObPay callbacks enter a durable inbox and independent verification controls the ledger. | Migrate, provision server secrets and roles, verify merchant, worker and callback, reconcile old orders, approve billing channels and run a carrier pilot. |
| Flutter wallet | Compatible apps support phone prompts, masked numbers, pending receipts, retry delays and recovery after interruption. Unknown submissions use the saved reference. | Test signed Android and iOS upgrades, network loss and real phone prompts. |
| Reliability | Cleanup attempts are bounded even on the previous schema. The migration adds retry times, review codes and backoff. Aggregate health and finance commands report unresolved cases. | Resolve historical cases, connect external monitoring and align scheduler PHP with FPM. |
| Release | Updated package lock, CI workflow, log rotation and scheduler templates, ignore rules and regression tests. | Install the audited packages in a fresh release, resolve tracked sensitive artifacts and verify remote CI. |

Replay covers passed Explore profiles only. It preserves swipe history, likes, active stars, blocks, matches and paid allowances. It cannot refill an empty local pool or reset story, video or feed views. Reports with unknown historical reporters are conservatively excluded from replay while present.

## Live findings at 00:29 EAT

- **Two overdue account cleanups** exceeded the retry cap. Both require private Firebase review. The previous HTTP 400 response does not establish whether either identity was deleted.
- **Six unresolved top-ups** include four tracked orders for existing accounts, one untracked order and one tracked order for a deleted account. Across eight top-ups, one settled and one failed. The local comparison found **zero mismatches** between those order states and their credit or reversal entries. The settled order lacks recorded fee data. Merchant outcomes and settlement totals remain unverified.
- **Runtime drift** affects 24 production packages. The updated lock and the isolated production install each returned zero Composer advisories. The running vendor directory still uses the previous packages. The baseline recorded 33 package-advisory entries.
- **Repository exposure** remains under review. Git still tracks 53 session files, 182 cache files, three compiled views and an Android keystore. Ignore rules only cover newly added files. No signing material was exported or rotated.
- Disk usage was 83.3%. The local readiness check exits 1 because unresolved cases, unfinished migrations and package differences need attention. This is the expected result until those conditions are addressed.

No live migrations, profile resets, manual credits, provider tests, secret changes, cron installation or store releases were performed as part of this pass. Existing scheduled processing continues.

## Verification

| Check | Result |
| --- | --- |
| PHP 8.2 and PHPUnit | 244 tests passed with 1,396 assertions. Included pre-migration compatibility, failure paths and ledger checks. |
| Flutter 3.47 | 139 tests passed. Analysis reported 375 informational items and zero warnings or errors. |
| Disposable MySQL 8 | All four migrations ran against synthetic legacy tables. Checked duplicate passes, blocking, replay receipts, cleanup holds and top-up classification. Dump and restore reproduced all ten INSERT statements. The disposable server was stopped. |
| Payment smoke | Rejected mismatches, credited once and reversed once with SQLite. Passed against copies of both the existing and new production dependencies. No payment network used. |
| Production package rehearsal | Fresh no-dev install passed PHP platform checks, route listing and audit. Rebuilt stale development cache files in isolation. Composer reported PSR-4 warnings for three manually loaded Agora classes and one upstream Google service class. |
| Source integrity | 36 edited and 29 new files checked against the exact working copy. Reverse and forward patch rehearsal reproduced the originals and all 65 updated files in isolation. Existing Git index preserved. |
| Live read-only checks | Web-server account loaded the admin routes and ran health, cleanup status, reconciliation dry-run and finance audit. All four new migrations are pending. |

Remote CI, sustained concurrent payments, real merchant callbacks, signed app builds, full production restore and release cutover remain unverified. Keep detailed payment and identity evidence in restricted systems.
