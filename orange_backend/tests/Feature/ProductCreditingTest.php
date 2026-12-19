<?php
namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Http\Controllers\{CommerceController,MatchController,GiftController,EarningsController};

class ProductCreditingTest extends ProductCreditingFixture
{
    private function buy(string $kind='pack',string $item='1',?string $key=null): array {
        return (new CommerceController)->purchase(Request::create('/','POST',['kind'=>$kind,'item_id'=>$item,'currency_code'=>'UGX','expected_amount_minor'=>10000,'idempotency_key'=>$key??(string)Str::uuid()]))->getData(true);
    }
    private function star(int $receiver=2,?string $key=null): array {
        return (new MatchController)->starProfile(Request::create('/','POST',['user_id'=>$receiver,'client_key'=>$key??(string)Str::uuid()]))->getData(true);
    }
    public function test_migration_preserves_unused_traceable_stars_without_creating_past_earnings(): void {
        DB::table('premium_usage')->insert(['user_id'=>1,'purchased_stars'=>2]);
        $order=(string)Str::uuid();DB::table('commerce_orders')->insert(['id'=>$order,'user_id'=>1,'idempotency_key'=>(string)Str::uuid(),'kind'=>'pack','item_id'=>'1','currency_code'=>'UGX','amount_minor'=>10000,'snapshot'=>json_encode(['quantity'=>3,'reward_type'=>'star']),'status'=>'settled']);
        (require database_path('migrations/2026_11_01_200000_funded_star_credits.php'))->up();
        $this->assertSame(2,(int)DB::table('star_funding_lots')->sum('stars_remaining'));
        $this->assertSame(2,(int)DB::table('premium_usage')->where('user_id',1)->value('purchased_stars'));
        $this->assertSame(0,DB::table('gift_cash_earnings')->count());
        (require database_path('migrations/2026_11_01_200000_funded_star_credits.php'))->up();
        $this->assertSame(1,DB::table('star_funding_lots')->count());
    }
    public function test_star_purchase_and_delivery_credit_once_and_preserve_pack_value(): void {
        $key=(string)Str::uuid();$this->assertTrue($this->buy('pack','1',$key)['status']);$this->assertTrue($this->buy('pack','1',$key)['status']);
        $this->assertSame(3,(int)DB::table('premium_usage')->where('user_id',1)->value('purchased_stars'));
        $this->assertSame(490000,(int)DB::table('cash_wallets')->where('user_id',1)->value('balance_minor'));
        $delivery=(string)Str::uuid();$first=$this->star(2,$delivery);$again=$this->star(2,$delivery);
        $this->assertTrue($first['status']);$this->assertTrue($again['status']);$this->assertSame($first['transaction_id'],$again['transaction_id']);
        $this->assertTrue($first['recipient_earning_pending']);
        $this->assertSame(2,(int)DB::table('premium_usage')->where('user_id',1)->value('purchased_stars'));
        $this->assertSame(1,DB::table('star_transactions')->count());$this->assertSame(1,DB::table('gift_cash_earnings')->count());
        $this->assertSame(3333,(int)DB::table('gift_cash_earnings')->value('gross_minor'));
        auth('app_users')->setUser(Users::find(2));$summary=(new EarningsController)->summary()->getData(true)['data'];
        $this->assertSame(1,$summary['paid_stars_received']);$this->assertSame(3333,$summary['balances'][0]['pending_minor']);
        auth('app_users')->setUser(Users::find(1));
        $this->assertSame(10000,(int)DB::table('star_funding_lots')->sum('value_remaining')+(int)DB::table('gift_cash_earnings')->sum('gross_minor'));
        // A pass after an unknown delivery must not make the old request debit again.
        DB::table('like_profiles')->delete();$this->assertTrue($this->star(2,$delivery)['status']);
        $this->assertSame(2,(int)DB::table('premium_usage')->where('user_id',1)->value('purchased_stars'));
        for($id=3;$id<=4;$id++){DB::table('users')->insert(['id'=>$id,'dob'=>'1990-01-01','is_block'=>0]);$this->assertTrue($this->star($id)['status']);}
        $this->assertSame(10000,(int)DB::table('gift_cash_earnings')->sum('gross_minor'));
        $this->assertSame(0,(int)DB::table('star_funding_lots')->sum('value_remaining'));
    }
    public function test_included_stars_do_not_consume_paid_funding_or_create_cash(): void {
        $this->buy();DB::table('premium_rules')->update(['weekly_stars'=>1]);
        $this->assertTrue($this->star()['status']);$this->assertSame(0,DB::table('gift_cash_earnings')->count());
        $this->assertSame(3,(int)DB::table('premium_usage')->where('user_id',1)->value('purchased_stars'));
        $this->assertSame(10000,(int)DB::table('star_funding_lots')->sum('value_remaining'));
    }
    public function test_paid_star_earnings_require_hold_approval_and_a_safe_source_before_withdrawal(): void {
        $this->buy();$this->star();$earn=new EarningsController;
        try{$earn->release(Request::create('/','POST',['kind'=>'gift','sale_id'=>1]));$this->fail('Early release.');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(409,$e->getStatusCode());}
        DB::table('gift_cash_earnings')->update(['created_at'=>now()->subDays(8)]);
        DB::table('earning_policy')->update(['gift_creator_bps'=>5000]);
        $earn->release(Request::create('/','POST',['kind'=>'gift','sale_id'=>1]));
        $this->assertSame(2666,(int)DB::table('gift_cash_earnings')->value('net_minor'));
        auth('app_users')->setUser(Users::find(2));
        $request=['currency_code'=>'UGX','expected_amount_minor'=>2666,'method'=>'mobile_money','destination'=>'Fixture payout destination','request_key'=>(string)Str::uuid()];
        $first=$earn->request(Request::create('/','POST',$request))->getData(true);$again=$earn->request(Request::create('/','POST',$request))->getData(true);
        $this->assertTrue($first['status']);$this->assertSame($first['id'],$again['id']);$this->assertSame(1,DB::table('earning_withdrawals')->count());
        $earn->review(Request::create('/','POST',['id'=>$first['id'],'action'=>'reject','note'=>'Return earnings for corrected details.']));
        $this->assertSame(2666,(int)\App\Services\Earnings::gifts(2,'UGX')->sum('net_minor'));
        DB::table('commerce_orders')->update(['status'=>'refunded']);
        $this->assertSame(0,(int)\App\Services\Earnings::gifts(2,'UGX')->sum('net_minor'));
    }
    public function test_test_accounts_and_blocked_recipients_cannot_create_cash_credits(): void {
        $this->buy();DB::table('users')->where('id',2)->update(['is_block'=>1]);
        $this->assertFalse($this->star()['status']);$this->assertSame(3,(int)DB::table('premium_usage')->where('user_id',1)->value('purchased_stars'));
        DB::table('users')->where('id',2)->update(['is_block'=>0]);DB::table('users')->where('id',1)->update(['qa_coin_mode'=>1]);
        $this->assertFalse($this->star()['status']);
        DB::table('users')->where('id',2)->update(['qa_coin_mode'=>1]);
        $this->assertTrue($this->star()['status']);$this->assertSame(0,DB::table('gift_cash_earnings')->count());
        $summary=\App\Services\FundedStars::summary(2);$this->assertSame(1,$summary['stars_received']);$this->assertSame(0,$summary['paid_stars_received']);
    }
    public function test_a_star_request_key_cannot_be_reused_for_another_recipient(): void {
        $this->buy();$key=(string)Str::uuid();$this->star(2,$key);
        DB::table('users')->insert(['id'=>3,'dob'=>'1990-01-01']);
        $this->assertFalse($this->star(3,$key)['status']);
        $this->assertSame(1,DB::table('star_transactions')->count());$this->assertSame(2,(int)DB::table('premium_usage')->where('user_id',1)->value('purchased_stars'));
    }
    public function test_membership_purchases_credit_the_buyer_once_and_extend_only_for_new_orders(): void {
        foreach(['provider','provider_txn_id','product_id','started_at','created_at','updated_at'] as $c)DB::statement('ALTER TABLE subscriptions ADD COLUMN '.$c.' TEXT');
        DB::statement('CREATE TABLE membership_plans (code TEXT, enabled INTEGER)');
        DB::statement('CREATE TABLE membership_prices (plan_code TEXT, currency_code TEXT, period_days INTEGER, amount_minor INTEGER)');
        DB::table('membership_plans')->insert(['code'=>'gold','enabled'=>1]);DB::table('membership_prices')->insert(['plan_code'=>'gold','currency_code'=>'UGX','period_days'=>30,'amount_minor'=>10000]);
        $key=(string)Str::uuid();$this->assertTrue($this->buy('plan','gold',$key)['status']);$this->assertTrue($this->buy('plan','gold',$key)['status']);
        $this->assertSame(1,DB::table('subscriptions')->count());$first=DB::table('subscriptions')->value('expires_at');
        $this->assertTrue($this->buy('plan','gold')['status']);$this->assertSame(2,DB::table('subscriptions')->count());
        $this->assertSame(30,(int)\Carbon\Carbon::parse($first)->diffInDays(\Carbon\Carbon::parse(DB::table('subscriptions')->max('expires_at'))));
        $this->assertSame(0,DB::table('gift_cash_earnings')->count());
    }
    public function test_a_failed_recipient_credit_rolls_back_the_sender_debit_and_delivery(): void {
        $this->buy();
        DB::statement("CREATE TRIGGER reject_star_credit BEFORE INSERT ON gift_cash_earnings BEGIN SELECT RAISE(ABORT, 'fixture credit failure'); END");
        try{$this->star();$this->fail('Expected credit failure.');}catch(\Illuminate\Database\QueryException $e){$this->assertStringContainsString('fixture credit failure',$e->getMessage());}
        $this->assertSame(3,(int)DB::table('premium_usage')->where('user_id',1)->value('purchased_stars'));
        $this->assertSame(3,(int)DB::table('star_funding_lots')->sum('stars_remaining'));
        $this->assertSame(0,DB::table('star_transactions')->count());$this->assertSame(0,DB::table('like_profiles')->count());
    }
    public function test_test_pack_funding_cannot_become_cash_when_test_mode_is_later_disabled(): void {
        DB::table('users')->where('id',1)->update(['qa_coin_mode'=>1]);$this->buy();
        DB::table('users')->where('id',1)->update(['qa_coin_mode'=>0]);
        $this->assertTrue($this->star()['status']);$this->assertSame(0,DB::table('gift_cash_earnings')->count());
    }
    public function test_coin_pack_gift_and_content_credits_are_not_duplicated_on_retry(): void {
        $this->assertTrue($this->buy('pack','2')['status']);
        $gift=['gift_id'=>1,'receiver_id'=>2,'context'=>'profile','client_key'=>(string)Str::uuid(),'expected_coin_price'=>50];
        $controller=new GiftController;$this->assertTrue($controller->sendGift(Request::create('/','POST',$gift))->getData(true)['status']);$controller->sendGift(Request::create('/','POST',$gift));
        DB::table('gifts')->where('id',1)->update(['price'=>75]);
        $this->assertTrue($controller->sendGift(Request::create('/','POST',$gift))->getData(true)['status']);
        $this->assertSame(50,(int)DB::table('users')->where('id',1)->value('wallet'));$this->assertSame(50,(int)DB::table('users')->where('id',2)->value('wallet'));
        $this->assertSame(1,DB::table('gift_cash_earnings')->count());$this->assertSame(5000,(int)DB::table('gift_cash_earnings')->value('gross_minor'));
        $key=(string)Str::uuid();$this->assertTrue($this->buy('content','1',$key)['status']);$this->assertTrue($this->buy('content','1',$key)['status']);
        $this->assertSame(1,DB::table('content_unlocks')->count());$this->assertSame(1,DB::table('creator_sales')->count());$this->assertSame(10000,(int)DB::table('creator_sales')->value('gross_minor'));
    }
    public function test_live_gifts_create_cash_credits_once_per_gift_and_allow_continued_gifting(): void {
        $this->assertTrue($this->buy('pack','2')['status']);
        $gift=['gift_id'=>1,'receiver_id'=>2,'context'=>'live','client_key'=>(string)Str::uuid(),'expected_coin_price'=>50];
        $controller=new GiftController;
        $first=$controller->sendGift(Request::create('/','POST',$gift))->getData(true);
        $again=$controller->sendGift(Request::create('/','POST',$gift))->getData(true);
        $this->assertTrue($first['status']);$this->assertSame($first['transaction_id'],$again['transaction_id']);
        $this->assertSame(50,(int)DB::table('users')->where('id',1)->value('wallet'));
        $this->assertSame(50,(int)DB::table('users')->where('id',2)->value('wallet'));
        $this->assertSame(1,DB::table('gift_cash_earnings')->count());
        $this->assertSame(5000,(int)DB::table('gift_cash_earnings')->value('gross_minor'));
        $gift['client_key']=(string)Str::uuid();
        $this->assertTrue($controller->sendGift(Request::create('/','POST',$gift))->getData(true)['status']);
        $this->assertSame(10000,(int)DB::table('gift_cash_earnings')->sum('gross_minor'));
        $this->assertSame(0,(int)DB::table('users')->where('id',1)->value('wallet'));
    }

