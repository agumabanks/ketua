<?php
namespace Tests\Feature;
use App\Http\Controllers\{LoginController, AuthController};
use App\Http\Middleware\AuthenticateAppUser;
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Hash, RateLimiter};

class AdminAndSessionTest extends ProfileFixture
{
    public function test_successful_admin_login_rotates_the_session_and_logout_invalidates_it(): void
    {
        DB::statement('CREATE TABLE admin_user (id INTEGER PRIMARY KEY, user_name TEXT, user_password TEXT, user_type INTEGER)');
        DB::table('admin_user')->insert(['id'=>1,'user_name'=>'audit-admin','user_password'=>Hash::make('secret-test-password'),'user_type'=>1]);
        $session = app('session')->driver(); $session->start();
        $before = $session->getId();
        $request = Request::create('/loginForm','POST',['user_name'=>'audit-admin','user_password'=>'secret-test-password']);
        $request->setLaravelSession($session);
        $response=(new LoginController())->checkLogin($request);
        $this->assertTrue($response->getData(true)['status']);
        $this->assertNotSame($before,$session->getId());
        $this->assertNull($session->get('user_name'));
        $this->assertSame(1,$session->get('admin_pending.id'));
        $this->assertTrue($response->getData(true)['mfa_required']);
        $authenticated=$session->getId();
        (new LoginController())->logout();
        $this->assertNull($session->get('user_name'));
        $this->assertNotSame($authenticated,$session->getId());
    }

    public function test_api_limit_uses_mobile_identity_even_when_default_web_guard_is_empty(): void
    {
        $request=Request::create('/api/chat/messages','POST',[],[],[],['REMOTE_ADDR'=>'192.0.2.10']);
        $request->setUserResolver(fn()=>null);
        $limit=RateLimiter::limiter('api');
        $first=$limit($request)->key;
        auth('app_users')->setUser(Users::find(2));
        $second=$limit($request)->key;
        $this->assertNotSame($first,$second);
    }

    public function test_legacy_token_receives_migration_expiry_and_other_sessions_can_be_revoked(): void
    {
        DB::statement('CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, tokenable_type TEXT, tokenable_id INTEGER, name TEXT, token TEXT, abilities TEXT, last_used_at TEXT, expires_at TEXT, created_at TEXT, updated_at TEXT)');
        $me=auth('app_users')->user();
        $current=$me->createToken('current'); $other=$me->createToken('other');
        $me->withAccessToken($current->accessToken);
        (new AuthenticateAppUser())->handle(Request::create('/api/auth/me','POST'),fn()=>true);
        $this->assertNotNull($current->accessToken->fresh()->expires_at);
        (new AuthController())->revokeSessions(Request::create('/','POST'));
        $this->assertSame(1,$me->tokens()->count());
        $this->assertNotNull($current->accessToken->fresh());
        $this->assertNull($other->accessToken->fresh());
    }
}
