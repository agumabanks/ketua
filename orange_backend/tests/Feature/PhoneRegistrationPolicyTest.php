<?php
namespace Tests\Feature;

use App\Http\Controllers\{AuthController, SettingController};
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Database\Schema\Blueprint;

class PhoneRegistrationPolicyTest extends ProfileFixture
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('CREATE TABLE appdata (id INTEGER PRIMARY KEY, sms_otp_enabled INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)');
        DB::table('appdata')->insert(['id'=>1,'sms_otp_enabled'=>1]);
    }

    private function registration(): Request
    {
        return Request::create('/', 'POST', [
            'phone'=>'+12025550199', 'fullname'=>'Registration fixture',
            'password'=>'fixture-password-123', 'password_confirmation'=>'fixture-password-123'
        ]);
    }

    public function test_enabled_policy_requires_sms_proof(): void
    {
        $controller = new AuthController();
        $this->assertTrue($controller->resolvePhone($this->registration())->getData(true)['sms_otp_enabled']);
        $this->assertSame(426, $controller->registerPhone($this->registration())->getStatusCode());
        $this->assertSame(2, DB::table('users')->count());
    }

    public function test_disabled_policy_registers_without_sms_and_keeps_number_unverified(): void
    {
        Schema::table("users",fn(Blueprint $t)=>$t->timestamps());
        foreach (['name','email','password','firebase_uid','phone_verified_at','device_token','device_type','login_type'] as $column) {
            Schema::table('users', fn(Blueprint $t) => $t->string($column)->nullable());
        }
        foreach (['total_collected','coins','can_go_live'] as $column) {
            Schema::table('users', fn(Blueprint $t) => $t->integer($column)->default(0));
        }
        DB::statement('CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, tokenable_type TEXT, tokenable_id INTEGER, name TEXT, token TEXT, abilities TEXT, last_used_at TEXT, expires_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::table('appdata')->update(['sms_otp_enabled'=>0]);
        $controller = new AuthController();
        $this->assertFalse($controller->resolvePhone($this->registration())->getData(true)['sms_otp_enabled']);
        $response = $controller->registerPhone($this->registration());
        $this->assertTrue($response->getData(true)['status']);
        $user = Users::where('identity', 'phone:'.hash('sha256', '+12025550199'))->firstOrFail();
        $this->assertNull($user->phone_verified_at);
        $this->assertNull($user->firebase_uid);
        $this->assertSame(0, (int)$user->is_verified);
        $this->assertSame(409, $controller->registerPhone($this->registration())->getStatusCode());
        $this->assertTrue($controller->loginPhone($this->registration())->getData(true)['status']);
        DB::table('appdata')->update(['sms_otp_enabled'=>1]);
        $this->assertSame(426, $controller->registerPhone($this->registration())->getStatusCode());
    }

    public function test_admin_can_save_toggle_and_partial_settings_preserve_it(): void
    {
        $controller = new SettingController();
        $response = $controller->updateAppdata(Request::create('/', 'POST', ['sms_otp_enabled'=>'0']));
        $this->assertTrue($response->getData(true)['status']);
        $this->assertSame(0, (int)DB::table('appdata')->value('sms_otp_enabled'));
        $this->assertSame(422, $controller->updateAppdata(Request::create('/', 'POST', ['sms_otp_enabled'=>'bad']))->getStatusCode());
        $controller->updateAppdata(Request::create('/', 'POST', []));
        $this->assertSame(0, (int)DB::table('appdata')->value('sms_otp_enabled'));
        $controller->updateAppdata(Request::create('/', 'POST', ['sms_otp_enabled'=>'1']));
        $this->assertSame(1, (int)DB::table('appdata')->value('sms_otp_enabled'));
    }
}
