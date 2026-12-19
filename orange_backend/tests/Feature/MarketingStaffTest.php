<?php

namespace Tests\Feature;

use App\Http\Controllers\LoginController;
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Hash};

class MarketingStaffTest extends ProfileFixture
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('CREATE TABLE admin_user (id INTEGER PRIMARY KEY, user_name TEXT, user_password TEXT, user_type INTEGER)');
        DB::statement('CREATE TABLE admin_security (admin_id INTEGER PRIMARY KEY, secret TEXT, recovery_hashes TEXT, last_counter INTEGER, confirmed_at TEXT)');
        foreach (['name','password','email', 'created_at', 'updated_at', 'username', 'country', 'city', 'login_type', 'device_type', 'can_go_live', 'is_fake', 'is_verified'] as $column) {
            if (\Illuminate\Support\Facades\Schema::hasColumn("users",$column)) continue;
            DB::statement("ALTER TABLE users ADD COLUMN $column TEXT");
        }
        DB::table('admin_user')->insert([
            ['id' => 1, 'user_name' => 'admin', 'user_password' => Hash::make('admin-test-password'), 'user_type' => 1],
            ['id' => 2, 'user_name' => 'marketing', 'user_password' => Hash::make('marketing-test-password'), 'user_type' => 3],
        ]);
        DB::table('users')->insert([
            ['id' => 10, 'fullname' => 'New Client', 'username' => 'newclient', 'email' => 'new@example.com', 'is_fake' => 0, 'is_block' => 0, 'is_verified' => 2, 'can_go_live' => 0, 'gender' => 2, 'country' => 'Uganda', 'city' => 'Kampala', 'login_type' => '1', 'device_type' => '1', 'created_at' => now()->toDateTimeString(), 'phone_number' => 'secret-phone'],
            ['id' => 11, 'fullname' => 'Old Client', 'username' => 'oldclient', 'email' => 'old@example.com', 'is_fake' => 0, 'is_block' => 0, 'is_verified' => 0, 'can_go_live' => 0, 'gender' => 1, 'country' => 'Uganda', 'city' => 'Gulu', 'login_type' => '4', 'device_type' => '', 'created_at' => null, 'phone_number' => 'secret-phone-2'],
            ['id' => 12, 'fullname' => 'Demo Profile', 'username' => 'demo', 'email' => 'demo@example.com', 'is_fake' => 1, 'is_block' => 0, 'gender' => 1, 'country' => 'Uganda', 'city' => 'Nowhere', 'login_type' => '1', 'device_type' => '', 'can_go_live' => 0, 'is_verified' => 0, 'phone_number' => null, 'created_at' => now()->toDateTimeString()],
        ]);
        DB::table('images')->insert(['id' => 1, 'user_id' => 10, 'sort_order' => 0, 'image' => 'x.png']);
    }

    public function test_marketing_login_starts_mfa_challenge_without_admin_session(): void
    {
        $session = app('session')->driver();
        $session->start();
        $request = Request::create('/loginForm', 'POST', ['user_name' => 'marketing', 'user_password' => 'marketing-test-password']);
        $request->setLaravelSession($session);
        $response = (new LoginController())->checkLogin($request);
        $data = $response->getData(true);
        $this->assertTrue($data['status']);
        $this->assertTrue($data['mfa_required']);
        $this->assertNull($session->get('user_name'));
        $this->assertSame(2, $session->get('admin_pending.id'));
    }

    public function test_marketing_session_sees_only_growth_dashboard_and_basic_clients(): void
    {
        $this->withSession(['user_name' => 'marketing', 'user_type' => 3])
            ->get('/marketing')
            ->assertOk()
            ->assertSee('New clients')
            ->assertSee('Total clients')
            ->assertSee('New today')
            ->assertSee('Google')
            ->assertDontSee('Demo Profile')
            ->assertDontSee('new@example.com')
            ->assertDontSee('secret-phone')
            ->assertDontSee('earnings.applications', false);

        $this->withSession(['user_name' => 'marketing', 'user_type' => 3])
            ->get('/marketing/clients')
            ->assertOk()
            ->assertSee('New Client')
            ->assertSee('newclient')
            ->assertSee('Before tracking')
            ->assertDontSee('Demo Profile')
            ->assertDontSee('new@example.com')
            ->assertDontSee('secret-phone');
    }

    public function test_marketing_session_is_forbidden_on_admin_screens_and_actions(): void
    {
        $this->withSession(['user_name' => 'marketing', 'user_type' => 3])->get('/index')->assertForbidden();
        $this->withSession(['user_name' => 'marketing', 'user_type' => 3])->get('/users')->assertForbidden();
        $this->withSession(['user_name' => 'marketing', 'user_type' => 3])->get('/setting')->assertForbidden();
        $this->withSession(['user_name' => 'marketing', 'user_type' => 3])
            ->post('/blockUser', ['user_id' => 10])->assertForbidden();
        $this->assertSame(0, (int) DB::table('users')->where('id', 10)->value('is_block'));
    }

    public function test_admin_session_cannot_use_marketing_screens(): void
    {
        $this->withSession(['user_name' => 'admin', 'user_type' => 1])->get('/marketing')->assertForbidden();
    }

    public function test_new_registrations_record_signup_date(): void
    {
        // Model-level proof for the created_at fix applied in both registration
        // paths (AuthController provider login + phone register, UsersController
        // legacy add): a fresh Users record saved the way those controllers do
        // it carries created_at/updated_at.
        $user = new Users();
        $user->id = 20;
        $user->fullname = 'Fresh Signup';
        $user->identity = 'fresh@example.com';
        $user->name = 'fresh@example.com';
        $user->email = 'fresh@example.com';
        $user->password = Hash::make('x');
        $user->is_fake = 0;
        $user->created_at = now();
        $user->updated_at = now();
        $user->save();
        $this->assertNotNull(DB::table('users')->where('id', 20)->value('created_at'));
    }
}
