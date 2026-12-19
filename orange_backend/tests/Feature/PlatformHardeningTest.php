<?php

namespace Tests\Feature;

use App\Models\{Admin, AdminSecurity, Users};
use App\Services\{AdminMfa, MobileTokens};
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\{Crypt, DB, Hash, RateLimiter};
use PragmaRX\Google2FA\Google2FA;

class PlatformHardeningTest extends ProfileFixture
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['security.admin_mfa_required' => true]);
        DB::statement('CREATE TABLE admin_user (id INTEGER PRIMARY KEY, user_name TEXT, user_password TEXT, user_type INTEGER)');
        DB::table('admin_user')->insert(['id'=>1, 'user_name'=>'security-admin', 'user_password'=>Hash::make('secure-test-password'), 'user_type'=>1]);
        (require database_path('migrations/2026_12_03_220000_create_admin_security_table.php'))->up();
    }

    private function passwordStep(): void
    {
        $this->postJson('/loginForm', ['user_name'=>'security-admin', 'user_password'=>'secure-test-password'])
            ->assertOk()->assertJson(['status'=>true, 'mfa_required'=>true])
            ->assertSessionMissing('user_name');
    }

    private function enroll(): array
    {
        $this->passwordStep();
        $this->get('/admin/mfa')->assertOk()->assertSee('Set up your authenticator');
        $secret = Crypt::decryptString(session('admin_setup_secret'));
        $code = (new Google2FA())->getCurrentOtp($secret);
        $response = $this->post('/admin/mfa', ['code'=>$code]);
        $response->assertOk()->assertSee('Save your recovery codes')->assertSessionHas('admin_mfa_verified', true);
        preg_match_all('/<code>([a-f0-9]{10}-[a-f0-9]{10})<\/code>/', $response->getContent(), $matches);
        $this->assertCount(10, $matches[1]);
        return [$secret, $code, $matches[1]];
    }

    public function test_password_alone_does_not_authorize_admin_or_skip_enrollment(): void
    {
        $this->passwordStep();
        $this->get('/index')->assertRedirect('/admin/login');
        $this->get('/admin/mfa')->assertOk()->assertSee('Set up your authenticator');
        $this->post('/admin/mfa', ['code'=>'wrong-code'])->assertSessionHasErrors('code');
        $this->assertSame(0, AdminSecurity::count());
        $this->assertNull(session('user_name'));
    }

    public function test_setup_encrypts_secret_and_codes_and_only_then_authorizes_admin(): void
    {
        [$secret, $code, $codes] = $this->enroll();
        $row = DB::table('admin_security')->first();
        $this->assertNotSame($secret, $row->secret);
        foreach ($codes as $recovery) $this->assertStringNotContainsString($recovery, $row->recovery_hashes);
        $this->assertTrue(AdminMfa::verified(request()));
        $this->assertNull(session('admin_pending'));
        $this->assertNull(session('admin_setup_secret'));
        $this->assertSame('security-admin', session('user_name'));
    }

    public function test_authenticator_codes_cannot_be_replayed_and_recovery_codes_work_only_once(): void
    {
        [$secret, $code, $codes] = $this->enroll();
        $this->post('/logout')->assertRedirect('/admin/login');
        $this->passwordStep();
        $this->get('/admin/mfa')->assertOk()->assertSee('Verify your sign-in')->assertDontSee($secret);
        $this->post('/admin/mfa', ['code'=>$code])->assertSessionHasErrors('code');
        $this->post('/admin/mfa', ['code'=>$codes[0]])->assertRedirect('/index');
        $this->assertCount(9, AdminSecurity::find(1)->recovery_hashes);
        $this->post('/logout');
        $this->passwordStep();
        $this->post('/admin/mfa', ['code'=>$codes[0]])->assertSessionHasErrors('code');
        $this->assertNull(session('user_name'));
    }

    public function test_expired_password_challenge_and_old_password_cannot_complete_mfa(): void
    {
        $this->passwordStep();
        $this->withSession(['admin_pending'=>['id'=>1, 'at'=>time()-301, 'password'=>hash('sha256', Admin::find(1)->user_password)]])
            ->get('/admin/mfa')->assertRedirect('/admin/login');
        $this->passwordStep();
        DB::table('admin_user')->where('id', 1)->update(['user_password'=>Hash::make('changed-password')]);
        $this->get('/admin/mfa')->assertRedirect('/admin/login');
    }

    public function test_legacy_admin_sessions_are_rejected_and_password_change_invalidates_mfa_session(): void
    {
        $this->withSession(['user_name'=>'security-admin', 'user_type'=>1])->get('/index')->assertRedirect('/admin/login');
        $this->enroll();
        DB::table('admin_user')->where('id', 1)->update(['user_password'=>Hash::make('changed-password')]);
        $this->get('/index')->assertRedirect('/admin/login')->assertSessionMissing('user_name');
    }

    public function test_challenge_cannot_be_visited_without_password_and_is_rate_limited(): void
    {
        $this->get('/admin/mfa')->assertRedirect('/admin/login');
        $this->post('/admin/mfa', ['code'=>'123456'])->assertRedirect('/admin/login');
        $this->passwordStep();
        $this->get('/admin/mfa');
        for ($i=0; $i<5; $i++) $this->postJson('/admin/mfa', ['code'=>'bad'])->assertUnprocessable();
        $this->postJson('/admin/mfa', ['code'=>'bad'])->assertStatus(429);
    }

    public function test_replacing_the_authenticator_revokes_existing_verified_sessions(): void
    {
        $this->enroll();
        $security = AdminSecurity::find(1);
        $security->secret = (new Google2FA())->generateSecretKey();
        $security->save();
        $this->get('/index')->assertRedirect('/admin/login')->assertSessionMissing('user_name');
    }

    public function test_admin_mutations_reject_get_and_csrf_exceptions_are_empty(): void
    {
        foreach (['logout', 'deleteStoryFromWeb', 'deleteUserImage/1', 'deletePackage/1',
            'changeFromDatingAppToLivestreamApp/0', 'changeFromSocialMedia/0', 'includeFakeUserInMatching/0'] as $path) {
            $this->get('/'.$path)->assertStatus(405);
        }
        $middleware = new class(app(), app('encrypter')) extends VerifyCsrfToken {
            protected function runningUnitTests() { return false; }
        };
        $session = app('session')->driver();
        $session->start(); $session->put('_token', 'valid-session-token');
        foreach (['loginForm', 'forgotPasswordForm', 'logout', 'admin/mfa', 'deletePackage/1'] as $path) {
            $request = Request::create('/'.$path, 'POST', ['_token'=>'wrong']);
            $request->setLaravelSession($session);
            try { $middleware->handle($request, fn()=>response('unexpected')); $this->fail('Missing CSRF rejected for '.$path); }
            catch (TokenMismatchException $e) { $this->assertTrue(true); }
        }
    }

    public function test_csp_has_per_response_nonce_and_preserves_stricter_policies(): void
    {
        $first = $this->get('/admin/login')->assertOk();
        $second = $this->get('/admin/login')->assertOk();
        $policy = $first->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src-attr 'none'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringNotContainsString("script-src 'unsafe-inline'", $policy);
        $this->assertNotSame($policy, $second->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $first->headers->get('X-Content-Type-Options'));
        $this->get('https://localhost/admin/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_mobile_tokens_expire_in_thirty_days_and_migration_never_extends_or_revives_tokens(): void
    {
        DB::statement('CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, tokenable_type TEXT, tokenable_id INTEGER, name TEXT, token TEXT, abilities TEXT, last_used_at TEXT, expires_at TEXT, created_at TEXT, updated_at TEXT)');
        $user = Users::find(1);
        $plain = MobileTokens::issue($user);
        $issued = $user->tokens()->first();
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $issued->expires_at->timestamp, 2);
        $long = $user->createToken('legacy', ['*'], now()->addYear())->accessToken;
        $short = $user->createToken('short', ['*'], now()->addDay())->accessToken;
        $expired = $user->createToken('expired', ['*'], now()->subDay())->accessToken;
        $never = $user->createToken('no-expiry')->accessToken;
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('security:limit-mobile-tokens'));
        $this->assertLessThanOrEqual(now()->addDays(30)->timestamp, $long->fresh()->expires_at->timestamp);
        $this->assertLessThanOrEqual(now()->addDays(30)->timestamp, $never->fresh()->expires_at->timestamp);
        $this->assertTrue($expired->fresh()->expires_at->isPast());
        $this->assertTrue($short->expires_at->equalTo($short->fresh()->expires_at));
        $this->assertStringNotContainsString($plain, DB::table('personal_access_tokens')->first()->token);
    }
}