    public function test_approved_live_hosts_can_release_and_withdraw_funded_gift_earnings():void {
        $this->buy();$this->assertTrue($this->star()['status']);
        DB::table('earner_services')->where('user_id',2)->where('category','!=','creator')->delete();
        DB::table('earner_services')->where('user_id',2)->update(['category'=>'live_host']);
        DB::table('gift_cash_earnings')->update(['created_at'=>now()->subDays(8)]);
        (new \App\Http\Controllers\EarningsController)->release(Request::create('/','POST',['kind'=>'gift','sale_id'=>1]));
        $this->assertGreaterThan(0,(int)\App\Services\Earnings::gifts(2,'UGX')->sum('net_minor'));
        DB::table('earner_services')->where('user_id',2)->update(['status'=>'suspended']);
        $this->assertSame(0,(int)\App\Services\Earnings::gifts(2,'UGX')->sum('net_minor'));
    }

    public function test_a_lost_live_gift_receipt_is_recoverable_after_the_room_is_gone():void {
        $this->buy('pack','2');$room=(string)Str::uuid();$key=(string)Str::uuid();
        DB::table('earner_services')->insert(['user_id'=>2,'category'=>'live_host','status'=>'approved','plan'=>'Live host','reason'=>'Approved test']);
        DB::table('live_rooms')->insert(['id'=>$room,'host_id'=>2,'title'=>'Gift test','host_seen_at'=>now(),'ends_at'=>now()->addHour()]);
        DB::table('live_room_members')->insert(['room_id'=>$room,'user_id'=>1,'invited'=>false,'admitted_at'=>now()]);
        $gift=['gift_id'=>1,'receiver_id'=>2,'context'=>'live:'.$room,'client_key'=>$key,'expected_coin_price'=>50];
        $receipt=(new GiftController)->sendGift(Request::create('/','POST',$gift))->getData(true);
        DB::table('live_rooms')->where('id',$room)->delete();
        $retry=(new \App\Http\Controllers\LiveRoomController)->gift(Request::create('/','POST',['room_id'=>$room,'gift_id'=>1,'client_key'=>$key]))->getData(true);
        $this->assertTrue($retry['status']);$this->assertSame($receipt['transaction_id'],$retry['transaction_id']);
        $this->assertSame(1,DB::table('gift_transactions')->count());$this->assertSame(50,(int)DB::table('users')->where('id',1)->value('wallet'));
    }

