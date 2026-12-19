<?php
namespace Tests\Feature;
use App\Http\Controllers\{ChatController,PrivacyController,UsersController};
use App\Models\{Users,Conversation,Message};
use App\Services\{PrivateMessages,LocationPrivacy};
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PrivacySharingTest extends ProfileFixture {
 protected function setUp():void {
  parent::setUp();
  DB::table('users')->update(['dob'=>'1990-01-01','fullname'=>'Test person']);
  DB::table('users')->insert(['id'=>3,'dob'=>'1990-01-01','fullname'=>'Outsider']);
  (require database_path('migrations/2026_10_09_100000_create_chat_tables.php'))->up();
  (require database_path('migrations/2026_10_10_080006_chat_history_visibility.php'))->up();
  if(!\Illuminate\Support\Facades\Schema::hasColumn('messages','client_key'))DB::statement('ALTER TABLE messages ADD COLUMN client_key TEXT');
  if(!\Illuminate\Support\Facades\Schema::hasColumn('messages','reply_to_id'))DB::statement('ALTER TABLE messages ADD COLUMN reply_to_id INTEGER');
  (require dirname(__DIR__,2).'/database/migrations/2026_11_06_100000_private_sharing.php')->up();
  PrivateMessages::resetSchema();Storage::fake('local');
  Conversation::create(['conversation_id'=>'1_2','user_a'=>1,'user_b'=>2]);
 }
 protected function tearDown():void {Carbon::setTestNow();parent::tearDown();}
 private function asUser(int $id):void {auth('app_users')->setUser(Users::findOrFail($id));}
 private function req(array $data,bool $modern=true):Request {
  $r=Request::create('/','POST',$data,[],[], $modern?['HTTP_X_KETUA_PRIVACY'=>'1']:[]);app()->instance('request',$r);return $r;
 }
 private function denial(callable $fn,int $code):void {
  try{$fn();$this->fail('Expected denied access');}catch(HttpExceptionInterface $e){$this->assertSame($code,$e->getStatusCode());}catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){$this->assertSame(404,$code);}
 }
 private function setting(int $seconds):array {return (new PrivacyController)->chatSettings($this->req(['conversation_id'=>'1_2','seconds'=>$seconds]))->getData(true);}
 private function message(array $more=[]):Message {return Message::create(array_merge(['conversation_id'=>'1_2','sender_id'=>1,'receiver_id'=>2,'body'=>'Private words','message_type'=>'text'],$more));}
 private function friends():void {DB::table('following_lists')->insert([['id'=>1,'my_user_id'=>1,'user_id'=>2],['id'=>2,'my_user_id'=>2,'user_id'=>1]]);}
 private function ghost(bool $enabled):void {(new PrivacyController)->ghost($this->req(['enabled'=>$enabled]));}
 private function share(int $id,bool $enabled=true):void {(new PrivacyController)->shareLocation($this->req(['user_id'=>$id,'enabled'=>$enabled]));}
 private function publish(float $lat,float $lng):void {(new PrivacyController)->updateLocation($this->req(['latitude'=>$lat,'longitude'=>$lng]));}
 private function bothShare():void {$this->friends();$this->ghost(false);$this->share(2);$this->asUser(2);$this->ghost(false);$this->share(1);}

 public function test_existing_history_stays_and_both_people_must_agree_before_new_messages_expire():void {
  $old=$this->message();$this->assertNull($old->expires_at);
  $pending=$this->setting(86400);$this->assertSame(0,$pending['privacy']['seconds']);
  $this->asUser(2);$active=$this->setting(86400);$this->assertSame(86400,$active['privacy']['seconds']);
  $new=$this->message();$this->assertSame(86400,$new->disappear_after_seconds);
  $this->assertNull($old->fresh()->expires_at);
  (new ChatController)->markRead($this->req(['conversation_id'=>'1_2','last_read_message_id'=>$new->id]));
  $this->assertLessThan(2,abs($new->fresh()->expires_at->diffInSeconds(now()->addDay(),false)));
  Carbon::setTestNow(now()->addHours(25));
  $this->assertFalse(Message::whereKey($new->id)->exists());$this->assertTrue(Message::whereKey($old->id)->exists());
 }
 public function test_turning_timer_off_does_not_retroactively_extend_a_private_message():void {
  $this->setting(86400);$this->asUser(2);$this->setting(86400);
  $before=$this->message();$expires=$before->expires_at;
  $this->setting(0);$after=$this->message();
  $this->assertNull($after->expires_at);$this->assertTrue($before->fresh()->expires_at->equalTo($expires));
 }
 public function test_read_receipts_do_not_restart_the_expiration_timer():void {
  $this->setting(86400);$this->asUser(2);$this->setting(86400);$m=$this->message();
  (new ChatController)->markRead($this->req(['conversation_id'=>'1_2','last_read_message_id'=>$m->id]));$deadline=$m->fresh()->expires_at;
  Carbon::setTestNow(now()->addHours(2));(new ChatController)->markRead($this->req(['conversation_id'=>'1_2','last_read_message_id'=>$m->id]));
  $this->assertTrue($m->fresh()->expires_at->equalTo($deadline));
 }
 public function test_legacy_clients_cannot_fetch_or_cache_disappearing_text():void {
  $m=$this->message(['disappear_after_seconds'=>86400,'expires_at'=>now()->addDay()]);
  $this->asUser(2);$c=new ChatController;
  $old=$c->messages($this->req(['conversation_id'=>'1_2'],false))->getData(true);
  $this->assertStringNotContainsString('Private words',json_encode($old));
  $new=$c->messages($this->req(['conversation_id'=>'1_2']))->getData(true);$this->assertSame('Private words',$new['data'][0]['body']);
  $inbox=$c->conversations($this->req([]))->getData(true);$this->assertSame('Disappearing message',$inbox['data'][0]['last_message']);
 }
 public function test_snap_has_no_media_url_and_can_be_opened_only_once_by_its_recipient():void {
  Storage::disk('local')->put('chat_media/snap.png',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX1sAAAAASUVORK5CYII='));
  $m=$this->message(['view_once'=>true,'message_type'=>'image','body'=>null,'media'=>'chat_media/snap.png']);
  $c=new PrivacyController;$chat=new ChatController;
  $this->denial(fn()=>$c->openSnap($this->req(['message_id'=>$m->id])),404);
  $this->asUser(3);$this->denial(fn()=>$c->openSnap($this->req(['message_id'=>$m->id])),404);
  $this->asUser(2);$list=$chat->messages($this->req(['conversation_id'=>'1_2']))->getData(true);
  $this->assertNull($list['data'][0]['media_url']);$this->assertArrayNotHasKey('media',$list['data'][0]);
  $this->denial(fn()=>$chat->media($m->id),404);
  $open=$c->openSnap($this->req(['message_id'=>$m->id]))->getData(true)['data'];
  $this->denial(fn()=>$c->openSnap($this->req(['message_id'=>$m->id])),410);
  $r=$this->req([]);$r->headers->set('X-Ketua-Snap',$open['token']);
  $response=$chat->media($m->id);$this->assertSame(200,$response->getStatusCode());$this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
  $c->closeSnap($this->req(['message_id'=>$m->id,'token'=>$open['token']]));
  $this->denial(fn()=>$chat->media($m->id),404);$this->assertFalse(Storage::disk('local')->exists('chat_media/snap.png'));
 }
 public function test_a_snap_left_open_or_unopened_expires_without_the_client_closing_it():void {
  $m=$this->message(['view_once'=>true,'message_type'=>'image','body'=>null]);
  Carbon::setTestNow(now()->addHours(25));$this->asUser(2);
  $this->denial(fn()=>(new PrivacyController)->openSnap($this->req(['message_id'=>$m->id])),410);
 }
 public function test_expiry_removes_files_and_scrubs_content_but_keeps_a_tombstone():void {
  Storage::disk('local')->put('chat_media/expired.jpg','test');
  $m=$this->message(['expires_at'=>now()->subMinute(),'media'=>'chat_media/expired.jpg']);
  $this->assertSame(1,PrivateMessages::purge());$this->assertFalse(Storage::disk('local')->exists('chat_media/expired.jpg'));
  $row=Message::withoutGlobalScope('privacy_expiry')->find($m->id);$this->assertNull($row->body);$this->assertNull($row->media);$this->assertNotNull($row->privacy_purged_at);
 }
 public function test_capture_notice_derives_actor_from_auth_and_deduplicates_callbacks():void {
  $c=new PrivacyController;for($i=0;$i<2;$i++)$c->capture($this->req(['conversation_id'=>'1_2','kind'=>'screenshot','user_id'=>2]));
  $this->assertSame(1,Message::where('privacy_event','screenshot')->count());$this->assertSame(1,(int)Message::where('privacy_event','screenshot')->first()->sender_id);
  $this->asUser(3);$this->denial(fn()=>$c->capture($this->req(['conversation_id'=>'1_2','kind'=>'screenshot'])),403);
 }
 public function test_ghost_is_on_by_default_and_one_sided_permission_does_not_reveal_location():void {
  $this->friends();$this->assertTrue(Users::find(1)->ghost_mode);$this->ghost(false);$this->share(2);
  $this->asUser(2);$this->ghost(false);
  $state=LocationPrivacy::state(Users::find(2));$this->assertFalse($state['friends'][0]['active']);$this->assertNull($state['friends'][0]['location']);
  $this->denial(fn()=>$this->publish(0.34,32.56),409);
 }
 public function test_mutual_location_consent_only_shares_a_recent_rounded_area():void {
  $this->bothShare();$this->publish(0.347891,32.587891);
  $this->asUser(1);$state=LocationPrivacy::state(Users::find(1));$p=$state['friends'][0]['location'];
  $this->assertSame(0.35,$p['latitude']);$this->assertSame(32.59,$p['longitude']);
  Carbon::setTestNow(now()->addMinutes(16));$this->assertNull(LocationPrivacy::state(Users::find(1))['friends'][0]['location']);
 }
 public function test_ghost_and_unsharing_revoke_map_access_and_block_location_writes():void {
  $this->bothShare();$this->publish(0.34,32.56);$this->ghost(true);
  $this->asUser(1);$this->assertNull(LocationPrivacy::state(Users::find(1))['friends'][0]['location']);
  $this->share(2,false);$this->assertSame(0,DB::table('location_shares')->count());
  $this->asUser(2);$this->denial(fn()=>$this->publish(0.34,32.56),409);
 }
 public function test_strangers_blocks_and_recreated_friendships_cannot_reuse_location_grants():void {
  $this->bothShare();$this->asUser(1);$this->denial(fn()=>$this->share(3),403);
  DB::table('following_lists')->where('id',2)->delete();DB::table('following_lists')->insert(['id'=>3,'my_user_id'=>2,'user_id'=>1]);
  $this->assertFalse(LocationPrivacy::mutual(Users::find(1),Users::find(2)));
  $u=Users::find(1);$u->blocked_users='2';$u->save();$this->assertSame(0,DB::table('location_shares')->count());
 }

 public function test_open_claim_expires_even_if_the_viewer_never_calls_close():void {
  Storage::disk('local')->put('chat_media/claim.jpg','private');
  $m=$this->message(['view_once'=>true,'message_type'=>'image','body'=>null,'media'=>'chat_media/claim.jpg']);
  $this->asUser(2);$c=new PrivacyController;
  $open=$c->openSnap($this->req(['message_id'=>$m->id]))->getData(true)['data'];
  Carbon::setTestNow(now()->addSeconds(91));
  $r=$this->req([]);$r->headers->set('X-Ketua-Snap',$open['token']);
  $this->denial(fn()=>(new ChatController)->media($m->id),404);
  $this->denial(fn()=>$c->openSnap($this->req(['message_id'=>$m->id])),410);
  $this->assertSame(1,PrivateMessages::purge());
  $this->assertFalse(Storage::disk('local')->exists('chat_media/claim.jpg'));
 }
 public function test_snap_reencoding_strips_location_and_title_metadata():void {
  foreach(['image','video'] as $kind){
   $source=tempnam(sys_get_temp_dir(),'privacy-test-').($kind==='image'?'.jpg':'.mp4');
   try {
    $args=['ffmpeg','-nostdin','-v','error','-y','-f','lavfi','-i','color=c=red:s=64x64:d=0.2','-metadata','title=PRIVATE TITLE','-metadata','location=+00.3478+032.5878/'];
    if($kind==='image')$args=array_merge($args,['-frames:v','1']);else $args=array_merge($args,['-c:v','libx264','-pix_fmt','yuv420p','-movflags','use_metadata_tags']);
    $args[]=$source;(new \Symfony\Component\Process\Process($args))->mustRun();
    $input=new \Illuminate\Http\UploadedFile($source,'test'.($kind==='image'?'.jpg':'.mp4'),$kind==='image'?'image/jpeg':'video/mp4',null,true);
    $path=\App\Services\SnapMedia::store($input,$kind);
    $this->assertTrue(Storage::disk('local')->exists($path));
    $probe=new \Symfony\Component\Process\Process(['ffprobe','-v','error','-show_format','-show_streams','-of','json',Storage::disk('local')->path($path)]);$probe->mustRun();
    $this->assertStringNotContainsString('PRIVATE TITLE',$probe->getOutput());
    $this->assertStringNotContainsString('+00.3478',$probe->getOutput());
   } finally {@unlink($source);}
  }
 }

 public function test_approved_legacy_map_profiles_still_omit_private_fields():void {
  $this->bothShare();$this->asUser(1);$this->publish(0,0);
  DB::table('users')->where('id',2)->update(['lattitude'=>'0','longitude'=>'0','identity'=>'secret','wallet'=>500]);
  $this->asUser(2);$this->publish(0,0);$this->asUser(1);
  $r=(new UsersController)->fetchUsersByCordinates($this->req(['lat'=>0,'long'=>0,'km'=>5]))->getData(true);
  $this->assertCount(1,$r['data']);
  $far=(new UsersController)->fetchUsersByCordinates($this->req(['lat'=>-80,'long'=>-170,'km'=>1]))->getData(true);
  $this->assertSame(array_column($r['data'],'id'),array_column($far['data'],'id'));
  foreach(['identity','wallet','dob','blocked_users','lattitude','longitude'] as $key)$this->assertArrayNotHasKey($key,$r['data'][0]);
 }

 public function test_a_reply_never_leaks_the_body_of_a_private_message_to_legacy_clients():void {
  $private=$this->message(['disappear_after_seconds'=>86400,'expires_at'=>now()->addDay(),'body'=>'UNIQUE PRIVATE SECRET']);
  $this->message(['body'=>'Ordinary reply','reply_to_id'=>$private->id]);$this->asUser(2);
  $r=(new ChatController)->messages($this->req(['conversation_id'=>'1_2'],false))->getData(true);
  $this->assertStringNotContainsString('UNIQUE PRIVATE SECRET',json_encode($r));
  $this->assertSame('Private message',$r['data'][0]['reply_preview']);
 }
}
