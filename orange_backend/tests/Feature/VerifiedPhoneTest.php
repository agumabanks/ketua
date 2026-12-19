<?php
namespace Tests\Feature;
use App\Http\Controllers\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,DB,Schema};
use Illuminate\Database\Schema\Blueprint;

class VerifiedPhoneTest extends ProfileFixture
{
    private function token(string $number, ?int $authTime = null, string $provider = 'phone'): string
    {
        $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key,$private);
        $public=openssl_pkey_get_details($key)['key'];
        config(['ketua.firebase_project_id'=>'audit-project']);
        Cache::put('firebase.securetoken.certificates',['fixture'=>$public],now()->addMinutes(5));
        return \Firebase\JWT\JWT::encode(['iss'=>'https://securetoken.google.com/audit-project','aud'=>'audit-project','sub'=>'verified-provider-fixture','exp'=>time()+600,'iat'=>time(),'auth_time'=>$authTime ?? time(),'firebase'=>['sign_in_provider'=>$provider],'phone_number'=>$number],$private,'RS256','fixture');
    }
    private function request(string $token): Request
    {
        return Request::create('/','POST',['phone'=>'+256700000001','fullname'=>'Verified fixture','password'=>'test-password-1234','password_confirmation'=>'test-password-1234','id_token'=>$token]);
    }
    public function test_password_recovery_requires_fresh_matching_sms_and_revokes_sessions(): void
    {
        foreach (['password','firebase_uid','phone_verified_at','device_token'] as $column) Schema::table('users',fn(Blueprint $t)=>$t->string($column)->nullable());
        DB::statement('CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, tokenable_type TEXT, tokenable_id INTEGER, name TEXT, token TEXT, abilities TEXT, last_used_at TEXT, expires_at TEXT, created_at TEXT, updated_at TEXT)');
        $number='+256700000001';
        DB::table('users')->where('id',2)->update(['identity'=>'phone:'.hash('sha256',$number),'password'=>\Illuminate\Support\Facades\Hash::make('old-password')]);
        $user=\App\Models\Users::find(2);$user->createToken('old');
        $controller=new AuthController();
        foreach ([$this->token('+256700000002'),$this->token($number,time()-601),$this->token($number,null,'google.com')] as $token) {
            $this->assertSame(422,$controller->resetPhonePassword($this->request($token))->getStatusCode());
            $this->assertSame(1,$user->tokens()->count());
        }
        $response=$controller->resetPhonePassword($this->request($this->token($number)));
        $this->assertTrue($response->getData(true)['status']);
        $this->assertSame(0,$user->tokens()->count());
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('test-password-1234',$user->fresh()->password));
        DB::statement('CREATE TABLE appdata (id INTEGER PRIMARY KEY, new_user_free_coins INTEGER)');
        $oldProvider=$controller->register(Request::create('/','POST',['id_token'=>$this->token($number,time()-30)]));
        $this->assertSame(401,$oldProvider->getStatusCode());
        $this->assertSame(0,$user->tokens()->count());
        DB::table('users')->where('id',2)->update(['is_block'=>1]);
        $this->assertSame(403,$controller->resetPhonePassword($this->request($this->token($number)))->getStatusCode());
    }

    public function test_push_registration_transfers_installation_ownership(): void
    {
        Schema::table('users',fn(Blueprint $t)=>$t->string('device_token')->nullable());
        $token=str_repeat('installation-token',3);
        DB::table('users')->where('id',2)->update(['device_token'=>$token]);
        $controller=new \App\Http\Controllers\NotificationController();
        $controller->deviceToken(Request::create('/','POST',['token'=>$token]));
        $this->assertNull(DB::table('users')->where('id',2)->value('device_token'));
        $this->assertSame($token,DB::table('users')->where('id',1)->value('device_token'));
        auth('app_users')->setUser(\App\Models\Users::find(2));
        $controller->deviceToken(Request::create('/','POST',['token'=>$token]));
        $this->assertNull(DB::table('users')->where('id',1)->value('device_token'));
    }

    public function test_lookup_normalizes_formatting_and_rejects_non_string_input(): void
    {
        $controller = new AuthController();
        DB::table('users')->where('id', 2)->update(['identity'=>'phone:'.hash('sha256', '+256700000001')]);
        $response = $controller->resolvePhone(Request::create('/', 'POST', ['phone'=>'+256 (700) 000-001']));
        $this->assertSame('password', $response->getData(true)['next']);
        foreach ([['bad'], null, '0700000001', '+123'] as $phone) {
            $this->assertSame(422, $controller->resolvePhone(Request::create('/', 'POST', ['phone'=>$phone]))->getStatusCode());
            $this->assertSame(422, $controller->loginPhone(Request::create('/', 'POST', ['phone'=>$phone]))->getStatusCode());
            $this->assertSame(422, $controller->registerPhone(Request::create('/', 'POST', ['phone'=>$phone]))->getStatusCode());
        }
    }

    public function test_phone_login_checks_password_and_block_status(): void
    {
        Schema::table('users', function (Blueprint $t) { $t->string('password')->nullable(); $t->string('device_token')->nullable(); });
        DB::statement('CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, tokenable_type TEXT, tokenable_id INTEGER, name TEXT, token TEXT, abilities TEXT, last_used_at TEXT, expires_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::table('users')->where('id', 2)->update(['identity'=>'phone:'.hash('sha256', '+256700000001'), 'password'=>\Illuminate\Support\Facades\Hash::make('correct-password')]);
        $controller = new AuthController();
        $request = fn($password) => Request::create('/', 'POST', ['phone'=>'+256700000001', 'password'=>$password]);
        $this->assertFalse($controller->loginPhone($request('wrong'))->getData(true)['status']);
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertTrue($controller->loginPhone($request('correct-password'))->getData(true)['status']);
        $this->assertSame('+256700000001', \App\Models\Users::find(2)->phone_number);
        DB::table('users')->where('id', 2)->update(['is_block'=>1]);
        $this->assertFalse($controller->loginPhone($request('correct-password'))->getData(true)['status']);
        $this->assertSame(1, DB::table('personal_access_tokens')->count());
    }

    public function test_a_signed_token_for_a_different_number_cannot_claim_the_requested_number(): void
    {
        $response=(new AuthController())->registerPhone($this->request($this->token('+256700000002')));
        $this->assertSame(422,$response->getStatusCode());
        $this->assertSame(2,DB::table('users')->count());
    }
    public function test_matching_verified_number_creates_an_account_without_identity_badge(): void
    {
        Schema::table("users",fn(Blueprint $t)=>$t->timestamps());
        foreach (['name','email','password','firebase_uid','phone_verified_at','device_token','device_type','login_type'] as $column) Schema::table('users',fn(Blueprint $t)=>$t->string($column)->nullable());
        foreach (['total_collected','coins','can_go_live'] as $column) Schema::table('users',fn(Blueprint $t)=>$t->integer($column)->default(0));
        DB::statement('CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, tokenable_type TEXT, tokenable_id INTEGER, name TEXT, token TEXT, abilities TEXT, last_used_at TEXT, expires_at TEXT, created_at TEXT, updated_at TEXT)');
        $response=(new AuthController())->registerPhone($this->request($this->token('+256700000001')));
        $this->assertTrue($response->getData(true)['status']);
        $user=DB::table('users')->orderByDesc('id')->first();
        $this->assertNotNull($user->phone_verified_at);
        $this->assertSame(0,$user->is_verified);
        $this->assertSame('verified-provider-fixture',$user->firebase_uid);
        $this->assertSame('+256700000001',\App\Models\Users::find($user->id)->phone_number);
        $this->assertNotSame('+256700000001',$user->phone_number);
        $this->assertArrayNotHasKey('phone_number',$response->getData(true)['data']);
        $this->assertNotNull(DB::table('personal_access_tokens')->value('expires_at'));
        DB::statement('CREATE TABLE appdata (id INTEGER PRIMARY KEY, new_user_free_coins INTEGER)');
        $exchange = (new AuthController())->register(Request::create('/', 'POST', ['id_token'=>$this->token('+256700000001')]));
        $this->assertTrue($exchange->getData(true)['status']);
        $this->assertFalse($exchange->getData(true)['is_new']);
        $this->assertSame($user->id, $exchange->getData(true)['data']['id']);
        $this->assertSame(3, DB::table('users')->count());
    }
}