    public function test_coin_pack_credits_a_legacy_null_wallet_once():void {
        DB::table('users')->where('id',1)->update(['wallet'=>null]);$key=(string)Str::uuid();
        $this->assertTrue($this->buy('pack','2',$key)['status']);$this->assertSame(100,(int)DB::table('users')->where('id',1)->value('wallet'));
        $this->assertTrue($this->buy('pack','2',$key)['status']);$this->assertSame(100,(int)DB::table('users')->where('id',1)->value('wallet'));
        $this->assertSame(1,DB::table('coin_funding_lots')->count());
    }

    public function test_pending_earnings_exclude_test_funding_refunds_and_frozen_accounts():void {
        $this->buy('pack','2');
        (new GiftController)->sendGift(Request::create('/','POST',['gift_id'=>1,'receiver_id'=>2,'context'=>'profile','client_key'=>(string)Str::uuid(),'expected_coin_price'=>50]));
        $this->buy('content','1');
        $pending=fn()=>\App\Services\Earnings::pending(2,'UGX');
        $this->assertSame(15000,$pending());
        DB::table('commerce_orders')->update(['snapshot'=>json_encode(['cash_eligible'=>false])]);
        $this->assertSame(0,$pending());
        DB::table('commerce_orders')->update(['snapshot'=>'{}','status'=>'refunded']);
        $this->assertSame(0,$pending());
        DB::table('commerce_orders')->update(['status'=>'settled']);
        DB::table('cash_wallets')->where('user_id',1)->update(['frozen'=>1]);
        $this->assertSame(0,$pending());
        DB::table('cash_wallets')->update(['frozen'=>0]);
        DB::table('users')->where('id',1)->update(['qa_coin_mode'=>1]);
        $this->assertSame(0,$pending());
        DB::table('users')->where('id',1)->update(['qa_coin_mode'=>0]);
        DB::table('users')->where('id',2)->update(['qa_coin_mode'=>1]);
        $this->assertSame(0,$pending());
        DB::table('users')->where('id',2)->update(['qa_coin_mode'=>0]);
        $this->assertSame(15000,$pending());
    }

