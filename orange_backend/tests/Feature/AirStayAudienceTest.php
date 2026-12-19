<?php
namespace Tests\Feature;

use App\Http\Controllers\{PlaceController,CommerceController};
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AirStayAudienceTest extends ExploreOperationsFixture
{
    public function test_provider_availability_counts_active_holds_and_releases_cancellations(): void
    {
        auth('app_users')->setUser(Users::find(2));
        $places=new PlaceController;
        $this->assertSame(1,$places->ownSlots()->getData(true)['data'][0]['reserved']);
        DB::table('place_reservations')->where('id',1)->update(['status'=>'cancelled']);
        $this->assertSame(0,$places->ownSlots()->getData(true)['data'][0]['reserved']);
        DB::table('place_reservations')->where('id',1)->update(['status'=>'requested','created_at'=>now()->subDays(2)]);
        $this->assertSame(0,$places->ownSlots()->getData(true)['data'][0]['reserved']);
        DB::table('place_reservations')->where('id',1)->update(['created_at'=>now()]);
        $this->assertSame(1,$places->ownSlots()->getData(true)['data'][0]['reserved']);
    }

    public function test_test_stays_cannot_be_discovered_reserved_or_paid_by_normal_accounts(): void
    {
        auth('app_users')->setUser(Users::find(1));
        DB::table('users')->where('id',2)->update(['qa_coin_mode'=>1]);
        $places=new PlaceController;
        $this->assertSame([], $places->index(Request::create('/','GET',['currency'=>'UGX']))->getData(true)['data']);
        $this->assertSame(404, $places->slots(1)->status());
        $request=Request::create('/','POST',['listing_id'=>1,'slot_ids'=>[1],'quantity'=>1,'request_key'=>(string)Str::uuid()]);
        $this->assertSame(409, $places->reserve($request)->status());
        $payment=(new CommerceController)->purchase(Request::create('/','POST',['kind'=>'reservation','item_id'=>'1','currency_code'=>'UGX','expected_amount_minor'=>100000,'idempotency_key'=>(string)Str::uuid()]));
        $this->assertFalse($payment->getData(true)['status']);
        $this->assertSame(500000,(int)DB::table('cash_wallets')->value('balance_minor'));
        $this->assertSame(0,DB::table('commerce_orders')->count());
        DB::table('users')->where('id',1)->update(['qa_coin_mode'=>1]);
        auth('app_users')->setUser(Users::find(1));
        $this->assertCount(1,$places->index(Request::create('/','GET',['currency'=>'UGX']))->getData(true)['data']);
        $this->assertSame(200,$places->slots(1)->status());
        DB::table('users')->where('id',2)->update(['qa_coin_mode'=>0]);
        $this->assertSame([], $places->index(Request::create('/','GET',['currency'=>'UGX']))->getData(true)['data']);
        $this->assertSame(404,$places->slots(1)->status());
    }

    public function test_blocked_guest_cannot_get_availability_or_pay_an_existing_booking(): void
    {
        DB::table('users')->where('id',2)->update(['blocked_users'=>'1']);
        $places=new PlaceController;
        $this->assertSame([], $places->index(Request::create('/','GET',['currency'=>'UGX']))->getData(true)['data']);
        $this->assertSame(404,$places->slots(1)->status());
        $payment=(new CommerceController)->purchase(Request::create('/','POST',['kind'=>'reservation','item_id'=>'1','currency_code'=>'UGX','expected_amount_minor'=>100000,'idempotency_key'=>(string)Str::uuid()]));
        $this->assertFalse($payment->getData(true)['status']);
        $this->assertSame(500000,(int)DB::table('cash_wallets')->value('balance_minor'));
    }
}
