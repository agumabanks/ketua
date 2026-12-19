<?php
namespace Tests\Feature;
use App\Models\Users;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
abstract class ExploreOperationsFixture extends ProfileFixture {
 protected function setUp():void{
  parent::setUp();
  DB::statement('ALTER TABLE users ADD COLUMN qa_coin_mode INTEGER DEFAULT 0');
  DB::statement('ALTER TABLE users ADD COLUMN can_go_live INTEGER DEFAULT 0');
  DB::statement('ALTER TABLE users ADD COLUMN is_notification INTEGER DEFAULT 0');
  foreach(['message','created_at','updated_at'] as $column)DB::statement("ALTER TABLE user_notification ADD COLUMN $column TEXT");
  DB::table('users')->update(['dob'=>'1990-01-01']);
  DB::statement('CREATE TABLE earner_accounts (user_id INTEGER PRIMARY KEY, status TEXT DEFAULT "pending", note TEXT, review_note TEXT, created_at TEXT, updated_at TEXT)');
  DB::statement('CREATE TABLE experiences (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, category TEXT, description TEXT, venue TEXT, starts_at TEXT, ends_at TEXT, currency_code TEXT, amount_minor INTEGER, capacity INTEGER, published INTEGER DEFAULT 0, is_demo INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)');
  DB::statement('CREATE TABLE experience_tickets (id INTEGER PRIMARY KEY AUTOINCREMENT, experience_id INTEGER, user_id INTEGER, ticket_code TEXT UNIQUE, status TEXT, created_at TEXT, updated_at TEXT, UNIQUE(experience_id,user_id))');
  DB::statement('CREATE TABLE creator_sales (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id TEXT UNIQUE, creator_id INTEGER, currency_code TEXT, gross_minor INTEGER, net_minor INTEGER, creator_bps INTEGER, withdrawal_id TEXT, status TEXT DEFAULT "pending_payout", created_at TEXT, updated_at TEXT)');
  DB::statement('CREATE TABLE earning_policy (id INTEGER PRIMARY KEY, content_creator_bps INTEGER, gift_creator_bps INTEGER, withdrawals_enabled INTEGER)');
  DB::table('earning_policy')->insert(['id'=>1,'content_creator_bps'=>8000,'gift_creator_bps'=>8000,'withdrawals_enabled'=>1]);
  DB::statement('CREATE TABLE short_videos (id INTEGER PRIMARY KEY, user_id INTEGER, updated_at TEXT)');
  (require database_path('migrations/2026_10_10_190000_places_reservations.php'))->up();
  (require database_path('migrations/2026_10_30_190000_explore_operations.php'))->up();
  DB::statement('CREATE TABLE currencies (code TEXT PRIMARY KEY, decimals INTEGER, enabled INTEGER)');
  DB::table('currencies')->insert(['code'=>'UGX','decimals'=>0,'enabled'=>1]);
  DB::statement('CREATE TABLE commerce_orders (id TEXT PRIMARY KEY, user_id INTEGER, idempotency_key TEXT, kind TEXT, item_id TEXT, period_days INTEGER, currency_code TEXT, amount_minor INTEGER, snapshot TEXT, status TEXT DEFAULT "pending", tracking_id TEXT, checkout_url TEXT, created_at TEXT, updated_at TEXT, UNIQUE(user_id,idempotency_key))');
  (require database_path('migrations/2026_12_19_010000_payment_routing.php'))->up();
  (require database_path('migrations/2026_12_20_030000_add_service_fee_to_orders.php'))->up();
  DB::statement('CREATE TABLE cash_ledger (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id TEXT UNIQUE, user_id INTEGER, currency_code TEXT, amount_minor INTEGER, kind TEXT, created_at TEXT, updated_at TEXT)');
  DB::statement('DROP TABLE cash_wallets');
  DB::statement('CREATE TABLE cash_wallets (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, currency_code TEXT, balance_minor INTEGER DEFAULT 0, frozen INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT, UNIQUE(user_id,currency_code))');
  (require database_path('migrations/2026_10_30_200000_scope_host_earnings_categories.php'))->up();
  DB::table('cash_wallets')->insert(['user_id'=>1,'currency_code'=>'UGX','balance_minor'=>500000]);
  DB::statement('CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, tokenable_id INTEGER, tokenable_type TEXT, name TEXT, token TEXT, abilities TEXT, expires_at TEXT, last_used_at TEXT, created_at TEXT, updated_at TEXT)');
  DB::statement('CREATE TABLE earning_withdrawals (id TEXT PRIMARY KEY, user_id INTEGER, request_key TEXT, destination TEXT, currency_code TEXT, amount_minor INTEGER, method TEXT, status TEXT DEFAULT "requested", review_note TEXT, payment_reference TEXT UNIQUE, created_at TEXT, updated_at TEXT, paid_at TEXT)');
  DB::statement('CREATE TABLE withdrawal_events (id INTEGER PRIMARY KEY AUTOINCREMENT, withdrawal_id TEXT, action TEXT, actor TEXT, note TEXT, created_at TEXT)');
  DB::statement('CREATE TABLE gift_cash_earnings (id INTEGER PRIMARY KEY, creator_id INTEGER, source_order TEXT, currency_code TEXT, net_minor INTEGER, gross_minor INTEGER, status TEXT, withdrawal_id TEXT, created_at TEXT, updated_at TEXT)');
  foreach(['airstay','events','spa'] as $category)DB::table('earner_services')->insert(['user_id'=>2,'category'=>$category,'status'=>'approved','plan'=>'Approved provider','reason'=>'Existing approved provider','created_at'=>now(),'updated_at'=>now()]);
  DB::table('earning_policy')->where('id',1)->update(['host_creator_bps'=>8000]);
  DB::table('place_listings')->insert(['id'=>1,'owner_id'=>2,'title'=>'Test stay','category'=>'stay','description'=>'A quiet stay','country'=>'Uganda','district'=>'Kampala','town'=>'Kampala','address'=>'Test address','latitude'=>0.3,'longitude'=>32.5,'currency_code'=>'UGX','price_min'=>100000,'price_max'=>150000,'price_unit'=>'night','includes'=>'Breakfast','status'=>'approved','published'=>1,'created_at'=>now(),'updated_at'=>now()]);
  DB::table('place_slots')->insert(['id'=>1,'listing_id'=>1,'starts_at'=>now()->addDays(20),'ends_at'=>now()->addDays(21),'amount_minor'=>100000,'capacity'=>1,'enabled'=>1,'created_at'=>now(),'updated_at'=>now()]);
  DB::table('place_reservations')->insert(['id'=>1,'reference'=>(string)Str::uuid(),'user_id'=>1,'listing_id'=>1,'request_key'=>(string)Str::uuid(),'quantity'=>1,'total_minor'=>100000,'currency_code'=>'UGX','status'=>'confirmed','created_at'=>now(),'updated_at'=>now()]);
  DB::table('place_reservation_slots')->insert(['reservation_id'=>1,'slot_id'=>1,'quantity'=>1]);
  DB::table('experiences')->insert(['id'=>1,'owner_id'=>2,'review_status'=>'approved','title'=>'Test event','category'=>'event','description'=>'A real event','venue'=>'Kampala','starts_at'=>now()->addDays(10),'ends_at'=>now()->addDays(11),'currency_code'=>'UGX','amount_minor'=>50000,'capacity'=>1,'published'=>1,'is_demo'=>0,'created_at'=>now(),'updated_at'=>now()]);
  (require database_path('migrations/2026_11_03_080000_live_business_features.php'))->up();
 }
}