    public function test_creator_gets_eighty_percent_once_and_admin_records_external_withdrawal():void {
        $this->buy('pack','2');
        (new GiftController)->sendGift(Request::create('/','POST',['gift_id'=>1,'receiver_id'=>2,'context'=>'profile','client_key'=>(string)Str::uuid(),'expected_coin_price'=>50]));
        $this->buy('content','1');
        foreach(['creator_sales','gift_cash_earnings'] as $table)DB::table($table)->update(['created_at'=>now()->subDays(8)]);
        $earn=new EarningsController;
        $earn->release(Request::create('/','POST',['kind'=>'gift','sale_id'=>1]));
        $earn->release(Request::create('/','POST',['kind'=>'content','sale_id'=>1]));
        $this->assertSame(4000,(int)DB::table('gift_cash_earnings')->value('net_minor'));
        $this->assertSame(8000,(int)DB::table('creator_sales')->value('net_minor'));
        auth('app_users')->setUser(Users::find(2));
        $request=['currency_code'=>'UGX','expected_amount_minor'=>12000,'method'=>'mobile_money','destination'=>'Fixture recipient account','request_key'=>(string)Str::uuid()];
        $ledgerCount=DB::table('cash_ledger')->count();
        $first=$earn->request(Request::create('/','POST',$request))->getData(true);
        $retry=$earn->request(Request::create('/','POST',$request))->getData(true);
        $this->assertTrue($first['status']);$this->assertSame($first['id'],$retry['id']);
        $this->assertSame('requested',DB::table('earning_withdrawals')->value('status'));
        $this->assertSame(12000,(int)DB::table('earning_withdrawals')->value('amount_minor'));
        $earn->review(Request::create('/','POST',['id'=>$first['id'],'action'=>'approve','note'=>'Reviewed for external settlement.']));
        $this->assertSame('approved',DB::table('earning_withdrawals')->value('status'));
        $this->assertNull(DB::table('earning_withdrawals')->value('paid_at'));
        try{$earn->review(Request::create('/','POST',['id'=>$first['id'],'action'=>'paid','note'=>'Missing reference must fail.']));$this->fail('Payment reference required.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(422,$e->getStatusCode());}
        $paid=['id'=>$first['id'],'action'=>'paid','note'=>'Settled outside the app by an admin.','payment_reference'=>'QA-EXTERNAL-SETTLEMENT-ONLY'];
        $earn->review(Request::create('/','POST',$paid));$earn->review(Request::create('/','POST',$paid));
        $this->assertSame('paid',DB::table('earning_withdrawals')->value('status'));
        $this->assertSame(12000,(int)DB::table('earning_withdrawals')->value('amount_minor'));
        $this->assertSame(1,DB::table('earning_withdrawals')->count());
        $this->assertSame($ledgerCount,DB::table('cash_ledger')->count());
        $this->assertSame(3,DB::table('withdrawal_events')->count());
        $this->assertSame(0,(int)\App\Services\Earnings::gifts(2,'UGX')->sum('net_minor'));
        $this->assertSame(0,(int)\App\Services\Earnings::eligible(2,'UGX')->sum('net_minor'));
    }

    public function test_coin_catalog_seed_is_idempotent_and_test_packs_cannot_be_bought_by_real_accounts():void {
        (require database_path('migrations/2026_11_03_020000_qa_coin_catalog.php'))->up();
        DB::statement('ALTER TABLE super_like_packs ADD COLUMN created_at TEXT');DB::statement('ALTER TABLE super_like_packs ADD COLUMN updated_at TEXT');
        DB::table('super_like_packs')->where('reward_type','coins')->update(['enabled'=>0]);
        $seed=require database_path('migrations/2026_11_03_030000_wallet_coin_packs.php');$seed->up();$seed->up();
        $this->assertSame(3,DB::table('super_like_packs')->where('reward_type','coins')->where('enabled',1)->where('qa_only',0)->count());
        DB::table('super_like_packs')->where('id',2)->update(['enabled'=>1,'qa_only'=>1]);
        $this->assertFalse($this->buy('pack','2')['status']);$this->assertSame(0,(int)DB::table('users')->where('id',1)->value('wallet'));
    }

    public function test_private_content_requires_a_matching_settled_purchase_and_revokes_on_refund():void {
        $content=DB::table('premium_content')->first();$viewer=Users::find(1);
        $this->assertFalse(\App\Services\PaidContentAccess::allows($content,$viewer));
        $this->buy('content','1');
        $this->assertTrue(\App\Services\PaidContentAccess::allows($content,$viewer));
        DB::table('commerce_orders')->update(['status'=>'refunded']);
        $this->assertFalse(\App\Services\PaidContentAccess::allows($content,$viewer));
        DB::table('commerce_orders')->update(['status'=>'settled','user_id'=>2]);
        $this->assertFalse(\App\Services\PaidContentAccess::allows($content,$viewer));
        DB::table('commerce_orders')->update(['user_id'=>1,'item_id'=>'999']);
        $this->assertFalse(\App\Services\PaidContentAccess::allows($content,$viewer));
        DB::table('commerce_orders')->update(['item_id'=>'1']);
        DB::table('cash_wallets')->where('user_id',1)->update(['frozen'=>1]);
        $this->assertFalse(\App\Services\PaidContentAccess::allows($content,$viewer));
    }

    public function test_unavailable_content_cannot_charge_and_a_refunded_unlock_can_be_bought_again_once():void {
        DB::table('users')->where('id',1)->update(['hidden_user_ids'=>'2']);
        $this->assertFalse($this->buy('content','1')['status']);
        $this->assertSame(500000,(int)DB::table('cash_wallets')->where('user_id',1)->value('balance_minor'));
        DB::table('users')->where('id',1)->update(['hidden_user_ids'=>null]);
        DB::table('users')->where('id',2)->update(['qa_coin_mode'=>1]);
        $this->assertFalse($this->buy('content','1')['status']);
        $this->assertSame(0,DB::table('commerce_orders')->count());
        DB::table('users')->where('id',2)->update(['qa_coin_mode'=>0]);
        $this->assertTrue($this->buy('content','1')['status']);
        $old=DB::table('content_unlocks')->value('order_id');DB::table('commerce_orders')->where('id',$old)->update(['status'=>'refunded']);
        $key=(string)Str::uuid();$this->assertTrue($this->buy('content','1',$key)['status']);$this->assertTrue($this->buy('content','1',$key)['status']);
        $this->assertSame(480000,(int)DB::table('cash_wallets')->where('user_id',1)->value('balance_minor'));
        $this->assertSame(1,DB::table('content_unlocks')->count());$this->assertNotSame($old,DB::table('content_unlocks')->value('order_id'));
        $this->assertTrue(\App\Services\PaidContentAccess::allows(DB::table('premium_content')->first(),Users::find(1)));
        $this->assertSame(10000,\App\Services\Earnings::pending(2,'UGX'));
    }

}
