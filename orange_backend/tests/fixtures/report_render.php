<?php
// Harmless markup fixture; SQLite memory only; no browser script or production report.
$root=dirname(__DIR__,2);
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
DB::purge('sqlite');
DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, fullname TEXT, identity TEXT, is_block INTEGER)');
DB::statement('CREATE TABLE images (id INTEGER PRIMARY KEY, user_id INTEGER, image TEXT, sort_order INTEGER)');
DB::statement('CREATE TABLE reports (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, type INTEGER, reason TEXT, description TEXT)');
DB::table('users')->insert(['id'=>1,'fullname'=>'Audit fixture','identity'=>'audit','is_block'=>0]);
DB::table('users')->insert(['id'=>2,'fullname'=>'Reporter fixture','identity'=>'reporter','is_block'=>0]);
auth('app_users')->setUser(App\Models\Users::findOrFail(2));
$controller=new App\Http\Controllers\ReportController();
$controller->addUserReport(Request::create('/','POST',['user_id'=>1,'reason'=>'Audit','description'=>'<b data-audit="inert">Audit marker</b>']));
$controller->fetchUsersReport(Request::create('/','POST',['length'=>10,'start'=>0,'order'=>[['column'=>0,'dir'=>'desc']]]));
