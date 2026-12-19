<?php

namespace Tests\Feature;

use App\Http\Controllers\{MatchController, ReportController, UsersController};
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DiscoveryReplayTest extends DiscoveryFixture
{
    private const PREVIEW = '/admin/users/1/discovery/preview';
    private const RESET = '/admin/users/1/discovery/resets';

    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('CREATE TABLE reports (id INTEGER PRIMARY KEY, user_id INTEGER, type INTEGER, reason TEXT, description TEXT)');
        DB::statement('CREATE TABLE admin_user (id INTEGER PRIMARY KEY, user_type INTEGER)');
        DB::table('admin_user')->insert(['id'=>42, 'user_type'=>1]);
        (require database_path('migrations/2026_10_13_090000_create_admin_activity_logs_table.php'))->up();
        (require database_path('migrations/2026_12_19_010000_add_discovery_replay.php'))->up();
        config(['discovery.replay_enabled'=>true, 'discovery.replay_admin_ids'=>['42']]);
        $this->withSession(['user_name'=>'agent','user_type'=>1,'admin_id'=>42,'admin_mfa_verified'=>true]);
        $this->swipe('pass');
    }

    private function swipe(string $kind, int $user = 1, int $target = 2): void
    {
        DB::table('swipe_actions')->insert(['kind'=>$kind, 'user_id'=>$user, 'target_id'=>$target]);
    }

    private function fetch(int $revision = 0, array $extras = []): array
    {
        $params = $extras + ['user_id'=>1, 'discovery_replay'=>(int)($revision > 0), 'discovery_revision'=>$revision];
        return (new UsersController)->getExplorePageProfileList(Request::create('/', 'POST', $params))->getData(true);
    }

    private function confirmation(): array
    {
        $preview = $this->getJson(self::PREVIEW)->assertOk()->json();
        return [
            'preview_token'=>$preview['preview_token'], 'request_id'=>$preview['request_id'],
            'reason'=>'user_requested', 'confirmed'=>true,
        ];
    }

    private function grant(): int
    {
        return $this->postJson(self::RESET, $this->confirmation())->assertOk()->json('discovery_revision');
    }

    public function test_admin_preview_and_confirm_are_scoped_idempotent_and_opt_in(): void
    {
        $this->swipe('like');
        $this->swipe('pass');
        $this->swipe('pass', 2, 1);
        $history = DB::table('swipe_actions')->get();
        $this->getJson(self::PREVIEW)->assertOk()->assertJson(['ordinary_count'=>0, 'eligible_count'=>1])
            ->assertJsonMissingPath('passes');
        $this->get(self::PREVIEW)->assertOk()->assertSee('Reset passed profiles');
        $request = $this->confirmation();
        $reply = $this->postJson(self::RESET, $request)->assertOk()->assertJson(['eligible_count'=>1])->json();
        $this->postJson(self::RESET, $request)->assertOk()->assertExactJson($reply);
        $this->postJson(self::RESET, $this->confirmation())->assertStatus(429);
        $this->assertSame(1, DB::table('admin_activity_logs')->count());
        $this->assertSame(1, DB::table('discovery_grants')->count());
        $this->assertEquals($history, DB::table('swipe_actions')->get());
        $this->assertSame(0, DB::table('premium_usage')->count());
        $this->assertSame(0, DB::table('like_profiles')->count());
        $revision = $reply['discovery_revision'];
        $this->assertTrue($this->fetch()['replay_available']);
        $this->assertSame([], $this->fetch()['data']);
        $this->assertSame([], $this->fetch($revision + 1)['data']);
        $this->assertSame([], $this->fetch($revision, ['exclude_ids'=>'2'])['data']);
        $this->assertSame([2], array_column($this->fetch($revision)['data'], 'id'));
        auth('app_users')->setUser(Users::find(2));
        $this->assertSame([], $this->fetch($revision)['data']);
    }

    public function test_eligibility_rechecked_after_confirmation_and_on_disable(): void
    {
        $rev = $this->grant();
        foreach (['blocked_users'=>'1', 'gender_preferred'=>2, 'lattitude'=>'40', 'is_block'=>1, 'anonymous'=>1] as $key=>$value) {
            $old = DB::table('users')->where('id', 2)->value($key);
            DB::table('users')->where('id', 2)->update([$key=>$value]);
            $this->assertSame([], $this->fetch($rev)['data']);
            DB::table('users')->where('id', 2)->update([$key=>$old]);
        }
        foreach (['hidden_user_ids','blocked_users'] as $field) {
            auth('app_users')->user()->$field='2';
            $this->assertFalse($this->fetch($rev)['replay_available']);
            auth('app_users')->user()->$field=null;
        }
        $this->assertTrue($this->fetch($rev)['replay_available']);
        config(['discovery.replay_enabled'=>false]);
        $this->assertSame([], $this->fetch($rev)['data']);
        $this->getJson(self::PREVIEW)->assertForbidden();
        config(['discovery.replay_enabled'=>true]);
        $this->travel(8)->days();
        $this->assertSame([], $this->fetch($rev)['data']);
    }

    public function test_new_swipe_permanently_consumes_grant_and_rewind_stops_at_boundary(): void
    {
        $rev = $this->grant();
        DB::statement('ALTER TABLE premium_rules ADD COLUMN daily_rewinds INTEGER');
        foreach (['last_action_at','session_started_at','session_likes','rewind_day','rewinds','star_week','weekly_stars'] as $field) {
            DB::statement("ALTER TABLE premium_usage ADD COLUMN $field TEXT");
        }
        $req = Request::create('/', 'POST', ['user_id'=>2]);
        $controller = new MatchController;
        $this->assertSame(409, $controller->rewind($req)->getStatusCode());
        $this->assertTrue($controller->dislikeProfile($req)->getData(true)['status']);
        $this->assertSame([], $this->fetch($rev)['data']);
        $this->assertTrue($controller->rewind($req)->getData(true)['status']);
        $this->assertSame([], $this->fetch($rev)['data']);
        $this->assertSame(409, $controller->rewind($req)->getStatusCode());
    }

    public function test_stars_existing_likes_and_unresolved_reports_stay_out_of_replay(): void
    {
        DB::table('like_profiles')->insert(['my_user_id'=>1,'user_id'=>2,'star'=>0]);
        $this->getJson(self::PREVIEW)->assertJson(['eligible_count'=>0]);
        DB::table('like_profiles')->delete();
        DB::table('reports')->insert(['user_id'=>2,'type'=>1]);
        $this->getJson(self::PREVIEW)->assertJson(['eligible_count'=>0]);
        DB::table('reports')->delete();
        $this->swipe('star');
        $this->swipe('pass');
        $this->getJson(self::PREVIEW)->assertJson(['eligible_count'=>0]);
        $this->postJson(self::RESET, $this->confirmation())->assertStatus(409);
    }

    public function test_private_report_suppresses_pair_even_after_case_is_closed(): void
    {
        $rev = $this->grant();
        $r = Request::create('/', 'POST', ['user_id'=>2, 'my_user_id'=>7, 'reason'=>'fixture','description'=>'fixture']);
        $response = (new ReportController)->addUserReport($r)->getData(true);
        $this->assertTrue($response['status']);
        $this->assertDatabaseHas('discovery_suppressions', ['user_id'=>1, 'target_id'=>2]);
        DB::table('reports')->delete();
        $this->assertSame([], $this->fetch($rev)['data']);
        DB::table('swipe_actions')->delete();
        $this->assertSame([], $this->fetch()['data']);
        DB::table('images')->insert(['user_id'=>1,'sort_order'=>0]);
        auth('app_users')->setUser(Users::find(2));
        $this->assertSame([], $this->fetch()['data']);
    }

    public function test_selection_changes_and_old_or_cross_viewer_preview_rejected(): void
    {
        $request = $this->confirmation();
        $this->postJson('/admin/users/2/discovery/resets', $request)->assertStatus(409);
        $this->swipe('pass');
        $this->postJson(self::RESET, $request)->assertStatus(409);
        $request = $this->confirmation();
        $this->travel(6)->minutes();
        $this->postJson(self::RESET, $request)->assertStatus(409);
        $this->assertSame(0, DB::table('discovery_batches')->count());
    }

    public function test_audit_error_rolls_back_grants_and_batch(): void
    {
        $input = $this->confirmation();
        DB::statement("CREATE TRIGGER reject_audit BEFORE INSERT ON admin_activity_logs BEGIN SELECT RAISE(FAIL, 'test'); END");
        $this->postJson(self::RESET, $input)->assertStatus(500);
        $this->assertSame(0, DB::table('discovery_grants')->count());
        $this->assertSame(0, DB::table('discovery_batches')->count());
    }

    public function test_admin_role_mfa_and_explicit_permission_are_required(): void
    {
        $input = $this->confirmation();
        $this->withSession(['user_type'=>3])->getJson(self::PREVIEW)->assertForbidden();
        $this->postJson(self::RESET, $input)->assertForbidden();
        $this->withSession(['user_type'=>1, 'admin_mfa_verified'=>false])->postJson(self::RESET, $input)->assertForbidden();
        config(['discovery.replay_admin_ids'=>[]]);
        $this->withSession(['admin_mfa_verified'=>true])->postJson(self::RESET, $input)->assertForbidden();
        $this->assertSame(0, DB::table('discovery_batches')->count());
    }
}
