<?php
namespace Tests\Feature;
use App\Http\Controllers\{LiveRoomController,ExperienceController};
use App\Services\LiveMedia;
use App\Models\Users;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
class LiveDiscoveryTest extends ExploreOperationsFixture {
 private string $room;
 protected function setUp():void{
  parent::setUp();
  (require database_path('migrations/2026_11_03_010000_self_hosted_live.php'))->up();
  (require database_path('migrations/2026_11_03_040000_live_daily_admissions.php'))->up();
  (require dirname(__DIR__,2).'/database/migrations/2026_11_09_180000_live_discovery_flags.php')->up();
  DB::table('earner_services')->insert(['user_id'=>2,'category'=>'live_host','status'=>'approved','plan'=>'Live','reason'=>'Approved host']);
  $this->room=(string)Str::uuid();DB::table('live_rooms')->insert(['id'=>$this->room,'host_id'=>2,'title'=>'Public live','status'=>'open','ends_at'=>now()->addHour(),'host_seen_at'=>now()]);
 }
 private function media():LiveMedia{return new class extends LiveMedia{public function configured():bool{return true;}public function call(string $method,array $body):array{return [];}public function token(string $identity,array $grant,string $name=''):string{return 'test';}public function broadcast(string $room,array $data):void{}};}
 private function listing():array{return (new LiveRoomController)->index($this->media())->getData(true)['data'];}
 public function test_public_and_vip_live_rooms_are_both_discoverable():void{
  $this->assertCount(1,$this->listing());DB::table('live_rooms')->update(['private'=>1,'experience_id'=>1]);$rows=$this->listing();$this->assertCount(1,$rows);$this->assertTrue($rows[0]['private']);
 }
 public function test_link_only_room_is_hidden_from_lists_but_accessible_with_its_link():void{
  DB::table('live_rooms')->update(['unlisted'=>1]);$this->assertCount(0,$this->listing());$c=new LiveRoomController;
  $detail=$c->show($this->room,$this->media())->getData(true);$this->assertTrue($detail['status']);$this->assertTrue($detail['data']['unlisted']);
  DB::table('live_rooms')->update(['status'=>'ended']);$this->assertSame(404,$c->show($this->room,$this->media())->getStatusCode());
 }
 public function test_stale_and_ended_rooms_are_not_listed():void{
  DB::table('live_rooms')->update(['host_seen_at'=>now()->subSeconds(91)]);$this->assertCount(0,$this->listing());
  DB::table('live_rooms')->update(['status'=>'ended','host_seen_at'=>now()]);$this->assertCount(0,$this->listing());
 }
 public function test_restarted_scheduled_event_preserves_room_and_existing_ticket_then_reappears():void{
  DB::table('experiences')->where('id',1)->update(['category'=>'live','starts_at'=>now()->subHour(),'ends_at'=>now()->addHours(3)]);
  DB::table('live_rooms')->update(['experience_id'=>1,'status'=>'ended','ends_at'=>now()->subMinute()]);
  DB::table('experience_tickets')->insert(['experience_id'=>1,'user_id'=>1,'ticket_code'=>(string)Str::uuid(),'status'=>'confirmed']);
  auth('app_users')->setUser(Users::find(2));$c=new LiveRoomController;
  $r=$c->create(Request::create('/','POST',['experience_id'=>1,'title'=>'ignored','private'=>false,'amount_minor'=>0]),$this->media())->getData(true);
  $this->assertSame($this->room,$r['data']['id']);$this->assertSame(1,(int)$r['data']['experience_id']);
  $this->assertSame(1,DB::table('live_rooms')->count());$this->assertSame(1,DB::table('experience_tickets')->where('experience_id',1)->count());
  $this->assertNull(DB::table('live_rooms')->value('host_seen_at'));$c->heartbeat(Request::create('/','POST',['room_id'=>$this->room]));
  auth('app_users')->setUser(Users::find(1));$this->assertCount(1,$this->listing());
 }
 public function test_old_room_does_not_hide_a_rescheduled_future_event():void{
  DB::table('experiences')->where('id',1)->update(['category'=>'live']);DB::table('live_rooms')->update(['experience_id'=>1,'status'=>'ended']);
  $this->assertCount(1,(new ExperienceController)->index(Request::create('/','GET',['category'=>'live']))->getData(true)['data']);
  DB::table('live_rooms')->update(['unlisted'=>true]);$this->assertCount(0,(new ExperienceController)->index(Request::create('/','GET',['category'=>'live']))->getData(true)['data']);
 }
 public function test_resuming_a_link_only_live_cannot_silently_change_it_to_public():void{
  DB::table('live_rooms')->update(['unlisted'=>true]);auth('app_users')->setUser(Users::find(2));
  try{(new LiveRoomController)->create(Request::create('/','POST',['title'=>'Different title','private'=>false,'amount_minor'=>0,'unlisted'=>false]),$this->media());$this->fail('Visibility silently changed');}
  catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(409,$e->getStatusCode());}
  $this->assertSame(1,(int)DB::table('live_rooms')->value('unlisted'));
 }

 public function test_normal_accounts_discover_normal_hosts_but_test_credits_stay_isolated():void{
  $this->assertCount(1,$this->listing());
  DB::table('users')->where('id',2)->update(['qa_coin_mode'=>1]);
  $this->assertCount(0,$this->listing());
  DB::table('users')->where('id',1)->update(['qa_coin_mode'=>1]);
  auth('app_users')->setUser(Users::find(1));
  $response=(new LiveRoomController)->index($this->media())->getData(true);
  $this->assertCount(1,$response['data']);$this->assertTrue($response['test_mode']);$this->assertTrue($response['data'][0]['test_mode']);
 }

}
