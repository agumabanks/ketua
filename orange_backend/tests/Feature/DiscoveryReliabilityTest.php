<?php
namespace Tests\Feature;

use App\Models\Users;
use App\Http\Controllers\UsersController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DiscoveryReliabilityTest extends DiscoveryFixture
{
    private function discover(): array
    {
        return (new UsersController)->getExplorePageProfileList(Request::create('/','POST',['user_id'=>1]))->getData(true);
    }
    public function test_passing_or_liking_removes_profiles_until_rewind(): void
    {
        $this->assertSame([2],array_column($this->discover()['data'],'id'));
        DB::table('swipe_actions')->insert(['user_id'=>1,'target_id'=>2,'kind'=>'pass']);
        $this->assertSame([],$this->discover()['data']);
        DB::table('swipe_actions')->update(['rewound'=>1]);
        $this->assertSame([2],array_column($this->discover()['data'],'id'));
        DB::table('like_profiles')->insert(['my_user_id'=>1,'user_id'=>2,'star'=>0]);
        $this->assertSame([],$this->discover()['data']);
    }
    public function test_reciprocal_preferences_are_respected(): void
    {
        DB::table('users')->where('id',2)->update(['gender_preferred'=>2]);
        $this->assertSame([],$this->discover()['data']);
        DB::table('users')->where('id',2)->update(['gender_preferred'=>3,'age_preferred_min'=>50]);
        $this->assertSame([],$this->discover()['data']);
    }
    public function test_filtered_matches_keep_zero_coordinates_and_reject_unknown_or_far_locations(): void
    {
        $controller=new UsersController;
        $request=Request::create('/','POST',['distance_preference'=>25]);
        $result=$controller->filteredProfiles($request)->getData(true);
        $this->assertSame([2],array_column($result['data'],'id'));
        $this->assertArrayNotHasKey('lattitude',$result['data'][0]);
        foreach ([['lattitude'=>null],['lattitude'=>'45'],['lattitude'=>'91'],['lattitude'=>'invalid']] as $change) {
            DB::table('users')->where('id',2)->update($change);
            $this->assertSame([],$controller->filteredProfiles($request)->getData(true)['data']);
        }
    }
    public function test_shared_interests_goals_and_languages_rank_compatible_profiles_first(): void
    {
        DB::table('users')->where('id',1)->update(['interests'=>'1','relationship_goal_id'=>2,'language_keys'=>'English']);
        DB::table('users')->insert(['id'=>3,'dob'=>'1995-01-01','gender'=>1,'lattitude'=>'0','longitude'=>'0','interests'=>'1','relationship_goal_id'=>2,'language_keys'=>'English']);
        DB::table('images')->insert(['user_id'=>3,'sort_order'=>0]);
        auth('app_users')->setUser(Users::find(1));
        $this->assertSame([3,2],array_column($this->discover()['data'],'id'));
    }
    public function test_older_eligible_boost_is_not_lost_before_the_scoring_limit(): void
    {
        $users=[];$images=[];
        for($id=3;$id<=305;$id++) {
            $users[]=['id'=>$id,'dob'=>'1995-01-01','gender'=>1,'lattitude'=>'0','longitude'=>'0','is_verified'=>2];
            $images[]=['user_id'=>$id,'sort_order'=>0];
        }
        DB::table('users')->insert($users);DB::table('images')->insert($images);
        DB::table('user_boosts')->insert(['user_id'=>2,'expires_at'=>now()->addHour()]);
        $this->assertContains(2,array_column($this->discover()['data'],'id'));
    }
    public function test_unknown_own_location_has_a_recoverable_explanation(): void
    {
        $viewer=Users::find(1);$viewer->lattitude=null;auth('app_users')->setUser($viewer);
        $this->assertSame('location_required',$this->discover()['code']);
    }
}
