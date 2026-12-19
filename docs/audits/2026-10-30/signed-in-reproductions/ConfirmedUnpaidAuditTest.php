<?php
require_once '/var/www/ketua.sanaa.co/orange_backend/tests/Feature/ExploreOperationsTest.php';
class ConfirmedUnpaidAuditTest extends \Tests\Feature\ExploreOperationsTest {
 public function test_audit_old_unpaid_confirmed_booking_keeps_future_capacity():void {
  \Illuminate\Support\Facades\DB::table('place_reservations')->where('id',1)->update(['created_at'=>now()->subDays(30),'status'=>'confirmed','payment_status'=>'unpaid']);
  $response=(new \App\Http\Controllers\PlaceController)->slots(1)->getData(true);
  $this->assertTrue($response['status']);
  $this->assertSame(0,(int)$response['data'][0]['remaining'],'A 30-day-old unpaid confirmation still consumes all future capacity.');
 }
}
