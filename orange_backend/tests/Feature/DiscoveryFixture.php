<?php
namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Database\Schema\Blueprint;

abstract class DiscoveryFixture extends ProfileFixture
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['gender_preferred','age_preferred_min','age_preferred_max','distance_preference','relationship_goal_id'] as $c) Schema::table('users',fn(Blueprint $t)=>$t->integer($c)->nullable());
        foreach (['religion_key','language_keys'] as $c) Schema::table('users',fn(Blueprint $t)=>$t->string($c)->nullable());
        DB::statement('CREATE TABLE premium_rules (plan_code TEXT, passport INTEGER)');
        DB::table('premium_rules')->insert(['plan_code'=>'free','passport'=>0]);
        DB::statement('CREATE TABLE appdata (include_fake_user_in_matching INTEGER)');
        DB::statement('CREATE TABLE swipe_actions (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, target_id INTEGER, kind TEXT, rewound INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE user_activity_days (user_id INTEGER, last_seen_at TEXT)');
        DB::statement('CREATE TABLE user_boosts (user_id INTEGER, expires_at TEXT)');
        $pdo=DB::connection()->getPdo();
        foreach (['SIN'=>'sin','COS'=>'cos','ASIN'=>'asin','SQRT'=>'sqrt'] as $name=>$fn) $pdo->sqliteCreateFunction($name,fn($x)=>$fn((float)$x),1);
        $pdo->sqliteCreateFunction('RADIANS',fn($x)=>deg2rad((float)$x),1);
        $pdo->sqliteCreateFunction('POWER',fn($x,$y)=>pow((float)$x,(float)$y),2);
        $pdo->sqliteCreateFunction('LEAST',fn($x,$y)=>min($x,$y),2);
        $pdo->sqliteCreateFunction('CURDATE',fn()=>date('Y-m-d'),0);
        // SQLite receives YEAR as a column identifier in MySQL's function syntax.
        Schema::table('users',fn(Blueprint $t)=>$t->string('YEAR')->default('YEAR'));
        $pdo->sqliteCreateFunction('TIMESTAMPDIFF',fn($unit,$date,$now)=>\Carbon\Carbon::parse($date)->age,3);
        DB::table('users')->update(['dob'=>'1995-01-01','gender'=>1,'gender_preferred'=>3,'lattitude'=>'0','longitude'=>'0','distance_preference'=>25,'age_preferred_min'=>18,'age_preferred_max'=>100]);
        DB::table('images')->insert(['user_id'=>2,'sort_order'=>0]);
        auth('app_users')->setUser(Users::find(1));
    }
}
