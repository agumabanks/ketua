<?php
namespace Tests\Feature;
use App\Http\Controllers\{CommerceController,PlaceController,ExperienceController,EarningsController,ExploreOperationsController};
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExploreOperationsTest extends ExploreOperationsFixture {
 private function buy(string $kind,string $item='1',?string $key=null){return (new CommerceController)->purchase(Request::create('/','POST',['kind'=>$kind,'item_id'=>$item,'currency_code'=>'UGX','expected_amount_minor'=>$kind==='ticket'?50000:100000,'idempotency_key'=>$key??(string)Str::uuid()]));}
 public function test_booking_payment_credits_host_once_and_refunds_once():void{
  $key=(string)Str::uuid();$first=$this->buy('reservation','1',$key);$this->assertTrue($first->getData(true)['status']);$this->buy('reservation','1',$key);
  $this->assertSame(400000,(int)DB::table('cash_wallets')->value('balance_minor'));$this->assertSame(1,DB::table('creator_sales')->count());
  $this->assertSame('paid',DB::table('place_reservations')->value('payment_status'));$sale=DB::table('creator_sales')->first();$this->assertSame('reservation',$sale->source_kind);$this->assertSame(8000,(int)$sale->creator_bps);
  $cancel=(new PlaceController)->cancel(Request::create('/','POST',['id'=>1]));$this->assertTrue($cancel->getData(true)['status']);(new PlaceController)->cancel(Request::create('/','POST',['id'=>1]));
  $this->assertSame(500000,(int)DB::table('cash_wallets')->value('balance_minor'));$this->assertSame(2,DB::table('cash_ledger')->count());$this->assertSame('refunded',DB::table('creator_sales')->value('status'));
 }
 public function test_unconfigured_host_share_wrong_price_and_wrong_owner_cannot_charge():void{
  DB::table('earning_policy')->update(['host_creator_bps'=>null]);$this->assertFalse($this->buy('reservation')->getData(true)['status']);
  $this->assertSame(500000,(int)DB::table('cash_wallets')->value('balance_minor'));$this->assertSame(0,DB::table('commerce_orders')->count());
  DB::table('earning_policy')->update(['host_creator_bps'=>8000]);auth('app_users')->setUser(Users::find(2));$this->assertFalse($this->buy('reservation')->getData(true)['status']);$this->assertSame(0,DB::table('commerce_orders')->count());
 }
 public function test_ticket_purchase_capacity_check_in_and_cancellation_are_consistent():void{
  $this->assertTrue($this->buy('ticket')->getData(true)['status']);$this->assertFalse($this->buy('ticket')->getData(true)['status']);
  $ticket=DB::table('experience_tickets')->first();$this->assertNotNull($ticket->payment_order_id);
  $result=(new ExperienceController)->cancelTicket(Request::create('/','POST',['id'=>$ticket->id]));$this->assertTrue($result->getData(true)['status']);
  $this->assertSame(500000,(int)DB::table('cash_wallets')->value('balance_minor'));$this->assertSame('cancelled',DB::table('experience_tickets')->value('status'));
  $this->assertTrue($this->buy('ticket')->getData(true)['status']);
  (new ExploreOperationsController)->ticketReview(Request::create('/','POST',['id'=>$ticket->id,'action'=>'check_in']));
  $this->assertNotNull(DB::table('experience_tickets')->value('checked_in_at'));$this->assertFalse((new ExperienceController)->cancelTicket(Request::create('/','POST',['id'=>$ticket->id]))->getData(true)['status']);
 }
 public function test_service_category_review_is_specific_and_preserves_the_plan_and_reason():void{
  $r=(new EarningsController)->apply(Request::create('/','POST',['note'=>'I own a spa and run public events.','reason'=>'I have an established venue and trained staff.','categories'=>['spa','events']]));$this->assertTrue($r->getData(true)['status']);
  $spa=DB::table('earner_services')->where('user_id',1)->where('category','spa')->first();
  (new EarningsController)->account(Request::create('/','POST',['user_id'=>1,'service_id'=>$spa->id,'status'=>'approved','note'=>'Spa qualifications reviewed.']));
  $this->assertSame('approved',DB::table('earner_services')->where('id',$spa->id)->value('status'));
  $this->assertSame('pending',DB::table('earner_services')->where('user_id',1)->where('category','events')->value('status'));
  $this->assertSame('I own a spa and run public events.',DB::table('earner_services')->where('id',$spa->id)->value('plan'));
 }
 public function test_banned_providers_disappear_and_their_sessions_are_revoked():void{
  $token=Users::find(2)->createToken('provider');
  (new ExploreOperationsController)->moderate(Request::create('/','POST',['user_id'=>2,'action'=>'ban','note'=>'Fraudulent provider review.']));
  $this->assertNull($token->accessToken->fresh());$this->assertSame('banned',Users::find(2)->moderation_status);
  $this->assertSame([], (new PlaceController)->index(Request::create('/','GET',['currency'=>'UGX']))->getData(true)['data']);
  $this->assertSame([], (new ExperienceController)->index(Request::create('/'))->getData(true)['data']);
  $this->assertFalse($this->buy('reservation')->getData(true)['status']);
 }
 public function test_booked_availability_cannot_be_disabled_and_unapproved_provider_cannot_submit():void{
  try{(new ExploreOperationsController)->slotReview(Request::create('/','POST',['id'=>1,'enabled'=>0]));$this->fail('Booked slot disabled.');}catch(ValidationException $e){$this->assertSame(1,(int)DB::table('place_slots')->value('enabled'));}
  try{(new ExperienceController)->submit(Request::create('/','POST',['title'=>'Unapproved event','category'=>'event','description'=>'An unauthorized public event','venue'=>'Kampala','starts_at'=>now()->addDays(3)->toIso8601String(),'ends_at'=>now()->addDays(4)->toIso8601String(),'currency_code'=>'UGX','amount_minor'=>1000,'capacity'=>50]));$this->fail('Unapproved provider accepted.');}catch(ValidationException $e){$this->assertArrayHasKey('category',$e->errors());}
 }
 public function test_host_earnings_cannot_be_released_before_service_completion():void{
  $this->buy('reservation');DB::table('creator_sales')->update(['created_at'=>now()->subDays(8)]);
  try{(new EarningsController)->release(Request::create('/','POST',['sale_id'=>1,'kind'=>'content']));$this->fail('Future stay earnings released.');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(409,$e->getStatusCode());}
  DB::table('creator_sales')->update(['service_ends_at'=>now()->subDay()]);
  (new EarningsController)->release(Request::create('/','POST',['sale_id'=>1,'kind'=>'content']));
  $this->assertSame(80000,(int)DB::table('creator_sales')->value('net_minor'));
 }
 public function test_provider_cannot_post_availability_for_someone_elses_listing():void{
  $payload=['listing_id'=>1,'starts_at'=>now()->addDays(30)->toIso8601String(),'ends_at'=>now()->addDays(31)->toIso8601String(),'amount_minor'=>100000,'capacity'=>2];
  try{(new PlaceController)->ownSlotSave(Request::create('/','POST',$payload));$this->fail('Non-owner wrote availability.');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(404,$e->getStatusCode());}
  auth('app_users')->setUser(Users::find(2));
  $result=(new PlaceController)->ownSlotSave(Request::create('/','POST',$payload));
  $this->assertTrue($result->getData(true)['status']);$this->assertSame(2,DB::table('place_slots')->count());
 }
 public function test_paid_obligations_and_reserved_host_payouts_are_not_discarded():void{
  $this->buy('reservation');
  try{\App\Services\AccountDeletion::delete(2);$this->fail('Paid host obligations deleted.');}catch(ValidationException $e){$this->assertNotNull(Users::find(2));}
  DB::table('creator_sales')->update(['status'=>'reserved','withdrawal_id'=>'in-progress']);
  $cancel=(new PlaceController)->cancel(Request::create('/','POST',['id'=>1]));
  $this->assertFalse($cancel->getData(true)['status']);$this->assertSame(400000,(int)DB::table('cash_wallets')->value('balance_minor'));$this->assertSame('paid',DB::table('place_reservations')->value('payment_status'));
 }
 public function test_wrong_quote_and_booked_slot_edits_fail_without_partial_changes():void{
  $response=(new CommerceController)->purchase(Request::create('/','POST',['kind'=>'reservation','item_id'=>'1','currency_code'=>'UGX','expected_amount_minor'=>999,'idempotency_key'=>(string)Str::uuid()]));
  $this->assertFalse($response->getData(true)['status']);$this->assertSame(0,DB::table('commerce_orders')->count());
  try{(new PlaceController)->slotSave(Request::create('/','POST',['id'=>1,'listing_id'=>1,'starts_at'=>now()->addDays(22)->toIso8601String(),'ends_at'=>now()->addDays(23)->toIso8601String(),'amount_minor'=>100000,'capacity'=>5]));$this->fail('Booked slot changed.');}catch(ValidationException $e){$this->assertSame(1,(int)DB::table('place_slots')->where('id',1)->value('capacity'));}
 }
 public function test_suspending_one_category_withdraws_only_that_service():void{
  DB::table('earner_accounts')->insert(['user_id'=>2,'status'=>'approved','note'=>'Host and event organizer']);
  $service=DB::table('earner_services')->where('user_id',2)->where('category','airstay')->first();
  (new EarningsController)->account(Request::create('/','POST',['user_id'=>2,'service_id'=>$service->id,'status'=>'suspended','note'=>'Stay approval requires renewed documents.']));
  $this->assertSame(0,(int)DB::table('place_listings')->value('published'));$this->assertSame(1,(int)DB::table('experiences')->value('published'));$this->assertSame('approved',DB::table('earner_accounts')->where('user_id',2)->value('status'));
 }
 public function test_admin_operation_pages_render_and_keep_non_admins_out():void{
  (new EarningsController)->apply(Request::create('/','POST',['note'=>'I offer accommodation and community events.','reason'=>'I operate a venue and have experience hosting guests.','categories'=>['airstay','events']]));
  $this->buy('ticket');
  foreach(['airstay-admin','places-admin','experiences-admin','experience-tickets','payment-operations','short-video-moderation','earning-applications','earnings-admin'] as $path){
   $response=$this->withSession(['user_name'=>'admin','user_type'=>1])->get('/'.$path)->assertOk();
   if(getenv('KETUA_CAPTURE_UI')==='1')file_put_contents('/tmp/ketua-explore-ui-'.$path.'.html',$response->getContent());
  }
  $this->withSession(['user_name'=>'viewer','user_type'=>2])->get('/experience-tickets')->assertForbidden();
  $this->withSession(['user_name'=>'viewer','user_type'=>2])->post('/users/moderation',['user_id'=>2,'action'=>'ban','note'=>'Unauthorized action'])->assertForbidden();
 }
 public function test_host_withdrawal_preserves_the_sale_share_and_requires_final_admin_review():void{
  $this->buy('reservation');
  DB::table('earner_accounts')->insert(['user_id'=>2,'status'=>'approved','note'=>'Approved accommodation provider']);
  DB::table('creator_sales')->update(['created_at'=>now()->subDays(8),'service_ends_at'=>now()->subDay()]);
  DB::table('earning_policy')->update(['host_creator_bps'=>5000]);
  (new EarningsController)->release(Request::create('/','POST',['sale_id'=>1,'kind'=>'content']));
  $this->assertSame(80000,(int)DB::table('creator_sales')->value('net_minor'));
  auth('app_users')->setUser(Users::find(2));
  $request=(new EarningsController)->request(Request::create('/','POST',['expected_amount_minor'=>80000,'request_key'=>(string)Str::uuid(),'currency_code'=>'UGX','method'=>'mobile_money','destination'=>'+256700000002']));
  $this->assertTrue($request->getData(true)['status']);$withdrawal=$request->getData(true)['id'];
  (new EarningsController)->review(Request::create('/','POST',['id'=>$withdrawal,'action'=>'approve','note'=>'Funding and service delivery checked.']));
  $this->assertSame('approved',DB::table('earning_withdrawals')->value('status'));
  (new EarningsController)->review(Request::create('/','POST',['id'=>$withdrawal,'action'=>'paid','note'=>'External payment receipt verified.','payment_reference'=>'fixture-external-reference']));
  $this->assertSame('paid',DB::table('creator_sales')->value('status'));$this->assertSame('paid',DB::table('earning_withdrawals')->value('status'));
 }
 public function test_an_unrelated_approved_category_does_not_unlock_suspended_host_earnings():void{
  $this->buy('reservation');DB::table('creator_sales')->update(['created_at'=>now()->subDays(8),'service_ends_at'=>now()->subDay(),'status'=>'available','net_minor'=>80000]);
  $this->assertSame(80000,(int)\App\Services\Earnings::eligible(2,'UGX')->sum('net_minor'));
  DB::table('earner_services')->where('user_id',2)->where('category','airstay')->update(['status'=>'suspended']);
  $this->assertSame(0,(int)\App\Services\Earnings::eligible(2,'UGX')->sum('net_minor'));
  $this->assertSame('approved',DB::table('earner_services')->where('user_id',2)->where('category','spa')->value('status'));
 }
}
