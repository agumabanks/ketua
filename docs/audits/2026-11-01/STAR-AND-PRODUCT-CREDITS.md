# Star and product credits — 1 November 2026

The requested policy is implemented: **paid Stars create recipient cash earnings using the existing gift/creator share; free or plan-included Stars do not.** Received Stars do not become new spendable Stars.

## Crediting and funding

- A Star pack credits the buyer's purchased-Star entitlement and records its settled funding source, currency, quantity and value. Consuming a paid unit allocates its share of that funding to a recipient earning. Integer remainders stay in the funding lot until the last unit, preserving the pack value exactly.
- Each delivery has a durable request key and an owned receipt. Duplicate requests return that receipt, including after a later pass removes the matching profile row. Reusing the key for another recipient is rejected. Account locks, entitlement consumption, delivery and recipient credit commit together.
- Included Stars use their allowance without consuming purchased funding and create no cash earning. Test-funded packs remain excluded even if test mode is later disabled. Untraceable units create no cash credit.
- Existing unused, traceable purchased Stars were preserved by migration `2026_11_01_200000_funded_star_credits`. The migration does not change purchased-Star counters or create earnings for previous deliveries.
- Paid-Star receipts enter the existing held gift/creator earnings ledger. The creator share is captured on delivery when configured. Existing creator approval, seven-day hold, administrator release, source-funding checks and payout review apply. A credit is not an external payout.
- Star counts and receipts are available in Earn. The purchase screen distinguishes included and purchased Stars and describes recipient earnings. Admin earnings review identifies Star receipts separately from gifts.

## Other product checks and fixes

- Coin packs credit the buyer once; gifts debit the sender, credit the recipient's coins once and consume eligible funding once. Replaying a delivered gift after a catalog price change returns the original receipt.
- Content purchases grant access and record the creator's sale once. Existing accommodation/event tests verify host credit, cancellation/refund and category-specific payout eligibility.
- Membership purchases credit the buyer once. A new order extends the existing term; retrying the original order does not. Fixed default 30-day orders storing a null period and subsequently rejecting their own retry.
- Platform memberships do not create a recipient payout. Gift coins, sendable Stars and cash earnings remain separate balances.

## Validation and rollout

Backend validation: **98 tests, 530 assertions passed on PHP 8.2**, using isolated SQLite memory fixtures. New cases cover migration replay, pack/delivery replay, rounding conservation, included Stars, blocked recipients, test funding, conflicting request keys, atomic rollback on recipient-credit failure, held earnings, withdrawal replay/rejection, unsafe/refunded funding, gifts, content and membership entitlement extension.

Mobile validation: **55 Flutter tests passed**. Flutter analysis reports zero errors and zero warnings, with informational style findings remaining. Android debug compilation passed. Updated test artifact: `Orange/build/app/outputs/flutter-apk/app-debug.apk`, SHA-256 `4957bee6c066adccbc777a9da1d069cf0cc6c204219e6278ed7a5dadcb81ac0f`.

The new migration is applied on this backend. Read-only MySQL discovery, matching and Earn checks pass; the admin earnings page renders. No live Stars, gifts, orders, account credits or payouts were created for testing. Frontend changes require an app update; no Play release has been published.
