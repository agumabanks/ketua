<?php
namespace Tests\Feature;
use App\Http\Controllers\EarningsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class EarnerQueueTest extends ExploreOperationsFixture {
 protected function setUp():void {parent::setUp();DB::table('earner_accounts')->insert(['user_id'=>2,'status'=>'approved','note'=>'Existing provider','created_at'=>now(),'updated_at'=>now()]);DB::table('earner_services')->insert(['user_id'=>2,'category'=>'creator','status'=>'pending','plan'=>'Original art','reason'=>'My art','created_at'=>now(),'updated_at'=>now()]);}
 private function page(array $v=[]):array {return (new EarningsController)->admin(Request::create('/earning-applications','GET',$v))->getData();}
 public function test_pending_service_is_visible_on_an_already_approved_account():void {$d=$this->page();$this->assertSame(1,$d['accounts']->total());$this->assertSame(['creator'],$d['services']->get(2)->pluck('category')->all());$this->assertSame(1,$d['accountCounts']['pending']);}
 public function test_category_and_status_must_match_the_same_service():void {$d=$this->page(['category'=>'spa']);$this->assertSame(0,$d['accounts']->total());$this->assertSame(0,$d['accountCounts']['pending']);$this->assertSame(1,$d['accountCounts']['approved']);$this->assertSame(1,$this->page(['category'=>'creator'])['accounts']->total());}
 public function test_declined_service_stays_visible_and_search_preserves_counts():void {DB::table('earner_services')->where('user_id',2)->where('category','creator')->update(['status'=>'rejected']);DB::table('users')->where('id',2)->update(['fullname'=>'Original Painter','username'=>'paint']);$d=$this->page(['account_status'=>'rejected','q'=>'Painter']);$this->assertSame(1,$d['accounts']->total());$this->assertSame('rejected',$d['services']->get(2)->first()->status);$this->assertSame(0,$this->page(['account_status'=>'all','q'=>'Absent person'])['accounts']->total());$this->assertSame(1,$this->page(['account_status'=>'all','q'=>'2'])['accounts']->total());}
}
