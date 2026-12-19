<?php

namespace Tests\Feature;

use App\Http\Controllers\UsersController;
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProfileRegressionTest extends ProfileFixture
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_user_can_fetch_own_profile_without_a_photo(): void
    {
        $controller = new UsersController();
        $own = $controller->getProfile(Request::create('/', 'POST', ['user_id' => 1, 'my_user_id' => 1]));
        $other = $controller->getProfile(Request::create('/', 'POST', ['user_id' => 2, 'my_user_id' => 1]));

        $this->assertTrue($own->getData(true)['status']);
        $this->assertFalse($other->getData(true)['status']);
    }

    public function test_leap_day_does_not_accept_a_person_who_turns_18_tomorrow(): void
    {
        Carbon::setTestNow('2024-02-29 12:00:00');
        $response = (new UsersController())->updateProfile(Request::create('/', 'POST', ['dob' => '2006-03-01']));

        $this->assertSame(422, $response->getStatusCode());
        $this->assertArrayHasKey('dob', $response->getData(true)['errors']);
    }

    public function test_incognito_applies_to_both_profile_endpoints(): void
    {
        DB::table('images')->insert(['id' => 1, 'user_id' => 2, 'sort_order' => 0]);
        DB::table('subscriptions')->insert(['user_id' => 2, 'plan' => 'gold', 'status' => 'active']);
        DB::table('premium_usage')->insert(['user_id' => 2, 'incognito' => 1]);
        $controller = new UsersController();
        $response = $controller->fetchMyUserProfile(Request::create('/', 'POST', ['user_id' => 2]));
        $this->assertSame(404, $response->getStatusCode());
        $response = $controller->getProfile(Request::create('/', 'POST', ['user_id' => 2, 'my_user_id' => 1]));
        $this->assertSame(404, $response->getStatusCode());
    }

    public function test_legacy_map_consent_does_not_bypass_mutual_sharing(): void
    {
        DB::table('users')->where('id', 2)->update(['show_on_map' => 1, 'lattitude' => '0', 'longitude' => '0', 'identity' => 'private', 'wallet' => 500, 'dob' => '1990-01-01', 'fullname' => 'Person']);
        $response = (new UsersController())->fetchUsersByCordinates(Request::create('/', 'POST', ['lat' => 0, 'long' => 0, 'km' => 5]));
        $this->assertSame([], $response->getData(true)['data']);
    }
}
