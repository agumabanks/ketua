<?php
namespace Tests\Feature;
use App\Services\{LiveAccess,LiveMedia};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class SelfHostedLiveTest extends ExploreOperationsFixture {
 private string $room;
 protected function setUp():void {
  parent::setUp();(require database_path('migrations/2026_11_03_010000_self_hosted_live.php'))->up();(require database_path('migrations/2026_11_03_040000_live_daily_admissions.php'))->up();(require database_path('migrations/2026_11_03_050000_live_interactions.php'))->up();(require database_path('migrations/2026_11_03_080000_live_business_features.php'))->up();
  app()->bind(\App\Services\LiveMedia::class,fn()=>new class extends \App\Services\LiveMedia {public function broadcast(string $room,array $data):void{}});
  DB::table('earner_services')->insert(['user_id'=>2,'category'=>'live_host','plan'=>'Live hosting plan','reason'=>'Approved test host','status'=>'approved','created_at'=>now(),'updated_at'=>now()]);
  $this->room=(string)Str::uuid();DB::table('live_rooms')->insert(['id'=>$this->room,'host_id'=>2,'title'=>'Live test','private'=>0,'status'=>'open','host_seen_at'=>now(),'ends_at'=>now()->addHour(),'created_at'=>now(),'updated_at'=>now()]);
 }
 public function test_reconnecting_distinguishes_an_ended_room_from_a_temporary_host_gap():void {
  $controller=new \App\Http\Controllers\LiveRoomController;
  $request=fn()=>\Illuminate\Http\Request::create('/','POST',['room_id'=>$this->room]);
  DB::table('live_rooms')->update(['status'=>'ended']);
  $this->assertSame('live_ended',$controller->join($request(),$this->mediaStub())->getData(true)['code']);
  DB::table('live_rooms')->update(['status'=>'banned']);
  $this->assertSame('live_removed',$controller->join($request(),$this->mediaStub())->getData(true)['code']);
  DB::table('live_rooms')->update(['status'=>'open','host_seen_at'=>now()->subMinutes(2)]);
  $this->assertSame('live_access_denied',$controller->join($request(),$this->mediaStub())->getData(true)['code']);
 }

 public function test_removed_viewer_receives_a_terminal_reconnect_state_while_host_is_live():void {
  DB::table('live_room_members')->insert(['room_id'=>$this->room,'user_id'=>1,'removed'=>true]);
  $request=\Illuminate\Http\Request::create('/','POST',['room_id'=>$this->room]);
  $result=(new \App\Http\Controllers\LiveRoomController)->join($request,$this->mediaStub())->getData(true);
  $this->assertSame('live_removed',$result['code']);
 }

 public function test_audience_grants_are_short_lived_and_cannot_publish():void {
  $token=LiveMedia::sign('test-key','test-secret','user-1',['roomJoin'=>true,'room'=>$this->room,'canPublish'=>false,'canSubscribe'=>true]);
  [$a,$b,$c]=explode('.',$token);$payload=json_decode(base64_decode(strtr($b,'-_','+/')),true);
  $this->assertFalse($payload['video']['canPublish']);$this->assertSame($this->room,$payload['video']['room']);$this->assertSame(120,$payload['exp']-$payload['iat']);
  $this->assertSame(rtrim(strtr(base64_encode(hash_hmac('sha256',$a.'.'.$b,'test-secret',true)),'+/','-_'),'='),$c);
 }
 public function test_vip_entry_requires_payment_even_for_invited_or_gold_members():void {
  DB::table('live_rooms')->update(['private'=>1,'experience_id'=>1]);
  DB::table('live_room_members')->insert(['room_id'=>$this->room,'user_id'=>1,'invited'=>1]);
  DB::table('subscriptions')->insert(['user_id'=>1,'plan'=>'gold','status'=>'active','expires_at'=>now()->addDay()]);
  try{LiveAccess::room($this->room,1);$this->fail('Unpaid VIP join');}catch(\DomainException $e){$this->assertStringContainsString('ticket',$e->getMessage());}
  // Invitations are promotional. A valid buyer needs no invitation to enter VIP.
  DB::table('live_room_members')->delete();$oid=(string)Str::uuid();
  DB::table('commerce_orders')->insert(['id'=>$oid,'user_id'=>1,'kind'=>'ticket','item_id'=>'1','status'=>'settled','currency_code'=>'UGX','amount_minor'=>50000,'snapshot'=>'{}','idempotency_key'=>(string)Str::uuid()]);
  DB::table('experience_tickets')->insert(['experience_id'=>1,'user_id'=>1,'ticket_code'=>(string)Str::uuid(),'status'=>'confirmed','payment_order_id'=>$oid]);
  $this->assertSame($this->room,LiveAccess::room($this->room,1)->id);
 }
 public function test_paid_admission_requires_a_settled_ticket_and_denies_refunds():void {
  DB::table('live_rooms')->update(['experience_id'=>1]);
  try{LiveAccess::room($this->room,1);$this->fail('Unpaid join');}catch(\DomainException $e){$this->assertStringContainsString('ticket',$e->getMessage());}
  $oid=(string)Str::uuid();DB::table('commerce_orders')->insert(['id'=>$oid,'user_id'=>1,'kind'=>'ticket','item_id'=>'1','status'=>'settled','currency_code'=>'UGX','amount_minor'=>50000,'snapshot'=>'{}','idempotency_key'=>(string)Str::uuid()]);
  DB::table('experience_tickets')->insert(['experience_id'=>1,'user_id'=>1,'ticket_code'=>(string)Str::uuid(),'status'=>'confirmed','payment_order_id'=>$oid]);
  $this->assertSame($this->room,LiveAccess::room($this->room,1)->id);
  DB::table('commerce_orders')->update(['status'=>'refunded']);$this->expectException(\DomainException::class);LiveAccess::room($this->room,1);
 }
 public function test_ended_expired_and_blocked_connections_cannot_join():void {
  DB::table('live_rooms')->update(['status'=>'ended']);try{LiveAccess::room($this->room,1);$this->fail('Ended join');}catch(\DomainException $e){$this->assertStringContainsString('ended',$e->getMessage());}
  DB::table('live_rooms')->update(['status'=>'open','host_seen_at'=>now(),'ends_at'=>now()->subMinute()]);try{LiveAccess::room($this->room,1);$this->fail('Expired join');}catch(\DomainException $e){$this->assertStringContainsString('ended',$e->getMessage());}
  DB::table('live_rooms')->update(['ends_at'=>now()->addHour()]);DB::table('users')->where('id',2)->update(['blocked_users'=>'1']);$this->expectException(\DomainException::class);LiveAccess::room($this->room,1);
 }
 public function test_host_can_rejoin_own_paid_private_room_without_buying_a_ticket():void {
  DB::table('live_rooms')->update(['private'=>1,'experience_id'=>1]);$this->assertSame($this->room,LiveAccess::room($this->room,2)->id);
 }
 public function test_stale_host_heartbeat_prevents_admission_and_new_ticket_sales():void {
  DB::table('live_rooms')->update(['host_seen_at'=>now()->subMinutes(2),'experience_id'=>1]);
  $this->expectException(\DomainException::class);LiveAccess::ticket(1,1);
 }

 public function test_paid_live_admission_can_be_purchased_during_broadcast_once_and_credits_the_host():void {
  DB::table('live_rooms')->update(['experience_id'=>1]);DB::table('experiences')->where('id',1)->update(['category'=>'live','starts_at'=>now()->subMinute()]);
  $key=(string)Str::uuid();$payload=['kind'=>'ticket','item_id'=>'1','currency_code'=>'UGX','idempotency_key'=>$key,'expected_amount_minor'=>50000];
  $controller=new \App\Http\Controllers\CommerceController;
  $first=$controller->purchase(\Illuminate\Http\Request::create('/','POST',$payload))->getData(true);
  $again=$controller->purchase(\Illuminate\Http\Request::create('/','POST',$payload))->getData(true);
  $this->assertTrue($first['status']);$this->assertTrue($again['status']);
  $this->assertSame(450000,(int)DB::table('cash_wallets')->where('user_id',1)->value('balance_minor'));
  $this->assertSame(1,DB::table('creator_sales')->count());$this->assertSame('live_host',DB::table('creator_sales')->value('service_category'));
  $this->assertSame($this->room,LiveAccess::room($this->room,1)->id);
  $media=new class extends LiveMedia {
   public function call(string $method,array $body):array{return ['sid'=>'test'];}
   public function token(string $identity,array $grant,string $name=''):string{return self::sign('test','secret',$identity,$grant,$name);}
  };
  $joined=(new \App\Http\Controllers\LiveRoomController)->join(\Illuminate\Http\Request::create('/','POST',['room_id'=>$this->room]),$media)->getData(true);
  $this->assertTrue($joined['status']);$this->assertFalse($joined['host']);
  $claims=json_decode(base64_decode(strtr(explode('.',$joined['token'])[1],'-_','+/')),true);$this->assertFalse($claims['video']['canPublish']);
 }
 public function test_non_hosts_cannot_end_other_rooms():void {
  $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
  (new \App\Http\Controllers\LiveRoomController)->end(\Illuminate\Http\Request::create('/','POST',['room_id'=>$this->room]),new LiveMedia);
 }

 public function test_retrying_room_creation_resumes_the_existing_room_instead_of_creating_another():void {
  auth('app_users')->setUser(\App\Models\Users::find(2));
  $media=new class extends LiveMedia {public function configured():bool{return true;}};
  $r=(new \App\Http\Controllers\LiveRoomController)->create(\Illuminate\Http\Request::create('/','POST',['title'=>'Retry','private'=>false,'amount_minor'=>0]),$media)->getData(true);
  $this->assertTrue($r['status']);$this->assertSame($this->room,$r['data']['id']);$this->assertSame(1,DB::table('live_rooms')->count());
 }

 public function test_test_credit_stays_non_cash_after_the_test_flag_is_cleared():void {
  DB::table('cash_ledger')->insert(['order_id'=>'qa-test-credit','user_id'=>1,'kind'=>'qa_credit','currency_code'=>'UGX','amount_minor'=>100000]);
  DB::table('live_rooms')->update(['experience_id'=>1]);DB::table('experiences')->where('id',1)->update(['category'=>'live','starts_at'=>now()->subMinute()]);
  $r=(new \App\Http\Controllers\CommerceController)->purchase(\Illuminate\Http\Request::create('/','POST',['kind'=>'ticket','item_id'=>'1','currency_code'=>'UGX','idempotency_key'=>(string)Str::uuid()]))->getData(true);
  $this->assertTrue($r['status']);$o=DB::table('commerce_orders')->where('id',$r['order_id'])->first();$this->assertFalse(json_decode($o->snapshot,true)['cash_eligible']);$this->assertFalse(\App\Services\FundedCoins::sourceSafe($o->id));
 }

 private function mediaStub():LiveMedia {
  return new class extends LiveMedia {
   public function call(string $method,array $body):array{return [];}
   public function token(string $identity,array $grant,string $name=''):string{return self::sign('test','secret',$identity,$grant,$name);}
  };
 }
 private function anotherRoom():string {
  $id=(string)Str::uuid();DB::table('live_rooms')->insert(['id'=>$id,'host_id'=>2,'title'=>'Another room','private'=>0,'status'=>'open','host_seen_at'=>now(),'ends_at'=>now()->addHours(2),'created_at'=>now(),'updated_at'=>now()]);return $id;
 }
 private function joinRoom(string $id):array {
  return (new \App\Http\Controllers\LiveRoomController)->join(\Illuminate\Http\Request::create('/','POST',['room_id'=>$id]),$this->mediaStub())->getData(true);
 }
 public function test_daily_limit_counts_unique_free_rooms_rejoins_and_paid_tickets_remain_valid():void {
  $this->assertTrue($this->joinRoom($this->room)['status']);$this->assertTrue($this->joinRoom($this->room)['status']);
  $this->assertSame(1,DB::table('live_daily_admissions')->count());
  $this->assertTrue($this->joinRoom($this->anotherRoom())['status']);$this->assertTrue($this->joinRoom($this->anotherRoom())['status']);
  $fourth=$this->anotherRoom();$denied=$this->joinRoom($fourth);$this->assertFalse($denied['status']);$this->assertSame('live_daily_limit',$denied['code']);
  $this->assertArrayNotHasKey('token',$denied);$this->assertSame(3,DB::table('live_daily_admissions')->count());
  $this->assertTrue($this->joinRoom($this->room)['status']);
  DB::table('live_rooms')->where('id',$fourth)->update(['experience_id'=>1]);DB::table('experiences')->where('id',1)->update(['category'=>'live','starts_at'=>now()->subMinute()]);
  $purchase=(new \App\Http\Controllers\CommerceController)->purchase(\Illuminate\Http\Request::create('/','POST',['kind'=>'ticket','item_id'=>'1','currency_code'=>'UGX','idempotency_key'=>(string)Str::uuid()]))->getData(true);
  $this->assertTrue($purchase['status']);$this->assertTrue($this->joinRoom($fourth)['status']);$this->assertSame(3,DB::table('live_daily_admissions')->count());
 }
 public function test_gold_bypasses_free_limit_but_expired_membership_does_not():void {
  for($i=0;$i<3;$i++)$this->joinRoom($this->anotherRoom());
  DB::table('subscriptions')->insert(['user_id'=>1,'plan'=>'gold','status'=>'active','expires_at'=>now()->addDay()]);
  $this->assertTrue($this->joinRoom($this->anotherRoom())['status']);$this->assertTrue(\App\Services\LiveDailyAccess::status(1)['unlimited']);
  DB::table('subscriptions')->update(['expires_at'=>now()->subMinute()]);$this->assertFalse($this->joinRoom($this->anotherRoom())['status']);
 }
 public function test_daily_free_admissions_reset_at_kampala_midnight():void {
  \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-11-03 20:58:00','UTC'));
  try{
   for($i=0;$i<3;$i++)$this->assertTrue($this->joinRoom($this->anotherRoom())['status']);
   $fourth=$this->anotherRoom();$this->assertFalse($this->joinRoom($fourth)['status']);
   \Illuminate\Support\Carbon::setTestNow(now()->addMinutes(3));DB::table('live_rooms')->update(['host_seen_at'=>now()]);$this->assertTrue($this->joinRoom($fourth)['status']);
   $this->assertSame(2,\App\Services\LiveDailyAccess::status(1)['remaining']);
  }finally{\Illuminate\Support\Carbon::setTestNow();}
 }
 public function test_invalid_free_vip_room_does_not_consume_daily_admission():void {
  DB::table('live_rooms')->update(['private'=>1]);$this->assertFalse($this->joinRoom($this->room)['status']);$this->assertSame(0,DB::table('live_daily_admissions')->count());
 }

}
