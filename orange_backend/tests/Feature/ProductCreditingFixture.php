<?php
namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Http\Controllers\{CommerceController,MatchController,GiftController,EarningsController};

abstract class ProductCreditingFixture extends ExploreOperationsFixture
{
    protected function setUp(): void {
        parent::setUp();
        DB::statement('ALTER TABLE users ADD COLUMN total_collected INTEGER DEFAULT 0');
        DB::table('users')->update(['wallet'=>0]);
        foreach(['star_price INTEGER','created_at TEXT','updated_at TEXT'] as $column) DB::statement('ALTER TABLE like_profiles ADD COLUMN '.$column);
        DB::statement('DROP TABLE premium_usage');
        DB::statement('CREATE TABLE premium_usage (user_id INTEGER PRIMARY KEY, session_started_at TEXT, last_action_at TEXT, session_likes INTEGER DEFAULT 0, rewind_day TEXT, rewinds INTEGER DEFAULT 0, star_week TEXT, weekly_stars INTEGER DEFAULT 0, purchased_stars INTEGER DEFAULT 0, hide_ads INTEGER DEFAULT 1, hide_age INTEGER DEFAULT 0, hide_distance INTEGER DEFAULT 0, incognito INTEGER DEFAULT 0, passport_country TEXT)');
        DB::statement('CREATE TABLE premium_rules (plan_code TEXT PRIMARY KEY, weekly_stars INTEGER DEFAULT 0, session_likes INTEGER, daily_rewinds INTEGER, hide_ads INTEGER DEFAULT 0, passport INTEGER DEFAULT 0)');
        DB::table('premium_rules')->insert(['plan_code'=>'free','weekly_stars'=>0,'session_likes'=>50,'daily_rewinds'=>0]);
        DB::statement('CREATE TABLE swipe_actions (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, target_id INTEGER, kind TEXT, rewound INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE super_like_packs (id INTEGER PRIMARY KEY, name TEXT, quantity INTEGER, currency_code TEXT, amount_minor INTEGER, reward_type TEXT, enabled INTEGER)');
        DB::table('super_like_packs')->insert([['id'=>1,'name'=>'Paid Stars','quantity'=>3,'currency_code'=>'UGX','amount_minor'=>10000,'reward_type'=>'star','enabled'=>1],['id'=>2,'name'=>'Gift coins','quantity'=>100,'currency_code'=>'UGX','amount_minor'=>10000,'reward_type'=>'coins','enabled'=>1]]);
        DB::statement('DROP TABLE gift_cash_earnings');
        DB::statement('CREATE TABLE gift_cash_earnings (id INTEGER PRIMARY KEY AUTOINCREMENT, gift_transaction_id INTEGER NOT NULL, creator_id INTEGER, source_order TEXT, currency_code TEXT, gross_minor INTEGER, net_minor INTEGER, creator_bps INTEGER, status TEXT DEFAULT \'pending_payout\', withdrawal_id TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE UNIQUE INDEX gift_cash_source_unique ON gift_cash_earnings(gift_transaction_id,source_order)');
        DB::statement('CREATE TABLE coin_funding_lots (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, source_order TEXT, currency_code TEXT, coins_remaining INTEGER, value_remaining INTEGER, created_at TEXT, updated_at TEXT, UNIQUE(user_id,source_order))');
        DB::statement('CREATE TABLE gifts (id INTEGER PRIMARY KEY, title TEXT, name TEXT, price INTEGER)');
        DB::table('gifts')->insert(['id'=>1,'title'=>'Test gift','name'=>'Test gift','price'=>50]);
        DB::statement('CREATE TABLE gift_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, sender_id INTEGER, receiver_id INTEGER, gift_id INTEGER, client_key TEXT, coin_price INTEGER, context TEXT, created_at TEXT, updated_at TEXT, UNIQUE(sender_id,client_key))');
        DB::statement('CREATE TABLE premium_content (id INTEGER PRIMARY KEY, creator_id INTEGER, currency_code TEXT, amount_minor INTEGER, published INTEGER)');
        DB::table('premium_content')->insert(['id'=>1,'creator_id'=>2,'currency_code'=>'UGX','amount_minor'=>10000,'published'=>1]);
        DB::statement('CREATE TABLE content_unlocks (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, content_id INTEGER, order_id TEXT, created_at TEXT, updated_at TEXT, UNIQUE(user_id,content_id))');
        DB::table('earner_services')->insert(['user_id'=>2,'category'=>'creator','status'=>'approved','plan'=>'Approved original content','reason'=>'Reviewed creator']);
        DB::table('earner_accounts')->insert(['user_id'=>2,'status'=>'approved','note'=>'Approved creator']);
        (require database_path('migrations/2026_11_01_200000_funded_star_credits.php'))->up();
        (require database_path('migrations/2026_11_03_010000_self_hosted_live.php'))->up();
        (require database_path('migrations/2026_11_03_050000_live_interactions.php'))->up();(require database_path('migrations/2026_11_03_080000_live_business_features.php'))->up();
        app()->bind(\App\Services\LiveMedia::class,fn()=>new class extends \App\Services\LiveMedia {public function broadcast(string $room,array $data):void{}});
        auth('app_users')->setUser(Users::find(1));
    }
}
