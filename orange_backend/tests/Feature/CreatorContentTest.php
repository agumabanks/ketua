<?php
namespace Tests\Feature;

use App\Http\Controllers\CreatorContentController;
use App\Models\Users;
use Illuminate\Http\{Request, UploadedFile};
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreatorContentTest extends ExploreOperationsFixture
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_10_30_210000_mobile_reliability.php'))->up();
        DB::statement('CREATE TABLE premium_content (id INTEGER PRIMARY KEY AUTOINCREMENT, creator_id INTEGER, title TEXT, description TEXT, media_path TEXT, mime TEXT, currency_code TEXT, amount_minor INTEGER, published INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)');
        Storage::fake('local');
    }
    private function request(string $key, string $title='Original creator photo'): Request
    {
        return Request::create('/','POST',[
            'title'=>$title,'description'=>'An original image I created for my supporters.',
            'currency_code'=>'UGX','amount_minor'=>1000,'request_key'=>$key,
            'creator_id'=>1,'published'=>true,
        ],[],['media'=>UploadedFile::fake()->image('original.png',32,32)]);
    }
    public function test_unapproved_creator_cannot_submit_private_content(): void
    {
        try { (new CreatorContentController)->submit($this->request((string)Str::uuid()));$this->fail('Unapproved creator submitted.'); }
        catch(ValidationException $e) { $this->assertArrayHasKey('category',$e->errors()); }
        $this->assertSame(0,DB::table('premium_content')->count());
    }
    public function test_submission_is_private_owned_unpublished_and_replayed_without_duplicates(): void
    {
        DB::table('earner_services')->insert(['user_id'=>2,'category'=>'creator','status'=>'approved','plan'=>'Original content','reason'=>'Approved creator']);
        auth('app_users')->setUser(Users::find(2));$controller=new CreatorContentController;$key=(string)Str::uuid();
        $first=$controller->submit($this->request($key))->getData(true);
        $again=$controller->submit($this->request($key))->getData(true);
        $this->assertTrue($first['status']);$this->assertSame($first,$again);
        $this->assertSame(1,DB::table('premium_content')->count());
        $item=DB::table('premium_content')->first();
        $this->assertSame(2,$item->creator_id);$this->assertSame(0,$item->published);
        Storage::disk('local')->assertExists($item->media_path);
        $admin=new \App\Http\Controllers\CommerceAdminController;
        $preview=$admin->previewContent($item->id);$this->assertStringContainsString('no-store',$preview->headers->get('Cache-Control'));
        $admin->reviewContent(Request::create('/','POST',['id'=>$item->id,'published'=>true]));
        $this->assertSame(1,DB::table('premium_content')->value('published'));
        $admin->reviewContent(Request::create('/','POST',['id'=>$item->id,'published'=>false]));
        $this->assertCount(1,Storage::disk('local')->allFiles());
        try{$controller->submit($this->request($key,'Different title'));$this->fail('Replayed different payload.');}
        catch(ValidationException $e){$this->assertArrayHasKey('request_key',$e->errors());}
        $this->assertArrayNotHasKey('media_path',$controller->mine()->getData(true)['data'][0]);
    }
    public function test_pending_applications_are_preserved_and_other_categories_remain_available(): void
    {
        $controller=new \App\Http\Controllers\EarningsController;
        $payload=['note'=>'I own a local massage and spa business.','reason'=>'I have trained staff and a suitable venue.','categories'=>['spa']];
        $first=$controller->apply(Request::create('/','POST',$payload))->getData(true);
        $this->assertTrue($first['status']);
        $this->assertArrayHasKey('airstay',$first['data']['category_guide']);
        try { $controller->apply(Request::create('/','POST',array_merge($payload,['note'=>'Replace the pending application without review.'])));$this->fail('Pending plan replaced.'); }
        catch(ValidationException $e) { $this->assertArrayHasKey('categories',$e->errors()); }
        $this->assertSame($payload['note'],DB::table('earner_services')->where('user_id',1)->where('category','spa')->value('plan'));
        $next=$controller->apply(Request::create('/','POST',array_merge($payload,['categories'=>['events']])))->getData(true);
        $this->assertTrue($next['status']);
        $this->assertCount(2,$next['data']['applications']);
    }

}
