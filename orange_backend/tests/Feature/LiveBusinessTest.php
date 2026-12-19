<?php
namespace Tests\Feature;
use App\Models\Users;
use App\Services\{LiveAccess,LiveMedia,ProfileVisibility};
use App\Http\Controllers\{LiveModerationController,LiveInteractionController,LiveRoomController,ExperienceController,LiveEventRequestController,EventCoverController};
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Http\{Request,UploadedFile};
use Illuminate\Support\Str;

class LiveBusinessTest extends ProductCreditingFixture {
 private string $room;
 protected function setUp():void{
  parent::setUp();(require database_path('migrations/2026_10_30_210000_mobile_reliability.php'))->up();(require database_path('migrations/2026_11_03_040000_live_daily_admissions.php'))->up();
  (require database_path('migrations/2026_10_09_100000_create_chat_tables.php'))->up();
  DB::statement('ALTER TABLE messages ADD COLUMN client_key TEXT');DB::statement('ALTER TABLE messages ADD COLUMN reply_to_id INTEGER');DB::statement('CREATE UNIQUE INDEX test_message_key ON messages(sender_id,client_key)');
  (require database_path('migrations/2026_11_03_080000_live_business_features.php'))->up();
  DB::table('users')->where('id',1)->update(['fullname'=>'Guest']);DB::table('users')->where('id',2)->update(['fullname'=>'Host']);
  DB::table('earner_services')->insert(['user_id'=>2,'category'=>'live_host','status'=>'approved','plan'=>'Live','reason'=>'Approved']);
  $this->room=(string)Str::uuid();DB::table('live_rooms')->insert(['id'=>$this->room,'host_id'=>2,'title'=>'Business test','ends_at'=>now()->addHour(),'host_seen_at'=>now()]);
 }
 private function media():LiveMedia{return new class extends LiveMedia{public function configured():bool{return true;}public function call(string $method,array $body):array{return [];}public function token(string $identity,array $grant,string $name=''):string{return 'test-grant';}public function broadcast(string $room,array $data):void{}};}
 private function actor(int $id):void{auth('app_users')->setUser(Users::find($id));}
 private function req(array $v):Request{return Request::create('/','POST',$v);}
 private function join():array{return (new LiveRoomController)->join($this->req(['room_id'=>$this->room]),$this->media())->getData(true);}
 private function buyTicket():array{return (new \App\Http\Controllers\CommerceController)->purchase($this->req(['kind'=>'ticket','item_id'=>'1','currency_code'=>'UGX','idempotency_key'=>(string)Str::uuid()]))->getData(true);}
 public function test_vip_and_paid_members_trigger_one_host_only_arrival_per_room():void{
  DB::table('live_rooms')->update(['private'=>true,'experience_id'=>1]);$this->assertTrue($this->buyTicket()['status']);
  $this->assertTrue($this->join()['status']);$this->assertTrue($this->join()['status']);$this->assertSame(1,DB::table('live_room_events')->where('type','arrival')->count());
  $feed=(new LiveInteractionController)->events($this->req(['room_id'=>$this->room]))->getData(true);$this->assertCount(0,$feed['data']);
  $this->actor(2);$feed=(new LiveInteractionController)->events($this->req(['room_id'=>$this->room]))->getData(true);$this->assertSame('arrival',$feed['data'][0]['type']);
 }
 public function test_gold_arrival_is_alerted_in_public_room_but_free_viewer_is_not():void{
  DB::table('subscriptions')->insert(['user_id'=>1,'plan'=>'gold','status'=>'active','expires_at'=>now()->addDay()]);$this->assertTrue($this->join()['status']);$this->assertSame(1,DB::table('live_room_events')->count());
  DB::table('live_room_members')->delete();DB::table('live_room_events')->delete();DB::table('subscriptions')->delete();$this->assertTrue($this->join()['status']);$this->assertSame(0,DB::table('live_room_events')->count());
 }
 public function test_admin_can_ban_and_unban_a_stream_and_swipe_visibility_independently():void{
  $controller=new LiveModerationController;$controller->room($this->req(['id'=>$this->room,'banned'=>true,'note'=>'QA moderation test']),$this->media());$this->assertSame('banned',DB::table('live_rooms')->value('status'));
  try{LiveAccess::room($this->room,1);$this->fail('Banned stream joined');}catch(\DomainException $e){$this->assertStringContainsString('administrator',$e->getMessage());}
  $controller->room($this->req(['id'=>$this->room,'banned'=>false,'note'=>'QA restored after review']),$this->media());$this->assertSame('open',DB::table('live_rooms')->value('status'));$this->assertNull(DB::table('live_rooms')->value('host_seen_at'));
  $controller->discovery($this->req(['user_id'=>2,'banned'=>true,'note'=>'QA discovery hidden']));$this->assertFalse(ProfileVisibility::discovery(Users::find(1))->whereKey(2)->exists());$this->assertTrue(ProfileVisibility::allows(Users::find(1),Users::find(2)));$this->assertSame(0,(int)DB::table('users')->where('id',2)->value('is_block'));
  $controller->discovery($this->req(['user_id'=>2,'banned'=>false,'note'=>'QA discovery restored']));$this->assertTrue(ProfileVisibility::discovery(Users::find(1))->whereKey(2)->exists());
 }
 public function test_only_host_can_change_public_audience_count_setting():void{
  $this->join();try{(new LiveInteractionController)->moderate($this->req(['room_id'=>$this->room,'action'=>'audience','enabled'=>false]),$this->media());$this->fail('Viewer changed settings');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
  $this->actor(2);(new LiveInteractionController)->moderate($this->req(['room_id'=>$this->room,'action'=>'audience','enabled'=>false]),$this->media());$this->actor(1);$feed=(new LiveInteractionController)->events($this->req(['room_id'=>$this->room]))->getData(true);$this->assertFalse($feed['show_viewer_count']);
 }
 public function test_any_eligible_viewer_can_find_and_buy_vip_without_an_invitation():void{
  DB::table('experiences')->where('id',1)->update(['category'=>'live','private'=>true]);$controller=new ExperienceController;
  $this->assertCount(1,$controller->index($this->req([]))->getData(true)['data']);
  $this->assertTrue($this->buyTicket()['status']);$this->assertSame(450000,(int)DB::table('cash_wallets')->where('user_id',1)->value('balance_minor'));
  $this->assertSame(0,DB::table('experience_invites')->count());
 }
 public function test_a_scheduled_vip_live_copies_its_price_and_accepts_paid_uninvited_guests():void{
  DB::table('live_rooms')->delete();DB::table('experiences')->where('id',1)->update(['category'=>'live','private'=>true,'amount_minor'=>1000,'starts_at'=>now()->addMinutes(5),'ends_at'=>now()->addHour()]);$this->actor(2);
  $data=(new LiveRoomController)->create($this->req(['experience_id'=>1,'title'=>'Ignored','private'=>false,'amount_minor'=>0]),$this->media())->getData(true);$this->room=$data['data']['id'];$this->assertTrue($data['data']['private']);$this->assertSame(1000,$data['data']['amount_minor']);$this->assertSame(1,(int)$data['data']['experience_id']);
  DB::table('live_rooms')->update(['host_seen_at'=>now()]);$this->actor(1);$this->assertFalse($this->join()['status']);$this->assertTrue($this->buyTicket()['status']);$this->assertTrue($this->join()['status']);$this->assertSame(0,DB::table('live_daily_admissions')->count());
 }
 public function test_vip_cannot_be_started_or_scheduled_for_free():void{
  $this->actor(2);
  try{(new LiveRoomController)->create($this->req(['title'=>'Free VIP bypass','private'=>true,'amount_minor'=>0]),$this->media());$this->fail('Free VIP created');}catch(\Illuminate\Validation\ValidationException $e){$this->assertArrayHasKey('amount_minor',$e->errors());}
  DB::table('live_rooms')->delete();DB::table('experiences')->where('id',1)->update(['category'=>'live','private'=>true,'amount_minor'=>0,'starts_at'=>now()->addMinutes(5),'ends_at'=>now()->addHour()]);
  try{(new LiveRoomController)->create($this->req(['experience_id'=>1,'title'=>'Bypass','private'=>false,'amount_minor'=>0]),$this->media());$this->fail('Free scheduled VIP created');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(422,$e->getStatusCode());}
  $this->assertSame(0,DB::table('live_rooms')->count());
 }
 public function test_live_event_request_is_idempotent_host_only_and_can_be_scheduled_once():void{
  $c=new LiveEventRequestController;$key=(string)Str::uuid();$payload=['recipient_id'=>2,'client_key'=>$key,'topic'=>'An acoustic night','note'=>'Friday would be nice'];$a=$c->create($this->req($payload))->getData(true);$b=$c->create($this->req($payload))->getData(true);$this->assertSame($a['data']['id'],$b['data']['id']);$this->assertSame(1,DB::table('messages')->count());
  try{$c->state($this->req(['id'=>$a['data']['id'],'status'=>'accepted']));$this->fail('Sender accepted own request');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
  $this->actor(2);$c->state($this->req(['id'=>$a['data']['id'],'status'=>'accepted']));$event=['request_key'=>(string)Str::uuid(),'live_request_id'=>$a['data']['id'],'title'=>'Acoustic night','category'=>'live','private'=>true,'description'=>'QA show','venue'=>'KETUA live','starts_at'=>now()->addDay()->toIso8601String(),'ends_at'=>now()->addDay()->addHour()->toIso8601String(),'currency_code'=>'UGX','amount_minor'=>1000,'capacity'=>20];$result=(new ExperienceController)->submit($this->req($event))->getData(true);$this->assertTrue($result['status']);$again=(new ExperienceController)->submit($this->req($event))->getData(true);$this->assertSame($result['data']['id'],$again['data']['id']);$this->assertSame('scheduled',DB::table('live_event_requests')->value('status'));$this->assertSame(1,DB::table('experience_invites')->count());
 }
 public function test_cover_requires_review_and_invalid_vip_or_other_users_uploads_are_denied():void{
  Storage::fake('local');$this->actor(2);$file=UploadedFile::fake()->image('tasteful-cover.jpg',400,300);$request=$this->req(['kind'=>'live','id'=>$this->room]);$request->files->set('cover',$file);$controller=new EventCoverController;$this->assertTrue($controller->upload($request)->getData(true)['status']);$row=DB::table('live_rooms')->first();$this->assertSame('pending',$row->cover_status);Storage::disk('local')->assertExists($row->cover_path);
  $this->actor(1);try{$controller->show('live',$this->room);$this->fail('Unreviewed cover visible');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(404,$e->getStatusCode());}
  $controller->review($this->req(['kind'=>'live','id'=>$this->room,'status'=>'approved','revision'=>hash('sha256',$row->cover_path)]));$this->assertSame(200,$controller->show('live',$this->room)->getStatusCode());
  DB::table('live_rooms')->update(['private'=>true]);try{$controller->show('live',$this->room);$this->fail('Private cover visible');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(404,$e->getStatusCode());}
  $request->files->set('cover',UploadedFile::fake()->image('other.jpg'));try{$controller->upload($request);$this->fail('Other member uploaded cover');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
 }
 public function test_new_admin_routes_require_admin_session():void{
  $this->get('/live-moderation')->assertRedirect();$this->withSession(['user_name'=>'viewer','user_type'=>2])->get('/live-moderation')->assertForbidden();
 }
 public function test_live_event_reads_have_a_separate_identity_budget_from_money_actions():void{
  $limiter=\Illuminate\Support\Facades\RateLimiter::limiter('api');$reads=$limiter(Request::create('/api/live/rooms/events'));$other=$limiter(Request::create('/api/live/rooms/gift'));$this->assertSame(90,$reads->maxAttempts);$this->assertSame(60,$other->maxAttempts);$this->assertNotSame($reads->key,$other->key);
 }

 public function test_live_invitations_cannot_cross_test_environments_or_ignore_blocks():void{
  $this->actor(2);DB::table('users')->where('id',2)->update(['qa_coin_mode'=>1]);$this->actor(2);
  try{(new LiveRoomController)->invite($this->req(['room_id'=>$this->room,'user_id'=>1,'invited'=>true]),$this->media());$this->fail('Cross-environment promotion');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
  DB::table('users')->where('id',2)->update(['qa_coin_mode'=>0,'blocked_users'=>'1']);$this->actor(2);
  try{(new LiveRoomController)->invite($this->req(['room_id'=>$this->room,'user_id'=>1,'invited'=>true]),$this->media());$this->fail('Blocked promotion');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
  $this->assertSame(0,DB::table('live_room_members')->count());
 }

 public function test_early_paid_vip_admission_marks_the_ticket_used_and_cannot_self_refund_after_entry():void{
  DB::table('experiences')->where('id',1)->update(['category'=>'live','private'=>true,'starts_at'=>now()->addMinutes(5),'ends_at'=>now()->addHour()]);DB::table('live_rooms')->update(['private'=>true,'experience_id'=>1]);
  $this->assertTrue($this->buyTicket()['status']);$this->assertTrue($this->join()['status']);$ticket=DB::table('experience_tickets')->where('experience_id',1)->where('user_id',1)->first();$this->assertNotNull($ticket->checked_in_at);
  $cancel=(new ExperienceController)->cancelTicket($this->req(['id'=>$ticket->id]))->getData(true);$this->assertFalse($cancel['status']);$this->assertSame('settled',DB::table('commerce_orders')->where('id',$ticket->payment_order_id)->value('status'));$this->assertSame(450000,(int)DB::table('cash_wallets')->where('user_id',1)->value('balance_minor'));
 }

 public function test_revoking_a_promotional_invitation_does_not_remove_a_paying_guest():void{
  DB::table('live_rooms')->update(['private'=>true,'experience_id'=>1]);$this->assertTrue($this->buyTicket()['status']);$this->assertTrue($this->join()['status']);$this->actor(2);
  (new LiveRoomController)->invite($this->req(['room_id'=>$this->room,'user_id'=>1,'invited'=>false]),$this->media());
  $this->actor(1);$this->assertSame($this->room,LiveAccess::room($this->room,1)->id);$this->assertFalse((bool)DB::table('live_room_members')->where('user_id',1)->value('removed'));
 }

}
