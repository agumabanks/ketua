<?php
namespace Tests\Feature;
use App\Http\Controllers\CommerceAdminController;
use App\Models\Users;
use App\Services\PaidContentAccess;
use Illuminate\Support\Facades\{DB,Storage};
use Symfony\Component\HttpKernel\Exception\HttpException;
class PaidProtectionTest extends ExploreOperationsFixture {
 protected function setUp():void {
  parent::setUp();DB::statement('CREATE TABLE premium_content (id INTEGER PRIMARY KEY,creator_id INTEGER,title TEXT,description TEXT,media_path TEXT,mime TEXT,currency_code TEXT,amount_minor INTEGER,published INTEGER)');DB::statement('CREATE TABLE content_unlocks (user_id INTEGER,content_id INTEGER,order_id TEXT)');
  DB::table('premium_content')->insert(['id'=>7,'creator_id'=>2,'title'=>'Original art','media_path'=>'premium-content/private.png','mime'=>'image/png','published'=>1]);
  DB::table('commerce_orders')->insert(['id'=>'purchase-1','user_id'=>1,'kind'=>'content','item_id'=>'7','status'=>'settled']);DB::table('content_unlocks')->insert(['user_id'=>1,'content_id'=>7,'order_id'=>'purchase-1']);Storage::fake('local');Storage::disk('local')->put('premium-content/private.png','PRIVATE FILE');
 }
 private function denied(callable $call,int $code):void {try{$call();$this->fail('Protected content was exposed');}catch(HttpException $e){$this->assertSame($code,$e->getStatusCode());}}
 public function test_only_a_settled_owned_purchase_opens_media_and_access_mark():void {
  $c=new CommerceAdminController;$r=$c->contentAccess(7);$mark=$r->getData(true)['access_mark'];$this->assertMatchesRegularExpression('/^[A-F0-9]{12}$/',$mark);$this->assertStringContainsString('no-store',$r->headers->get('Cache-Control'));
  $media=$c->media(7);$this->assertStringContainsString('no-store',$media->headers->get('Cache-Control'));$this->assertSame('same-origin',$media->headers->get('Cross-Origin-Resource-Policy'));
  DB::table('commerce_orders')->where('id','purchase-1')->update(['status'=>'refunded']);$this->denied(fn()=>$c->contentAccess(7),403);$this->denied(fn()=>$c->media(7),403);
 }
 public function test_unpublished_frozen_and_unpaid_access_is_denied():void {
  $c=new CommerceAdminController;DB::table('cash_wallets')->where('user_id',1)->update(['frozen'=>1]);$this->denied(fn()=>$c->contentAccess(7),403);DB::table('cash_wallets')->where('user_id',1)->update(['frozen'=>0]);DB::table('content_unlocks')->delete();$this->denied(fn()=>$c->contentAccess(7),403);DB::table('premium_content')->update(['published'=>0]);$this->denied(fn()=>$c->media(7),404);
 }
 public function test_access_marks_are_distinct_without_exposing_personal_details():void {
  $p=DB::table('premium_content')->first();$a=PaidContentAccess::mark($p,Users::find(1));$this->assertNotSame($a,PaidContentAccess::mark($p,Users::find(2)));$this->assertSame($a,PaidContentAccess::mark($p,Users::find(1)));$p->id=8;$this->assertNotSame($a,PaidContentAccess::mark($p,Users::find(1)));
 }
}
