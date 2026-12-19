# Native checks

Devices: OPPO CPH1933 and TPS450M, both connected through ADB. Test app: **KETUA QA**, package `com.sanyu.ketua.qa`, version 1.0.6 (4028). Original Play apps remain installed separately. QA Host (50) and QA Viewer (51) keep their previous test balances; no real debit or payout was made.

| Check | OPPO | TPS450M |
|---|---|---|
| Updated Likes | Anonymous Gold gate shown for the unmatched QA actor; no name or photo exposed | Same gate verified |
| Updated Messages | Inbox, match strip, conversation preview and normalized photo avatars loaded | Inbox and match strip loaded |
| Explore | Watch live, VIP rooms, My tickets and category navigation inspected | Updated app installed; responsive layout also covered by tests |
| Events & tickets | Four tabs loaded; live list showed the correct three remaining free admissions | Quota rules covered by backend tests |
| Mobile Money wording | Account and shared recharge route loaded with the new first-party labels | Wallet loaded with the new labels |
| My services | Shared implementation covered by widget tests | Creator studio, offering/booking tabs and creation action inspected |
| Notification paywall | Like notification stayed anonymous and opened the Gold plan sheet; no plan purchase confirmed | Same server rules apply; directly checked with this QA account in production MySQL |
| Larger back target | Wallet returned to Profile after a tap at physical coordinate **(112,178)**, near the bottom-right edge of its `[0,64]–[126,190]` leading area | Wallet returned to Profile after an edge tap at **(67,99)** inside `[0,32]–[75,107]` |

The final navigation accessibility change removes duplicate tab announcements while retaining an actionable semantic target. Its widget test checks a single tab label, a tap action and selection. The final QA APK is checked against embedded debug source for the navigation, back controls, startup and updated pages (`qa-build-source-check.json`).

Screenshots include the free Likes gate, Messages, Explore, live catalog/allowance, Mobile Money wallet, services and the notification-to-Gold path. Some screenshots include an unrelated device OS overlay; it is not part of KETUA.

Daily-limit enforcement, paid-ticket reuse after quota exhaustion, invitation denial and refunded-media access were verified with automated backend tests; this walkthrough did not open four new real broadcasts or make a payment. Earlier two-phone live/gift transport checks are documented in the separate native live audit.
