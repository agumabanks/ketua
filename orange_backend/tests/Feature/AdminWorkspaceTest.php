<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminWorkspaceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminWorkspaceTest extends ProfileFixture
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['email','created_at'] as $column) DB::statement("ALTER TABLE users ADD COLUMN $column TEXT");
        foreach (['can_go_live','qa_coin_mode'] as $column) DB::statement("ALTER TABLE users ADD COLUMN $column INTEGER DEFAULT 0");
        DB::table('users')->where('id',1)->update(['fullname'=>'Amina Creator','username'=>'amina','email'=>'amina@example.com','is_verified'=>2,'can_go_live'=>2,'created_at'=>now()]);
        DB::table('users')->where('id',2)->update(['fullname'=>'Daniel Member','username'=>'daniel','email'=>'daniel@example.com','is_block'=>1,'is_fake'=>1,'created_at'=>now()]);
        DB::statement('CREATE TABLE earner_accounts (user_id INTEGER PRIMARY KEY, status TEXT, note TEXT, review_note TEXT, created_at TEXT, updated_at TEXT)');
        DB::table('earner_accounts')->insert(['user_id'=>1,'status'=>'pending','note'=>'I want to publish cooking content.','created_at'=>now(),'updated_at'=>now()]);
        DB::statement('CREATE TABLE earning_withdrawals (id TEXT, status TEXT, created_at TEXT)');
        DB::table('earning_withdrawals')->insert([['id'=>'requested','status'=>'requested'],['id'=>'approved','status'=>'approved']]);
        DB::statement('CREATE TABLE earning_policy (id INTEGER)');
        DB::statement('CREATE TABLE creator_sales (id INTEGER)');
        DB::statement('CREATE TABLE gift_cash_earnings (id INTEGER)');
    }

    public function test_directory_search_and_filters_apply_together_and_keep_global_counts(): void
    {
        $controller=new AdminWorkspaceController;
        $result=$controller->users(Request::create('/users','GET',['q'=>'Amina','status'=>'verified','type'=>'hosts']))->getData();
        $this->assertSame([1],$result['users']->pluck('id')->all());
        $this->assertSame(2,$result['counts']['all']);
        $empty=$controller->users(Request::create('/users','GET',['q'=>'Amina','status'=>'blocked']))->getData();
        $this->assertSame(0,$empty['users']->total());
        $demo=$controller->users(Request::create('/users','GET',['type'=>'demo']))->getData();
        $this->assertSame([2],$demo['users']->pluck('id')->all());
        $this->withSession(['user_name'=>'admin','user_type'=>1])->get('/users?q=Daniel&status=blocked')
            ->assertOk()->assertSee('Daniel Member')->assertDontSee('Amina Creator')->assertSee('Review earning applications');
    }

    public function test_application_review_is_a_dedicated_admin_page_with_the_real_applicant_plan(): void
    {
        $this->get('/earning-applications')->assertRedirect('/admin/login');
        $this->withSession(['user_name'=>'viewer','user_type'=>2])->get('/earning-applications')->assertForbidden();
        $this->withSession(['user_name'=>'admin','user_type'=>1])->get('/earning-applications')
            ->assertOk()->assertSee('I want to publish cooking content.')->assertSee('Approve earner')
            ->assertSee('Do not approve')->assertSee('Your decision note')->assertDontSee('name="gift_creator_bps"',false);
    }

    public function test_dashboard_counts_and_shortcuts_point_to_the_review_queues(): void
    {
        $queues=AdminWorkspaceController::queues();
        $this->assertSame(1,$queues['applications']);
        $this->assertSame(1,$queues['withdrawals']);
        $this->assertSame(1,$queues['payments']);
        $this->withSession(['user_name'=>'admin','user_type'=>1])->get('/index')
            ->assertOk()->assertSee('Needs your attention')->assertSee('Review applications')
            ->assertSee(route('earnings.applications'),false)->assertSee('Withdrawal requests');
    }

    public function test_app_navigation_contains_real_routes_and_opens_the_current_app(): void
    {
        foreach(config('admin_apps') as $app) foreach($app['items'] as $item) {
            $this->assertTrue(\Illuminate\Support\Facades\Route::has($item['route']), $item['route']);
        }
        $response=$this->withSession(['user_name'=>'admin','user_type'=>1])->get('/earning-applications');
        $response->assertOk()->assertSee('Search apps and pages')->assertSee('Open app launcher')
            ->assertSee('Switch app')->assertSee('id="app-items-earn"',false)
            ->assertSee(route('earnings.admin').'#withdrawals',false)->assertSee(route('premiumCommerce').'#paid-content',false);
        $dom=new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath=new \DOMXPath($dom);
        $this->assertSame(1,$xpath->query('//div[@id="admin-sidebar"]//section[@data-workspace-app="earn"]')->length);
        $this->assertSame(1,$xpath->query('//div[@id="admin-sidebar"]//section[@data-workspace-app]')->length);
        $this->assertSame(0,$xpath->query('//div[@id="admin-sidebar"]//section[@data-workspace-app="premium"]')->length);
        $this->assertSame(1,$xpath->query('//ul[@id="app-items-earn"]//a[@aria-current="page"]')->length);
        $this->assertSame(1,$xpath->query('//div[@id="workspace-launcher"][@hidden]')->length);
    }
}
