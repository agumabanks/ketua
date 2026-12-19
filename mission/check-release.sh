#!/bin/bash
# Read-only local checks. Run under the application account, from any directory.
set -uo pipefail
cd "$(dirname "$0")/../orange_backend" || exit 2
php_bin=${PHP_BIN:-/usr/bin/php8.2}
result=0
run_check() {
    printf '\n%s\n' "$1"
    shift
    "$@" || result=1
}
run_check "Operational health" "$php_bin" artisan operations:health --json
run_check "Cleanup review" "$php_bin" artisan accounts:cleanup --status
run_check "Top-up ledger comparison" "$php_bin" artisan payments:audit-topups
run_check "Reconciliation workload" "$php_bin" artisan payments:reconcile --dry-run
run_check "ObPay inbox (requires migration)" "$php_bin" artisan payments:obpay-inbox --status
check_migrations() {
    "$php_bin" artisan migrate:status --no-ansi | awk '/Pending/{print; found=1} END{exit found}'
}
run_check "Pending migrations" check_migrations
run_check "Runtime packages compared with composer.lock" "$php_bin" -r '
$lock=json_decode(file_get_contents("composer.lock"),true,512,JSON_THROW_ON_ERROR);
$active=json_decode(file_get_contents("vendor/composer/installed.json"),true,512,JSON_THROW_ON_ERROR);
$versions=array_column($active["packages"],"version","name");
$missing=0;
foreach($lock["packages"] as $item) {
    if (($versions[$item["name"]]??null)!==$item["version"]) $missing++;
}
echo "Production packages missing or different: ".$missing.PHP_EOL;
exit($missing?1:0);'
printf '\nOverall exit code %s\n' "$result"
exit "$result"
