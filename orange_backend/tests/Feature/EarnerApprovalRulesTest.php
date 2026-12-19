<?php
namespace Tests\Feature;
use App\Http\Controllers\EarningsController;
use App\Models\{Myfunction,UserNotification,Users};
use App\Services\{EarnerAccess,EarnerApprovals,NotificationPrivacy};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
class EarnerApprovalRulesTest extends ExploreOperationsFixture {
 protected function setUp():void {
  parent::setUp();
  DB::table('users')->update(['fullname'=>'Test provider']);
  (require dirname(__DIR__,2).'/database/migrations/2026_11_09_100000_earner_approval_rules.php')->up();
 }
 protected function tearDown():void {Carbon::setTestNow();parent::tearDown();}
 private function apply(array $categories):array {
  return (new EarningsController)->apply(Request::create('/','POST',['categories'=>$categories,'note'=>'I offer quality services to the local community.','reason'=>'I have the experience and equipment to offer these services.']))->getData(true);
 }
 private function rules(array $enabled=[]):void {
  $rules=[];foreach(EarnerAccess::CATEGORIES as $category=>$label)$rules[$category]=['enabled'=>array_key_exists($category,$enabled),'delay_minutes'=>$enabled[$category]??60];
  EarnerApprovals::saveRules($rules);
 }
 private function service(string $category){return DB::table('earner_services')->where('user_id',1)->where('category',$category)->first();}
 private function review(string $category,string $status='approved'):void {
  (new EarningsController)->account(Request::create('/','POST',['user_id'=>1,'service_id'=>$this->service($category)->id,'status'=>$status,'note'=>'The application was checked by the administrator.']));
 }
 public function test_default_rules_require_manual_approval_for_all_services():void {
  $this->assertSame(8,DB::table('earner_approval_rules')->count());$this->apply(['spa','airstay','events']);
  Carbon::setTestNow(now()->addDays(40));$this->assertSame(0,EarnerApprovals::processDue());
  $this->assertSame(3,DB::table('earner_services')->where('user_id',1)->where('status','pending')->count());
 }
 public function test_multi_service_application_uses_independent_delays_and_preserves_manual_services():void {
  $this->rules(['events'=>30,'creator'=>60]);$this->apply(['events','creator','spa','airstay']);
  $this->assertNull($this->service('spa')->auto_approve_at);
  Carbon::setTestNow(now()->addMinutes(29));$this->assertSame(0,EarnerApprovals::processDue());
  Carbon::setTestNow(now()->addMinutes(2));$this->assertSame(1,EarnerApprovals::processDue());
  $this->assertSame('approved',$this->service('events')->status);$this->assertSame('pending',$this->service('creator')->status);
  $this->assertSame('approved',DB::table('earner_accounts')->where('user_id',1)->value('status'));
  Carbon::setTestNow(now()->addHour());$this->assertSame(1,EarnerApprovals::processDue());
  $this->assertSame('pending',$this->service('spa')->status);$this->assertSame('pending',$this->service('airstay')->status);
  $this->assertSame(2,DB::table('user_notification')->where('action','earn')->count());
  $this->assertStringContainsString('Events & tickets',DB::table('user_notification')->where('action','earn')->value('message'));
  $this->assertSame(0,EarnerApprovals::processDue());$this->assertSame(2,DB::table('earner_approval_deliveries')->count());
 }
 public function test_an_admin_can_explicitly_enable_spa_and_room_rental_automatic_approval():void {
  $this->rules(['spa'=>0,'airstay'=>0]);$this->apply(['spa','airstay']);$this->assertSame(2,EarnerApprovals::processDue());
  $this->assertTrue(EarnerAccess::approved(1,'spa'));$this->assertTrue(EarnerAccess::approved(1,'airstay'));
  $this->assertSame(0,DB::table('place_listings')->where('owner_id',1)->where('published',true)->count());
 }
 public function test_turning_automatic_approval_off_invalidates_old_requests_even_after_reenabling():void {
  $this->rules(['events'=>1]);$this->apply(['events']);$this->rules();$this->rules(['events'=>1]);
  $this->assertNull(EarnerApprovals::applications(1)[0]['auto_approve_at']);
  Carbon::setTestNow(now()->addHours(2));$this->assertSame(0,EarnerApprovals::processDue());$this->assertSame('pending',$this->service('events')->status);
 }
 public function test_delay_changes_do_not_silently_retime_existing_applications():void {
  $this->rules(['events'=>60]);$this->apply(['events']);$due=$this->service('events')->auto_approve_at;
  $this->rules(['events'=>1]);$this->assertSame($due,$this->service('events')->auto_approve_at);
  Carbon::setTestNow(now()->addMinutes(2));$this->assertSame(0,EarnerApprovals::processDue());
 }
 public function test_manual_review_is_per_service_idempotent_and_preserves_application_answers():void {
  $this->apply(['events','spa']);$plan=$this->service('spa')->plan;$this->review('spa');$this->review('spa');
  $this->assertSame('approved',$this->service('spa')->status);$this->assertSame('pending',$this->service('events')->status);
  $this->assertSame($plan,$this->service('spa')->plan);$this->assertSame(1,DB::table('user_notification')->where('action','earn')->count());
  $this->assertSame(1,DB::table('earner_service_events')->count());
 }
 public function test_manual_rejection_stops_scheduled_approval_and_resubmission_starts_a_fresh_delay():void {
  $this->rules(['events'=>60]);$this->apply(['events']);$this->review('events','rejected');
  Carbon::setTestNow(now()->addHours(2));$this->assertSame(0,EarnerApprovals::processDue());
  $this->apply(['events']);$this->assertSame(2,(int)$this->service('events')->application_version);
  $this->assertSame(0,EarnerApprovals::processDue());Carbon::setTestNow(now()->addMinutes(61));$this->assertSame(1,EarnerApprovals::processDue());
 }
 public function test_repeated_submit_does_not_restart_a_pending_timer():void {
  $this->rules(['events'=>5]);$this->apply(['events']);$due=$this->service('events')->auto_approve_at;
  Carbon::setTestNow(now()->addMinutes(2));try{$this->apply(['events']);$this->fail('Duplicate accepted');}catch(ValidationException $e){}
  $this->assertSame($due,$this->service('events')->auto_approve_at);
 }
 public function test_blocked_underage_and_test_accounts_cannot_be_automatically_approved():void {
  foreach([['is_block'=>1],['qa_coin_mode'=>1],['dob'=>now()->subYears(15)->toDateString()]] as $bad){
   DB::table('users')->where('id',1)->update(['is_block'=>0,'qa_coin_mode'=>0,'dob'=>'1990-01-01']);DB::table('earner_services')->where('user_id',1)->delete();
   $this->rules(['events'=>0]);$this->apply(['events']);DB::table('users')->where('id',1)->update($bad);
   $this->assertSame(0,EarnerApprovals::processDue());$this->assertSame('pending',$this->service('events')->status);
   try{$this->review('events');$this->fail('Ineligible profile approved');}catch(ValidationException $e){}
  }
 }
 public function test_push_failures_retry_without_duplicating_the_inbox_update():void {
  DB::statement('ALTER TABLE users ADD COLUMN device_token TEXT');DB::table('users')->where('id',1)->update(['is_notification'=>1,'device_token'=>'test-installation']);
  $this->apply(['events']);$this->review('events');$calls=0;
  $this->assertSame(0,EarnerApprovals::deliverNotices(10,function($token,$payload)use(&$calls){$calls++;$this->assertSame('events',$payload['category']);return false;}));
  $this->assertSame(0,EarnerApprovals::deliverNotices(10,fn()=>true));
  Carbon::setTestNow(now()->addMinutes(2));$this->assertSame(1,EarnerApprovals::deliverNotices(10,fn()=>true));
  $this->assertSame(0,EarnerApprovals::deliverNotices(10,fn()=>true));$this->assertSame(1,$calls);$this->assertSame(1,DB::table('user_notification')->where('action','earn')->count());
 }
 public function test_approval_notice_has_a_safe_service_specific_push_and_earn_destination():void {
  $this->apply(['events']);$this->review('events');$n=UserNotification::where('action','earn')->first();
  $serialized=NotificationPrivacy::serialize($n,Users::find(1),false,[]);$this->assertSame('earn',$serialized['action']);$this->assertStringContainsString('Approved:',$serialized['message']);
  $generic=Myfunction::pushPayload('token');$this->assertStringNotContainsString('Events',json_encode($generic));
  $specific=Myfunction::pushPayload('token',['action'=>'earn','category'=>'events','status'=>'approved','note'=>'PRIVATE DETAILS']);
  $this->assertStringContainsString('Events & tickets',$specific['message']['notification']['body']);$this->assertStringNotContainsString('PRIVATE DETAILS',json_encode($specific));
 }
 public function test_requested_live_party_and_paid_content_automatically_approve_only_after_the_delay():void {
  $this->rules(['live_host'=>60,'parties'=>60,'creator'=>60]);$this->apply(['live_host','parties','creator','spa']);
  $this->assertSame(0,EarnerApprovals::processDue());Carbon::setTestNow(now()->addMinutes(61));
  $this->assertSame(3,EarnerApprovals::processDue());
  foreach(['live_host','parties','creator'] as $category)$this->assertSame('approved',$this->service($category)->status);
  $this->assertSame('pending',$this->service('spa')->status);
  $this->assertSame(2,(int)DB::table('users')->where('id',1)->value('can_go_live'));
 }
 public function test_superseded_approval_does_not_send_an_outdated_push():void {
  DB::statement('ALTER TABLE users ADD COLUMN device_token TEXT');DB::table('users')->where('id',1)->update(['is_notification'=>1,'device_token'=>'test-installation']);
  $this->apply(['events']);$this->review('events');$this->review('events','rejected');$statuses=[];
  EarnerApprovals::deliverNotices(10,function($token,$payload)use(&$statuses){$statuses[]=$payload['status'];return true;});
  $this->assertSame(['rejected'],$statuses);$this->assertSame(2,DB::table('user_notification')->where('action','earn')->count());
 }

}
