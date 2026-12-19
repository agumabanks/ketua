<?php
namespace Tests\Feature;
use App\Http\Controllers\NotificationController;
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationPaywallTest extends ExploreOperationsFixture
{
 private function notifications():array {
  return (new NotificationController)->getUserNotifications(Request::create('/','POST',['start'=>0,'count'=>20]))->getData(true)['data'];
 }
 protected function setUp():void {
  parent::setUp();
  DB::statement('ALTER TABLE user_notification ADD COLUMN item_id INTEGER');
  DB::table('users')->where('id',2)->update(['fullname'=>'Secret Liker','username'=>'secret_liker']);
  DB::table('images')->insert(['id'=>1,'user_id'=>2,'image'=>'secret-liker-photo.jpg']);
  DB::table('user_notification')->insert(['id'=>1,'user_id'=>1,'my_user_id'=>2,'item_id'=>2,'type'=>4,'message'=>'Secret Liker liked you https://example.com/secret-liker-photo.jpg']);
 }
 public function test_free_notifications_never_return_liker_identity_or_legacy_message():void {
  $data=$this->notifications();$json=json_encode($data);
  $this->assertTrue($data[0]['locked']);$this->assertNull($data[0]['my_user_id']);$this->assertNull($data[0]['item_id']);$this->assertNull($data[0]['user']);
  $this->assertStringNotContainsString('Secret Liker',$json);$this->assertStringNotContainsString('secret_liker',$json);$this->assertStringNotContainsString('secret-liker-photo',$json);
 }
 public function test_expired_and_frozen_plans_cannot_reveal_likes_but_current_paid_plans_can():void {
  DB::table('subscriptions')->insert(['user_id'=>1,'plan'=>'gold','status'=>'active','expires_at'=>now()->addDay()]);
  $data=$this->notifications();$this->assertFalse($data[0]['locked']);$this->assertSame('Secret Liker',$data[0]['user']['fullname']);
  DB::table('subscriptions')->update(['expires_at'=>now()->subMinute()]);$this->assertTrue($this->notifications()[0]['locked']);
  DB::table('subscriptions')->update(['expires_at'=>now()->addDay()]);DB::table('cash_wallets')->where('user_id',1)->update(['frozen'=>1]);$this->assertTrue($this->notifications()[0]['locked']);
 }
 public function test_hidden_actor_data_is_omitted_even_with_a_paid_plan():void {
  DB::table('subscriptions')->insert(['user_id'=>1,'plan'=>'pro','status'=>'active','expires_at'=>now()->addDay()]);
  DB::table('users')->where('id',2)->update(['blocked_users'=>'1']);
  $data=$this->notifications();$this->assertNull($data[0]['user']);$this->assertNull($data[0]['my_user_id']);$this->assertStringNotContainsString('Secret Liker',json_encode($data));
 }
 public function test_unpaid_notifications_cannot_be_read_as_another_recipient():void {
  auth('app_users')->setUser(Users::find(2));$this->assertSame([],$this->notifications());
 }
 public function test_unknown_plan_and_frozen_subscription_never_grant_paid_status():void {
  DB::table('subscriptions')->insert(['user_id'=>1,'plan'=>'unrecognized','status'=>'active','expires_at'=>now()->addDay()]);
  $this->assertTrue($this->notifications()[0]['locked']);
  $controller=new \App\Http\Controllers\SubscriptionController;
  $this->assertFalse($controller->status(Request::create('/'))->getData(true)['active']);
  DB::table('subscriptions')->update(['plan'=>'gold']);
  $this->assertTrue($controller->status(Request::create('/'))->getData(true)['active']);
  DB::table('cash_wallets')->where('user_id',1)->update(['frozen'=>1]);
  $this->assertFalse($controller->status(Request::create('/'))->getData(true)['active']);
 }

 public function test_public_profiles_do_not_reveal_unpaid_incoming_stars_or_internal_ranking():void {
  DB::table('like_profiles')->insert(['my_user_id'=>2,'user_id'=>1,'star'=>1]);
  $actor=Users::with('images')->find(2);$actor->recommend_score=999;
  $method=new \ReflectionMethod(\App\Http\Controllers\UsersController::class,'publicProfile');
  $controller=new \App\Http\Controllers\UsersController;
  $free=$method->invoke($controller,$actor);
  $this->assertFalse($free['super_like_received']);$this->assertArrayNotHasKey('recommend_score',$free);
  DB::table('subscriptions')->insert(['user_id'=>1,'plan'=>'gold','status'=>'active','expires_at'=>now()->addDay()]);
  $this->assertTrue($method->invoke($controller,$actor)['super_like_received']);
  DB::table('subscriptions')->delete();DB::table('like_profiles')->insert(['my_user_id'=>1,'user_id'=>2,'star'=>0]);
  $this->assertTrue($method->invoke($controller,$actor)['super_like_received']);
 }

 public function test_mutual_matches_leave_incoming_likes_instead_of_being_sold_again():void {
  DB::table('like_profiles')->insert(['my_user_id'=>2,'user_id'=>1,'star'=>0]);
  $controller=new \App\Http\Controllers\IncomingLikesController;
  $this->assertSame(1,$controller->index(Request::create('/'))->getData(true)['count']);
  DB::table('like_profiles')->insert(['my_user_id'=>1,'user_id'=>2,'star'=>0]);
  $this->assertSame(0,$controller->index(Request::create('/'))->getData(true)['count']);
 }

}
