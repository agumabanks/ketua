<?php

namespace Tests\Feature;

use App\Http\Controllers\UsersController;
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class ProfileFixture extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['security.admin_mfa_required'=>false, 'cache.default'=>'array', 'session.driver'=>'array', 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', fn($a,$b)=>max($a,$b),2);
        DB::connection()->getPdo()->sqliteCreateFunction('FIND_IN_SET', fn($needle,$haystack)=>in_array((string)$needle,explode(',',(string)$haystack),true)?1:0,2);
        $pdo=DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('REGEXP',fn($pattern,$value)=>preg_match('~'.$pattern.'~',(string)$value),2);
        foreach (['SIN'=>'sin','COS'=>'cos','ASIN'=>'asin','SQRT'=>'sqrt'] as $name=>$fn) $pdo->sqliteCreateFunction($name,fn($x)=>$fn((float)$x),1);
        $pdo->sqliteCreateFunction('RADIANS',fn($x)=>deg2rad((float)$x),1);
        $pdo->sqliteCreateFunction('POWER',fn($x,$y)=>pow((float)$x,(float)$y),2);
        $pdo->sqliteCreateFunction('LEAST',fn($x,$y)=>min($x,$y),2);
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, is_block INTEGER DEFAULT 0, anonymous INTEGER DEFAULT 0, is_fake INTEGER DEFAULT 0, show_on_map INTEGER DEFAULT 0, blocked_users TEXT, hidden_user_ids TEXT, lattitude TEXT, longitude TEXT, identity TEXT, dob TEXT, wallet INTEGER, phone_number TEXT, fullname TEXT, interests TEXT, username TEXT, bio TEXT, gender INTEGER, is_verified INTEGER DEFAULT 0)');
        DB::statement('CREATE TABLE images (id INTEGER PRIMARY KEY, user_id INTEGER, sort_order INTEGER, image TEXT)');
        DB::statement('CREATE TABLE stories (id INTEGER PRIMARY KEY, user_id INTEGER, content TEXT)');
        DB::statement('CREATE TABLE following_lists (id INTEGER PRIMARY KEY, user_id INTEGER, my_user_id INTEGER)');
        DB::statement('CREATE TABLE user_notification (id INTEGER PRIMARY KEY, user_id INTEGER, my_user_id INTEGER, type INTEGER)');
        DB::statement('CREATE TABLE cash_wallets (user_id INTEGER, frozen INTEGER)');
        DB::statement('CREATE TABLE subscriptions (user_id INTEGER, plan TEXT, status TEXT, expires_at TEXT)');
        DB::statement('CREATE TABLE premium_usage (user_id INTEGER, incognito INTEGER, hide_age INTEGER, hide_distance INTEGER)');
        DB::statement('CREATE TABLE like_profiles (my_user_id INTEGER, user_id INTEGER, star INTEGER)');
        DB::table('users')->insert([['id' => 1], ['id' => 2]]);
        auth('app_users')->setUser(Users::find(1));
    }

}
