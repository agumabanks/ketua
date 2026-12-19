<?php
namespace Tests\Feature;
use App\Http\Controllers\{PostController, UsersController};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContentVisibilityTest extends ProfileFixture
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::table('users')->update(['dob'=>'1990-01-01']);
        DB::statement('CREATE TABLE posts (id INTEGER PRIMARY KEY, user_id INTEGER, description TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE post_contents (id INTEGER PRIMARY KEY, post_id INTEGER, content TEXT)');
        DB::statement('CREATE TABLE likes (id INTEGER PRIMARY KEY, user_id INTEGER, post_id INTEGER)');
        DB::statement('CREATE TABLE comments (id INTEGER PRIMARY KEY, user_id INTEGER, post_id INTEGER)');
        DB::table('posts')->insert(['id'=>1,'user_id'=>2,'description'=>'Fixture']);
    }
    public function test_direct_post_lookup_is_hidden_when_its_author_blocks_the_viewer(): void
    {
        $controller = new PostController();
        $this->assertTrue($controller->fetchPostByPostId(Request::create('/','POST',['post_id'=>1]))->getData(true)['status']);
        DB::table('users')->where('id',2)->update(['blocked_users'=>'1']);
        $this->assertSame(404,$controller->fetchPostByPostId(Request::create('/','POST',['post_id'=>1]))->getStatusCode());
        $this->assertSame(404,$controller->fetchComments(Request::create('/','POST',['post_id'=>1]))->getStatusCode());
    }
    public function test_legacy_home_feed_does_not_bypass_reverse_blocking(): void
    {
        $controller=new UsersController();
        $this->assertTrue($controller->fetchHomePageData(Request::create('/','POST'))->getData(true)['status']);
        DB::table('users')->where('id',2)->update(['blocked_users'=>'1']);
        $this->assertFalse($controller->fetchHomePageData(Request::create('/','POST'))->getData(true)['status']);
    }
    public function test_cursor_feed_has_stable_pages_and_preserves_visibility():void {
        for($id=2;$id<=55;$id++)DB::table('posts')->insert(['id'=>$id,'user_id'=>2,'description'=>'Fixture']);
        $controller=new UsersController();
        $first=$controller->fetchHomePageData(Request::create('/','POST',['cursor_mode'=>1]))->getData(true);
        $second=$controller->fetchHomePageData(Request::create('/','POST',['cursor_mode'=>1,'before_id'=>$first['next_cursor']]))->getData(true);
        $this->assertCount(50,$first['data']['posts']);$this->assertTrue($first['has_more']);$this->assertCount(5,$second['data']['posts']);$this->assertFalse($second['has_more']);
        $this->assertSame([],array_intersect(array_column($first['data']['posts'],'id'),array_column($second['data']['posts'],'id')));
        DB::table('users')->where('id',2)->update(['blocked_users'=>'1']);
        $empty=$controller->fetchHomePageData(Request::create('/','POST',['cursor_mode'=>1]))->getData(true);
        $this->assertTrue($empty['status']);$this->assertSame([],$empty['data']['posts']);
    }
}
