<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;

class AdminPlacesPresentationTest extends ProfileFixture
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_10_10_190000_places_reservations.php'))->up();
        DB::statement('CREATE TABLE currencies (code TEXT, decimals INTEGER, enabled INTEGER)');
        DB::table('currencies')->insert(['code'=>'UGX','decimals'=>0,'enabled'=>1]);
        foreach ([1=>'stay',2=>'date',3=>'spa'] as $id=>$category) {
            DB::table('place_listings')->insert([
                'id'=>$id,'owner_id'=>1,'title'=>ucfirst($category).' collection','category'=>$category,
                'description'=>'A beautiful place for a memorable visit.','country'=>'Uganda','district'=>'Kampala',
                'town'=>'Kololo','address'=>'Example address','latitude'=>0.32,'longitude'=>32.58,
                'currency_code'=>'UGX','price_min'=>100000,'price_max'=>150000,
                'price_unit'=>['stay'=>'night','date'=>'person','spa'=>'session'][$category],
                'includes'=>'Breakfast, Wi-Fi','status'=>'pending','published'=>false,'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
    }

    public function test_collection_shows_cards_and_bookings_without_every_edit_form(): void
    {
        $this->withSession(['user_name'=>'admin','user_type'=>1])->get('/places-admin')->assertOk()
            ->assertSee('Places worth discovering.')->assertSee('Stay collection')->assertSee('Date collection')
            ->assertSee('UGX 100,000')->assertSee('Reservation desk')->assertSee('Create a listing')
            ->assertDontSee('id="place-editor"',false)->assertDontSee('name="price_min"',false);
    }

    public function test_manage_opens_one_listing_editor_with_availability(): void
    {
        $this->withSession(['user_name'=>'admin','user_type'=>1])->get('/places-admin?listing=1')->assertOk()
            ->assertSee('id="place-editor"',false)->assertSee('name="listing_id" value="1"',false)
            ->assertSee('Make room for the next guest')->assertSee('id="listing-title"',false);
    }

    public function test_airstay_editor_rejects_other_categories_and_defaults_to_nightly_pricing(): void
    {
        $this->withSession(['user_name'=>'admin','user_type'=>1])->get('/airstay-admin?listing=2')->assertNotFound();
        $this->withSession(['user_name'=>'admin','user_type'=>1])->get('/airstay-admin?create=1')->assertOk()
            ->assertSee('Create a beautiful listing')->assertSee('value="stay" selected',false)
            ->assertSee('value="night" selected',false);
    }
}
