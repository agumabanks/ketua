<?php
// Run only on an empty, disposable database owned by this test process.
use App\Models\Users;
use App\Services\{DiscoveryDeck, DiscoveryReplay};
use Illuminate\Support\Facades\{DB, Http, Schema};
use Illuminate\Support\Str;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_DATABASE') !== 'ketua_fixture' || getenv('KETUA_MYSQL_FIXTURE') !== '1') {
    throw new RuntimeException('An explicit disposable ketua_fixture database is required.');
}
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Http::preventStrayRequests();
function checkFixture(bool $condition, string $what): void {
    if (!$condition) throw new RuntimeException('Failed fixture check for '.$what);
}
checkFixture(app()->environment('testing') && DB::connection()->getDriverName() === 'mysql'
    && DB::selectOne('SELECT DATABASE() AS db')->db === 'ketua_fixture'
    && DB::select('SHOW TABLES') === [], 'empty test database');
DB::statement("CREATE TABLE users (id BIGINT UNSIGNED PRIMARY KEY, dob DATE, gender INT, gender_preferred INT,
    age_preferred_min INT, age_preferred_max INT, is_block BOOLEAN DEFAULT FALSE, is_fake BOOLEAN DEFAULT FALSE,
    anonymous BOOLEAN DEFAULT FALSE, blocked_users TEXT, hidden_user_ids TEXT, qa_coin_mode BOOLEAN DEFAULT FALSE,
    discovery_banned BOOLEAN DEFAULT FALSE, lattitude VARCHAR(30), longitude VARCHAR(30), distance_preference INT)");
DB::statement("CREATE TABLE images (id BIGINT PRIMARY KEY, user_id BIGINT, sort_order INT)");
DB::statement("CREATE TABLE premium_usage (user_id BIGINT, incognito BOOLEAN)");
DB::statement("CREATE TABLE premium_rules (plan_code VARCHAR(24), passport BOOLEAN)");
DB::statement("CREATE TABLE cash_wallets (user_id BIGINT, frozen BOOLEAN)");
DB::statement("CREATE TABLE subscriptions (user_id BIGINT, plan VARCHAR(12), status VARCHAR(16), expires_at TIMESTAMP NULL)");
DB::statement("CREATE TABLE like_profiles (my_user_id BIGINT, user_id BIGINT)");
DB::statement("CREATE TABLE reports (user_id BIGINT, type INT)");
DB::statement("CREATE TABLE appdata (id BIGINT PRIMARY KEY, include_fake_user_in_matching BOOLEAN)");
DB::statement("CREATE TABLE swipe_actions (id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, user_id BIGINT UNSIGNED,
    target_id BIGINT UNSIGNED, kind VARCHAR(12), rewound BOOLEAN DEFAULT FALSE)");
DB::statement("CREATE TABLE commerce_orders (id CHAR(36) PRIMARY KEY, kind VARCHAR(20), user_id BIGINT UNSIGNED,
    status VARCHAR(20), tracking_id VARCHAR(120) UNIQUE, checkout_url TEXT, created_at TIMESTAMP NULL)");
foreach (['2026_10_13_090000_create_admin_activity_logs_table','2026_10_30_140000_create_account_cleanup_tasks'] as $name) {
    (require database_path('migrations/'.$name.'.php'))->up();
}
DB::table('account_cleanup_tasks')->insert(['id'=>Str::uuid()->toString(),'user_id'=>9,'attempts'=>13000,'files'=>'[]']);
DB::table('premium_rules')->insert(['plan_code'=>'free','passport'=>false]);
foreach ([1,2] as $id) {
    DB::table('users')->insert(['id'=>$id,'dob'=>'1994-01-01','gender'=>1,'gender_preferred'=>3,
        'age_preferred_min'=>18,'age_preferred_max'=>100,'lattitude'=>'0.0','longitude'=>'0.0','distance_preference'=>25]);
}
DB::table('images')->insert(['id'=>1,'user_id'=>2,'sort_order'=>0]);
foreach (['like','pass','pass'] as $kind) DB::table('swipe_actions')->insert(['user_id'=>1,'target_id'=>2,'kind'=>$kind]);
foreach ([1,2,3] as $id) {
    DB::table('commerce_orders')->insert(['id'=>Str::uuid()->toString(),'kind'=>'topup','status'=>'pending',
        'user_id'=>$id,'tracking_id'=>$id === 2 ? null : "track-$id",'created_at'=>now()->subDays(40),
        'checkout_url'=>'https://pay.pesapal.com/test']);
}
foreach (glob(database_path('migrations/2026_12_19_*.php')) as $file) (require $file)->up();
checkFixture(Schema::hasTable('obpay_webhook_events'), 'durable inbox');
checkFixture(DB::table('account_cleanup_tasks')->value('failure_code') === 'legacy_attempt_limit', 'cleanup quarantine');
checkFixture(DB::table('payment_routing')->value('provider') === 'pesapal','default route');
checkFixture(DB::table('commerce_orders')->orderBy('user_id')->pluck('payment_review')->all()
    === ['historic_pending','provider_unknown','deleted_account'], 'order classification');
config(['discovery.replay_enabled'=>true]);
session(['admin_id'=>21,'user_name'=>'fixture']);
$viewer = Users::findOrFail(1);
$preview = DiscoveryReplay::preview($viewer);
checkFixture($preview['ordinary_count'] === 0 && $preview['eligible_count'] === 1, 'distinct preview');
$input = $preview + ['reason'=>'user_requested'];
$receipt = DiscoveryReplay::confirm(1, $input);
checkFixture(DiscoveryReplay::confirm(1, $input) === $receipt, 'repeat confirmation');
$deck = new DiscoveryDeck($viewer);
checkFixture(!$deck->profiles()->exists() && $deck->profiles(true)->count() === 1, 'voluntary replay');
DB::table('users')->where('id',2)->update(['blocked_users'=>'1']);
checkFixture(!(new DiscoveryDeck($viewer))->profiles(true)->exists(), 'reverse block');
checkFixture(DB::table('swipe_actions')->count() === 3 && DB::table('admin_activity_logs')->count() === 1, 'history and audit');
echo "PASS MySQL migrations, cleanup quarantine, legacy orders, replay, repeat confirmation, blocking and audit.\n";
