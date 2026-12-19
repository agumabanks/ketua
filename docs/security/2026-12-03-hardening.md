# Platform security hardening — 3 December 2026

The production dependency set was updated from Laravel 12.69.3 to 12.75.0,
with patched Symfony components and PragmaRX Google2FA 9.1.0. Composer audit
reports no known advisories for the resulting installed production packages.

## Administrator access

Password verification creates a five-minute pending challenge, without an
administrator session. Every administrator must enroll a time-based authenticator
on their next sign-in, then supply an authenticator or single-use recovery code
on subsequent sign-ins. Ten recovery codes are shown once at enrollment; keep
them in a password manager. The authenticator setup key never leaves this site.
Secrets and recovery hashes are encrypted in `admin_security`. Recovery codes
are hashed before encryption. TOTP counters prevent replay; row locks serialize
enrollment and recovery-code consumption. Challenges have IP and account limits.

Old sessions are rejected. Verified sessions are bound to both the password
and the enrolled authenticator, so changing either revokes their access.

Admin deletion, mode changes, and logout use POST with CSRF protection. The login
and password-change routes also require CSRF tokens. Their UI controls and cached
script version URLs were updated together. The obsolete login-page database
credential password-reset modal was removed; verified password changes remain.

## Mobile sessions

New tokens expire after 30 days. `security:limit-mobile-tokens` caps existing
tokens at 30 days from migration; it never extends earlier expiries or revives
expired tokens. Users sign in again when their session expires. Expired-token
pruning runs daily through the existing Laravel scheduler.

## Browser policy

Application responses carry CSP with per-response nonces for trusted inline
scripts, no inline event handlers, no objects or frames, and same-origin forms
and connections. Stricter existing policies are preserved. HSTS is one year,
without includeSubDomains or preload. The nginx header include also covers
static assets, media, and server-generated errors.

## Chat storage and remaining E2EE work

New message text and conversation previews use authenticated encryption at rest.
`security:encrypt-chat-text` backfills legacy text in bounded batches using
compare-and-swap updates. Legacy reads, expiry, replies, and client JSON remain
compatible. This uses the existing Laravel encryption key: preserve that key
and its secure backups. Existing historical backups may still contain plaintext.
Media files are not encrypted by this text backfill.

**End-to-end encryption is not enabled.** The server can still decrypt text.
E2EE needs an independently reviewed mobile protocol, device key storage and
verification, encrypted attachments, multi-device recovery, a message migration
policy, and an Android release. It must not be claimed in product copy before
that rollout has been implemented and verified.

## Deployment and verification

A separate staging checkout and SQLite fixtures were used before touching the
live dependency directory. Full backend tests, security-specific tests, payment
reconciliation smoke tests, dependency audits, JavaScript/PHP syntax checks, and
browser authenticator enrollment/sign-in checks were run. The final production
dependency set passed 215 tests and 1,161 assertions using SQLite fixtures. Browser checks found
no JavaScript or CSP violations during the tested sign-in flow.

Apply only `2026_12_03_220000_create_admin_security_table.php` on deployment, then
run the two security commands above. Keep the existing scheduler enabled.
Production secrets are never copied into the staging checkout. Operational
rollback copies are restricted to root in `/tmp/ketua-security-backup`.

After text backfill, a rollback must retain `EncryptedChatText` and its casts,
or decrypt the affected fields in a controlled maintenance procedure first.
Rolling straight back to code that expects plaintext would display ciphertext.

## Live verification

The update is deployed. The homepage and admin login return 200. Unauthenticated
MFA access redirects to sign-in; the wallet returns 401. Former GET mutation
routes return 405. Live POSTs without CSRF tokens return 419, while a token-bearing
empty login request reaches normal validation (422). CSP and HSTS are present.
New static responses also carry HSTS; existing CDN-cached assets may retain
older headers until refreshed.

The chat backfill encrypted 18 text fields. Verification found zero remaining
plaintext message/preview fields and zero decryption failures. No mobile token
has an expiry beyond the 30-day policy window. Live Composer audit reports zero
known production advisories. The landing page was checked at 320, 390, 820,
and 1,440 pixels without missing images, horizontal overflow, or script errors.
