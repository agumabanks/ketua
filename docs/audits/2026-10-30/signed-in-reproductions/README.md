# Isolated audit reproductions

These probes assert the observed defective behavior to establish evidence. They are not passing regression specifications for corrected behavior and are intentionally outside the normal test suites.

`mobile_probes.dart` reproduces an obsolete search response contaminating the latest results and a rejected discovery response becoming an empty deck. To repeat, copy it temporarily to `Orange/test/_signed_in_audit_probe_test.dart`, run `flutter test test/_signed_in_audit_probe_test.dart` from `Orange`, then remove that temporary copy. Results: two reproductions passed.

`ConfirmedUnpaidAuditTest.php` extends the existing isolated Explore fixture and demonstrates that a 30-day-old confirmed, unpaid reservation still consumes future availability. Run `php /tmp/ketua-phpunit.phar --filter test_audit_old_unpaid_confirmed_booking_keeps_future_capacity /absolute/path/to/ConfirmedUnpaidAuditTest.php` from `orange_backend`. Result: one test, two assertions. It uses the test database, not production bookings.

Device screenshots and UI hierarchies remain in `/tmp/ketua-device-audit/` because they contain the signed-in profile and should not be served publicly or included in the audit's public text. No bearer tokens or payment credentials were extracted for these probes.
