<?php
namespace Tests\Feature;
use App\Http\Controllers\{PlaceController,CommerceController,ExperienceController,ProviderOperationsController,ChatController};
use App\Models\Users;
use App\Services\{DiscoveryRadius,ReservationHolds};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SignedInReliabilityTest extends ExploreOperationsFixture {
    protected function setUp():void {
        parent::setUp();
        (require database_path('migrations/2026_10_30_210000_mobile_reliability.php'))->up();
    }
    public function test_expired_unpaid_confirmation_releases_capacity_and_cannot_charge():void {
        DB::table('place_reservations')->where('id',1)->update(['payment_due_at'=>now()->subMinute()]);
        $slots=(new PlaceController)->slots(1)->getData(true);
        $this->assertSame(1,(int)$slots['data'][0]['remaining']);
        $response=(new CommerceController)->purchase(Request::create('/','POST',['kind'=>'reservation','item_id'=>'1','currency_code'=>'UGX','expected_amount_minor'=>100000,'idempotency_key'=>(string)Str::uuid()]));
        $this->assertFalse($response->getData(true)['status']);
        $this->assertSame(500000,(int)DB::table('cash_wallets')->value('balance_minor'));
        $this->assertSame(1,ReservationHolds::expire());
        $this->assertSame('expired',DB::table('place_reservations')->value('status'));
    }
    public function test_migration_grace_and_paid_inventory_are_preserved():void {
        $this->assertTrue(\Carbon\Carbon::parse(DB::table('place_reservations')->value('payment_due_at'))->isFuture());
        DB::table('place_reservations')->update(['payment_status'=>'paid','payment_due_at'=>now()->subDay()]);
        $this->assertSame(0,ReservationHolds::expire());
        $this->assertSame(0,(int)(new PlaceController)->slots(1)->getData(true)['data'][0]['remaining']);
    }
    public function test_confirmation_deadline_is_not_extended_by_repeated_review():void {
        DB::table('place_reservations')->update(['status'=>'requested','payment_due_at'=>null]);
        $r=Request::create('/','POST',['id'=>1,'status'=>'confirmed']);
        (new PlaceController)->review($r);$due=DB::table('place_reservations')->value('payment_due_at');
        $this->assertNotNull($due);
        (new PlaceController)->review($r);$this->assertSame($due,DB::table('place_reservations')->value('payment_due_at'));
    }
    private function eventPayload():array {return ['title'=>'Provider workshop','category'=>'event','description'=>'An original local workshop.','venue'=>'Kampala','starts_at'=>now()->addDays(4)->toIso8601String(),'ends_at'=>now()->addDays(5)->toIso8601String(),'currency_code'=>'UGX','amount_minor'=>2000,'capacity'=>12,'request_key'=>(string)Str::uuid()];}
    public function test_provider_submission_replay_does_not_duplicate_and_changed_payload_is_rejected():void {
        auth('app_users')->setUser(Users::find(2));$payload=$this->eventPayload();
        $controller=new ExperienceController;
        $first=$controller->submit(Request::create('/','POST',$payload))->getData(true);
        $again=$controller->submit(Request::create('/','POST',$payload))->getData(true);
        $this->assertSame($first,$again);$this->assertSame(2,DB::table('experiences')->count());
        $payload['title']='Different event';
        try{$controller->submit(Request::create('/','POST',$payload));$this->fail('Changed request accepted.');}catch(ValidationException $e){$this->assertArrayHasKey('request_key',$e->errors());}
    }
    public function test_provider_edit_requires_ownership_and_separate_publication_review():void {
        auth('app_users')->setUser(Users::find(2));
        $payload=$this->eventPayload()+['id'=>1];
        (new ExperienceController)->submit(Request::create('/','POST',$payload));
        $event=DB::table('experiences')->find(1);$this->assertSame('pending',$event->review_status);$this->assertSame(0,(int)$event->published);
        auth('app_users')->setUser(Users::find(1));
        try{(new ProviderOperationsController)->withdraw(Request::create('/','POST',['kind'=>'event','id'=>1]));$this->fail('Non-owner withdrew event.');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(404,$e->getStatusCode());}
    }
    public function test_issued_tickets_prevent_provider_edits_and_withdrawal():void {
        DB::table('experience_tickets')->insert(['experience_id'=>1,'user_id'=>1,'status'=>'confirmed','ticket_code'=>(string)Str::uuid()]);auth('app_users')->setUser(Users::find(2));
        try{(new ExperienceController)->submit(Request::create('/','POST',$this->eventPayload()+['id'=>1]));$this->fail('Sold event edited.');}catch(ValidationException $e){$this->assertArrayHasKey('id',$e->errors());}
        try{(new ProviderOperationsController)->withdraw(Request::create('/','POST',['kind'=>'event','id'=>1]));$this->fail('Sold event withdrawn.');}catch(ValidationException $e){$this->assertArrayHasKey('id',$e->errors());}
        $this->assertSame(1,(int)DB::table('experiences')->value('published'));
    }
    public function test_provider_slot_toggle_protects_bookings_and_allows_unbooked_inventory():void {
        auth('app_users')->setUser(Users::find(2));$controller=new ProviderOperationsController;
        try{$controller->availability(Request::create('/','POST',['id'=>1,'enabled'=>false]));$this->fail('Booked slot disabled.');}catch(ValidationException $e){$this->assertArrayHasKey('slot',$e->errors());}
        DB::table('place_reservations')->update(['status'=>'cancelled']);
        $this->assertTrue($controller->availability(Request::create('/','POST',['id'=>1,'enabled'=>false]))->getData(true)['status']);
        $this->assertSame(0,(int)DB::table('place_slots')->value('enabled'));
    }
    public function test_local_discovery_respects_radius_and_accepts_zero_coordinates():void {
        $pdo=DB::connection()->getPdo();foreach(['SIN'=>'sin','COS'=>'cos','ASIN'=>'asin','SQRT'=>'sqrt'] as $name=>$fn)$pdo->sqliteCreateFunction($name,fn($x)=>$fn((float)$x),1);
        $pdo->sqliteCreateFunction('RADIANS',fn($x)=>deg2rad((float)$x),1);$pdo->sqliteCreateFunction('POWER',fn($x,$y)=>pow((float)$x,(float)$y),2);$pdo->sqliteCreateFunction('LEAST',fn($x,$y)=>min($x,$y),2);
        DB::table('users')->where('id',1)->update(['lattitude'=>'0','longitude'=>'0']);DB::table('users')->where('id',2)->update(['lattitude'=>'0.1','longitude'=>'0.1']);
        $viewer=Users::find(1);$this->assertSame([2],DiscoveryRadius::apply(Users::where('id','!=',1),$viewer,25)->pluck('id')->all());
        DB::table('users')->where('id',2)->update(['lattitude'=>'40','longitude'=>'30']);$this->assertSame([],DiscoveryRadius::apply(Users::where('id','!=',1),$viewer,25)->pluck('id')->all());
        $viewer->lattitude=null;$this->assertSame(0,DiscoveryRadius::apply(Users::query(),$viewer,25)->count());
    }
    public function test_party_tonight_uses_kampala_night_boundary_before_six():void {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-30 01:00:00','Africa/Kampala'));
        DB::table('experiences')->delete();
        foreach([['id'=>2,'title'=>'This night','starts_at'=>'2026-10-29 23:00:00','ends_at'=>'2026-10-30 02:00:00'],['id'=>3,'title'=>'Next night','starts_at'=>'2026-10-30 18:00:00','ends_at'=>'2026-10-30 23:00:00']] as $row)DB::table('experiences')->insert($row+['category'=>'party','description'=>'Party','venue'=>'Kampala','currency_code'=>'UGX','amount_minor'=>0,'capacity'=>20,'published'=>1,'is_demo'=>0,'review_status'=>'approved']);
        $data=(new ExperienceController)->index(Request::create('/','GET',['category'=>'party','tonight'=>1]))->getData(true);
        $this->assertSame([2],array_column($data['data'],'id'));$this->travelBack();
    }
    public function test_completed_paid_bookings_do_not_permanently_lock_provider_listing_edits():void {
        DB::table('place_reservations')->update(['payment_status'=>'paid']);
        DB::table('place_slots')->update(['starts_at'=>now()->subDays(2),'ends_at'=>now()->subDay()]);
        auth('app_users')->setUser(Users::find(2));
        $payload=(array)DB::table('place_listings')->find(1);$payload['title']='Updated stay title';$payload['request_key']=(string)Str::uuid();
        $response=(new ProviderOperationsController)->place(Request::create('/','POST',$payload))->getData(true);
        $this->assertTrue($response['status']);$this->assertSame('pending',DB::table('place_listings')->value('status'));
        $this->assertSame('paid',DB::table('place_reservations')->value('payment_status'));
    }
    private function chatSchema():void {
        (require database_path('migrations/2026_10_09_100000_create_chat_tables.php'))->up();
        (require database_path('migrations/2026_10_10_080006_chat_history_visibility.php'))->up();
        DB::statement('ALTER TABLE messages ADD COLUMN reply_to_id INTEGER');
    }
    public function test_chat_sync_reports_deleted_older_messages_and_enforces_participation():void {
        $this->chatSchema();DB::table('conversations')->insert(['conversation_id'=>'1_2','user_a'=>1,'user_b'=>2,'created_at'=>now(),'updated_at'=>now()]);
        for($i=1;$i<=60;$i++)DB::table('messages')->insert(['id'=>$i,'conversation_id'=>'1_2','sender_id'=>2,'receiver_id'=>1,'body'=>'Fixture','is_deleted'=>$i===1?1:0,'created_at'=>now(),'updated_at'=>now()]);
        $r=(new ChatController)->messages(Request::create('/','POST',['conversation_id'=>'1_2','known_ids'=>'1,2,60']))->getData(true);
        $this->assertSame([1],$r['removed_ids']);$this->assertCount(50,$r['data']);
        $this->assertSame(403,(new ChatController)->messages(Request::create('/','POST',['conversation_id'=>'2_3','known_ids'=>'1']))->getStatusCode());
    }
    public function test_conversation_cursor_is_bounded_and_does_not_duplicate_rows():void {
        $this->chatSchema();
        for($i=2;$i<=61;$i++){
            if($i>2)DB::table('users')->insert(['id'=>$i]);
            DB::table('conversations')->insert(['id'=>$i,'conversation_id'=>'1_'.$i,'user_a'=>1,'user_b'=>$i,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('messages')->insert(['conversation_id'=>'1_'.$i,'sender_id'=>$i,'receiver_id'=>1,'body'=>'Fixture','created_at'=>'2026-11-02 22:48:00','updated_at'=>now()]);
        }
        $controller=new ChatController;$first=$controller->conversations(Request::create('/','POST'))->getData(true);
        $next=$controller->conversations(Request::create('/','POST',['cursor'=>$first['next_cursor']]))->getData(true);
        $this->assertCount(50,$first['data']);$this->assertTrue($first['has_more']);$this->assertCount(10,$next['data']);$this->assertFalse($next['has_more']);
        $this->assertSame([],array_intersect(array_column($first['data'],'conversation_id'),array_column($next['data'],'conversation_id')));
        $this->assertSame(1,$first['data'][0]['unread_count']);
        $this->assertSame('2026-11-02T22:48:00+00:00',$first['data'][0]['last_message_at']);
        $this->assertSame('2026-11-03',\Carbon\Carbon::parse($first['data'][0]['last_message_at'])->timezone('Africa/Kampala')->toDateString());
    }
}
