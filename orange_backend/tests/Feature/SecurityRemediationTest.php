<?php
namespace Tests\Feature;
use App\Models\Users;
use App\Services\ProfileVisibility;
use App\Http\Middleware\AuthenticateAppUser;
use App\Http\Controllers\{PlaceController, AuthController};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

class SecurityRemediationTest extends ProfileFixture
{
    public function test_report_html_is_escaped_at_the_admin_output_boundary(): void
    {
        $process = new Process([PHP_BINARY, base_path('tests/fixtures/report_render.php')]);
        $process->mustRun();
        $row = json_decode($process->getOutput(),true)['data'][0];
        $this->assertStringNotContainsString('<b data-audit=', $row[4]);
        $this->assertStringContainsString('&lt;b', $row[4]);
    }

    public function test_both_block_directions_and_anonymous_are_hidden(): void
    {
        DB::table('users')->update(['dob'=>'1990-01-01']);
        $viewer = Users::find(1);
        $this->assertTrue(ProfileVisibility::allows($viewer, Users::find(2)));
        DB::table('users')->where('id',2)->update(['blocked_users'=>'1']);
        $this->assertFalse(ProfileVisibility::allows($viewer, Users::find(2)));
        DB::table('users')->where('id',2)->update(['blocked_users'=>null,'anonymous'=>1]);
        $this->assertFalse(ProfileVisibility::allows($viewer, Users::find(2)));
        DB::table('users')->where('id',2)->update(['anonymous'=>0]);
        $viewer->hidden_user_ids='2';
        $this->assertFalse(ProfileVisibility::allows($viewer, Users::find(2)));
    }

    public function test_incognito_invitation_allows_only_the_invited_viewer(): void
    {
        DB::table('users')->update(['dob'=>'1990-01-01']);
        DB::table('subscriptions')->insert(['user_id'=>2,'plan'=>'gold','status'=>'active']);
        DB::table('premium_usage')->insert(['user_id'=>2,'incognito'=>1]);
        $this->assertFalse(ProfileVisibility::allows(Users::find(1), Users::find(2)));
        DB::table('like_profiles')->insert(['my_user_id'=>2,'user_id'=>1,'star'=>0]);
        $this->assertTrue(ProfileVisibility::allows(Users::find(1), Users::find(2)));
    }

    public function test_incomplete_profile_keeps_setup_but_cannot_message(): void
    {
        $middleware = new AuthenticateAppUser();
        $response = $middleware->handle(Request::create('/api/chat/send','POST'),fn()=>true);
        $this->assertSame(403,$response->getStatusCode());
        $this->assertSame('profile_required',$response->getData(true)['code']);
        $this->assertTrue($middleware->handle(Request::create('/api/updateProfile','POST'),fn()=>true));
    }

    public function test_unproved_phone_signup_is_rejected_without_creating_a_user(): void
    {
        $response = (new AuthController())->registerPhone(Request::create('/','POST',['phone'=>'+256700000001','fullname'=>'Test person','password'=>'test-password-1234','password_confirmation'=>'test-password-1234']));
        $this->assertSame(426,$response->getStatusCode());
        $this->assertSame(2,Users::count());
    }

    public function test_number_resolution_returns_only_the_required_auth_step(): void
    {
        $controller = new AuthController();
        $number='+256700000001';
        $before=$controller->resolvePhone(Request::create('/','POST',['phone'=>$number]))->getData(true);
        DB::table('users')->where('id',2)->update(['identity'=>'phone:'.hash('sha256',$number)]);
        $after=$controller->resolvePhone(Request::create('/','POST',['phone'=>$number]))->getData(true);
        $this->assertSame(['status'=>true,'next'=>'register','can_register'=>true,'sms_otp_enabled'=>true],$before);
        $this->assertSame(['status'=>true,'next'=>'password','can_register'=>false,'sms_otp_enabled'=>true],$after);
    }

    public function test_past_or_disabled_slot_cannot_be_confirmed(): void
    {
        DB::statement('CREATE TABLE place_listings (id INTEGER PRIMARY KEY, published INTEGER, status TEXT, title TEXT)');
        DB::statement('CREATE TABLE place_reservations (id INTEGER PRIMARY KEY, listing_id INTEGER, user_id INTEGER, status TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE place_slots (id INTEGER PRIMARY KEY, listing_id INTEGER, starts_at TEXT, enabled INTEGER)');
        DB::statement('CREATE TABLE place_reservation_slots (reservation_id INTEGER, slot_id INTEGER)');
        DB::table('place_listings')->insert(['id'=>1,'published'=>1,'status'=>'approved']);
        DB::table('place_reservations')->insert(['id'=>1,'listing_id'=>1,'user_id'=>1,'status'=>'requested','created_at'=>now()->subHour()]);
        DB::table('place_slots')->insert(['id'=>1,'listing_id'=>1,'enabled'=>1,'starts_at'=>now()->subMinute()]);
        DB::table('place_reservation_slots')->insert(['reservation_id'=>1,'slot_id'=>1]);
        try { (new PlaceController())->review(Request::create('/','POST',['id'=>1,'status'=>'confirmed'])); $this->fail('Past slot was confirmed'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('status',$e->errors()); }
        $this->assertSame('requested',DB::table('place_reservations')->value('status'));
    }
}
