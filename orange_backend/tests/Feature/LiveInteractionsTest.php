<?php
namespace Tests\Feature;
use App\Models\Users;
use App\Http\Controllers\{GiftController,LiveInteractionController,LiveRoomController};
use App\Services\LiveMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class LiveInteractionsTest extends ProductCreditingFixture {
 private string $room;
 protected function setUp():void {
  parent::setUp();DB::table('users')->where('id',1)->update(['wallet'=>1000]);
  DB::table('earner_services')->insert(['user_id'=>2,'category'=>'live_host','status'=>'approved','plan'=>'Live host','reason'=>'Approved test']);
  $this->room=(string)Str::uuid();DB::table('live_rooms')->insert(['id'=>$this->room,'host_id'=>2,'title'=>'Live','host_seen_at'=>now(),'ends_at'=>now()->addHour()]);
  $this->admit(1);DB::table('users')->insert(['id'=>3,'fullname'=>'Other viewer','dob'=>'1990-01-01','wallet'=>0]);$this->admit(3);
 }
 private function admit(int $id):void{DB::table('live_room_members')->insert(['room_id'=>$this->room,'user_id'=>$id,'invited'=>false,'admitted_at'=>now()]);}
 private function actor(int $id):void{auth('app_users')->setUser(Users::find($id));}
 private function payload(array $extra=[]):array{return ['room_id'=>$this->room]+$extra;}
 private function req(array $data):Request{return Request::create('/','POST',$this->payload($data));}
 private function gift(array $extra=[]){return (new LiveRoomController)->gift($this->req($extra+['gift_id'=>1,'quantity'=>2,'expected_coin_price'=>100,'client_key'=>(string)Str::uuid(),'request_text'=>'Please play a song.']));}
 private function feed(int $after=0):array{return (new LiveInteractionController)->events($this->req(['after'=>$after]))->getData(true);}
 private function denied(callable $f):void{try{$f();$this->fail('Unauthorized live action');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}}
 public function test_gift_is_charged_now_and_host_request_actions_never_charge_again():void{
  $key=(string)Str::uuid();$first=$this->gift(['client_key'=>$key])->getData(true);$again=$this->gift(['client_key'=>$key])->getData(true);$this->assertTrue($first['status']);$this->assertSame($first['transaction_id'],$again['transaction_id']);
  $this->assertSame(900,(int)DB::table('users')->where('id',1)->value('wallet'));$this->assertSame(100,(int)DB::table('users')->where('id',2)->value('wallet'));$this->assertSame(1,DB::table('live_room_events')->count());
  $eid=DB::table('live_room_events')->value('id');$this->actor(2);
  foreach(['accepted','accepted','completed','completed'] as $state)$this->assertTrue((new LiveInteractionController)->requestState($this->req(['event_id'=>$eid,'state'=>$state]))->getData(true)['status']);
  $this->assertSame(900,(int)DB::table('users')->where('id',1)->value('wallet'));$this->assertSame(100,(int)DB::table('users')->where('id',2)->value('wallet'));$this->assertSame(1,DB::table('gift_transactions')->count());$this->assertSame('completed',DB::table('live_room_events')->value('request_state'));
 }
 public function test_declining_an_optional_request_keeps_the_gift_delivered():void{
  $this->gift();$eid=DB::table('live_room_events')->value('id');$this->actor(2);(new LiveInteractionController)->requestState($this->req(['event_id'=>$eid,'state'=>'declined']));
  $this->assertSame(100,(int)DB::table('users')->where('id',2)->value('wallet'));$this->assertSame('declined',DB::table('live_room_events')->value('request_state'));
 }
 public function test_private_request_text_is_visible_only_to_sender_and_host():void{
  $this->gift();$this->assertSame('Please play a song.',$this->feed()['requests'][0]['body']);$this->actor(2);$this->assertCount(1,$this->feed()['requests']);$this->actor(3);$feed=$this->feed();$this->assertCount(0,$feed['requests']);$this->assertNull($feed['data'][0]['body']);$this->assertNull($feed['data'][0]['request_state']);$this->assertSame(100,$feed['data'][0]['gift']['coins']);
 }
 public function test_unadmitted_and_unpaid_users_cannot_read_comment_or_send_via_direct_gift_api():void{
  DB::table('live_room_members')->where('user_id',1)->delete();$this->assertFalse($this->feed()['status']);$this->denied(fn()=>(new LiveInteractionController)->comment($this->req(['body'=>'Bypass'])));
  $direct=(new GiftController)->sendGift(Request::create('/','POST',['gift_id'=>1,'receiver_id'=>2,'context'=>'live:'.$this->room,'client_key'=>(string)Str::uuid()]));$this->assertSame(403,$direct->status());$this->assertSame(1000,(int)DB::table('users')->where('id',1)->value('wallet'));
  $this->admit(1);DB::table('live_rooms')->update(['experience_id'=>1]);$this->assertFalse($this->feed()['status']);$this->assertSame(403,$this->gift()->status());
 }
 public function test_request_state_is_host_only_and_reused_keys_cannot_change_quantity_or_note():void{
  $key=(string)Str::uuid();$this->gift(['client_key'=>$key]);$eid=DB::table('live_room_events')->value('id');$this->denied(fn()=>(new LiveInteractionController)->requestState($this->req(['event_id'=>$eid,'state'=>'accepted'])));
  $this->assertSame(409,$this->gift(['client_key'=>$key,'quantity'=>3])->status());$this->assertSame(409,$this->gift(['client_key'=>$key,'request_text'=>'Different'])->status());$this->assertSame(1,DB::table('gift_transactions')->count());
 }
 public function test_moderation_removes_comments_and_prevents_muted_and_removed_users_from_interacting():void{
  $c=new LiveInteractionController;$c->comment($this->req(['body'=>'Hello host']));$eid=DB::table('live_room_events')->value('id');$this->actor(2);
  $c->moderate($this->req(['action'=>'delete','event_id'=>$eid]),new LiveMedia);$this->assertNull($this->feed()['comments'][0]['body']);
  $c->moderate($this->req(['action'=>'mute','user_id'=>1,'enabled'=>true]),new LiveMedia);$this->actor(1);$this->denied(fn()=>$c->comment($this->req(['body'=>'Muted'])));
  $this->actor(2);$c->moderate($this->req(['action'=>'comments','enabled'=>false]),new LiveMedia);$this->actor(3);$this->denied(fn()=>$c->comment($this->req(['body'=>'Paused'])));
  $this->actor(2);$media=new class extends LiveMedia{public function call(string $method,array $body):array{return [];}};$c->moderate($this->req(['action'=>'remove','user_id'=>1]),$media);$this->actor(1);$this->assertFalse($this->feed()['status']);$this->assertSame(403,$this->gift()->status());
 }
 public function test_ended_room_replay_recovers_original_receipt_without_creating_an_event_again():void{
  $key=(string)Str::uuid();$first=$this->gift(['client_key'=>$key])->getData(true);DB::table('live_rooms')->update(['status'=>'ended']);$retry=$this->gift(['client_key'=>$key])->getData(true);$this->assertSame($first['transaction_id'],$retry['transaction_id']);$this->assertSame(1,DB::table('live_room_events')->count());$this->assertSame(403,$this->gift()->status());
 }
 public function test_failed_event_insert_rolls_back_wallet_and_gift_ledger():void{
  DB::statement("CREATE TRIGGER reject_live_event BEFORE INSERT ON live_room_events BEGIN SELECT RAISE(ABORT,'test event failure'); END");$this->assertSame(500,$this->gift()->status());$this->assertSame(1000,(int)DB::table('users')->where('id',1)->value('wallet'));$this->assertSame(0,(int)DB::table('users')->where('id',2)->value('wallet'));$this->assertSame(0,DB::table('gift_transactions')->count());
 }
 public function test_funded_request_creates_one_cash_earning_and_retains_eighty_percent_creator_policy():void{
  (new \App\Http\Controllers\CommerceController)->purchase(Request::create('/','POST',['kind'=>'pack','item_id'=>'2','currency_code'=>'UGX','idempotency_key'=>(string)Str::uuid()]));
  // Unfunded legacy coins stay non-cash; use only the newly funded balance.
  DB::table('users')->where('id',1)->update(['wallet'=>100]);$this->gift();$this->assertSame(1,DB::table('gift_cash_earnings')->count());$this->assertSame(10000,(int)DB::table('gift_cash_earnings')->sum('gross_minor'));
  $this->actor(2);$eid=DB::table('live_room_events')->value('id');(new LiveInteractionController)->requestState($this->req(['event_id'=>$eid,'state'=>'declined']));$this->assertSame(1,DB::table('gift_cash_earnings')->count());$this->assertSame(8000,(int)DB::table('earning_policy')->value('gift_creator_bps'));
 }
 public function test_coin_tip_is_catalog_priced_and_quantity_bounds_do_not_change_wallet():void{
  (require database_path('migrations/2026_11_03_060000_live_coin_tips.php'))->up();$tip=DB::table('gifts')->where('is_tip',true)->value('id');$this->assertTrue($this->gift(['gift_id'=>$tip,'quantity'=>27,'expected_coin_price'=>27])->getData(true)['status']);$this->assertSame(973,(int)DB::table('users')->where('id',1)->value('wallet'));
  $this->assertSame(422,$this->gift(['quantity'=>100,'expected_coin_price'=>5000])->status());$this->assertSame(973,(int)DB::table('users')->where('id',1)->value('wallet'));
 }
}
