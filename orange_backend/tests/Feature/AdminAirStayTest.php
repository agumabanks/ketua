<?php

namespace Tests\Feature;

use App\Http\Controllers\PlaceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAirStayTest extends ProfileFixture
{
    public function test_airstay_filters_accommodation_bookings_and_availability_together(): void
    {
        DB::statement('CREATE TABLE place_listings (id INTEGER PRIMARY KEY, title TEXT, category TEXT)');
        DB::statement('CREATE TABLE place_reservations (id INTEGER PRIMARY KEY, listing_id INTEGER)');
        DB::statement('CREATE TABLE place_slots (id INTEGER PRIMARY KEY, listing_id INTEGER, starts_at TEXT, ends_at TEXT)');
        DB::statement('CREATE TABLE place_reservation_slots (reservation_id INTEGER, slot_id INTEGER)');
        DB::statement('CREATE TABLE currencies (code TEXT, enabled INTEGER)');
        foreach ([1=>'stay',2=>'date',3=>'spa'] as $id=>$category) {
            DB::table('place_listings')->insert(['id'=>$id,'title'=>$category.' listing','category'=>$category]);
            DB::table('place_reservations')->insert(['id'=>$id,'listing_id'=>$id]);
            DB::table('place_slots')->insert(['id'=>$id,'listing_id'=>$id]);
        }
        $request=Request::create('/airstay-admin');
        $route=app('router')->getRoutes()->match($request);
        $request->setRouteResolver(fn()=>$route);
        $data=(new PlaceController)->admin($request)->getData();
        $this->assertTrue($data['airStayOnly']);
        $this->assertSame([1],$data['places']->pluck('id')->all());
        $this->assertSame([1],$data['slots']->pluck('listing_id')->all());
        $this->assertSame([1],$data['reservations']->pluck('listing_id')->all());
        $all=(new PlaceController)->admin(Request::create('/places-admin'))->getData();
        $this->assertFalse($all['airStayOnly']);
        $this->assertCount(3,$all['places']);
        $this->get('/airstay-admin')->assertRedirect('/admin/login');
        $this->withSession(['user_name'=>'viewer','user_type'=>2])->get('/airstay-admin')->assertForbidden();
    }
}
