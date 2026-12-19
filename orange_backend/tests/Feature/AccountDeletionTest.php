<?php
namespace Tests\Feature;
use App\Models\Users;
use App\Services\AccountDeletion;
use Illuminate\Support\Facades\{DB, Storage};

class AccountDeletionTest extends ProfileFixture
{
    protected function setUp(): void
    {
        parent::setUp();
        $migration = require database_path('migrations/2026_10_30_140000_create_account_cleanup_tasks.php');
        $migration->up();
        $metadata = require database_path('migrations/2026_10_30_150000_add_verified_identity_metadata.php');
        $metadata->up();
        $identity = require database_path('migrations/2026_10_30_160000_add_cleanup_identity_hash.php');
        $identity->up();
        (require database_path('migrations/2026_12_19_210000_bound_account_cleanup_retries.php'))->up();
        Storage::fake('public'); Storage::fake('local');
    }

    public function test_account_media_is_cleaned_and_financial_receipts_are_retained(): void
    {
        DB::statement('CREATE TABLE short_videos (id INTEGER PRIMARY KEY, user_id INTEGER, video TEXT, thumbnail TEXT)');
        DB::statement('CREATE TABLE messages (id INTEGER PRIMARY KEY, sender_id INTEGER, body TEXT, media TEXT, is_deleted INTEGER DEFAULT 0)');
        DB::statement('CREATE TABLE commerce_orders (id TEXT PRIMARY KEY, user_id INTEGER, status TEXT)');
        DB::table('commerce_orders')->insert(['id'=>'receipt','user_id'=>1,'status'=>'settled']);
        DB::table('images')->insert(['id'=>1,'user_id'=>1,'image'=>'uploads/photo.jpg']);
        DB::table('short_videos')->insert(['id'=>1,'user_id'=>1,'video'=>'short_videos/video.mp4','thumbnail'=>'short_videos/thumbs/video.jpg']);
        DB::table('messages')->insert(['id'=>1,'sender_id'=>1,'media'=>'chat_media/photo.jpg','body'=>'Private body']);
        foreach (['uploads/photo.jpg','short_videos/video.mp4','short_videos/thumbs/video.jpg'] as $path) Storage::disk('public')->put($path,'fixture');
        Storage::disk('public')->put('uploads/other-user.jpg','other');
        Storage::disk('local')->put('chat_media/photo.jpg','fixture');
        AccountDeletion::delete(1);
        $this->assertNull(Users::find(1));
        $this->assertNotNull(Users::find(2));
        Storage::disk('public')->assertMissing('uploads/photo.jpg');
        Storage::disk('public')->assertMissing('short_videos/video.mp4');
        Storage::disk('public')->assertExists('uploads/other-user.jpg');
        Storage::disk('local')->assertMissing('chat_media/photo.jpg');
        $this->assertNull(DB::table('messages')->value('body'));
        $this->assertSame(1,DB::table('messages')->value('is_deleted'));
        $this->assertSame('settled',DB::table('commerce_orders')->value('status'));
        $this->assertNotNull(DB::table('account_cleanup_tasks')->value('completed_at'));
    }

    public function test_failed_database_deletion_keeps_account_and_files_unchanged(): void
    {
        DB::table('images')->insert(['id'=>1,'user_id'=>1,'image'=>'uploads/photo.jpg']);
        Storage::disk('public')->put('uploads/photo.jpg','fixture');
        DB::statement("CREATE TRIGGER reject_cleanup BEFORE INSERT ON account_cleanup_tasks BEGIN SELECT RAISE(ABORT, 'fixture rollback'); END");
        try { AccountDeletion::delete(1); $this->fail('Expected rollback'); } catch (\Illuminate\Database\QueryException $e) {}
        $this->assertNotNull(Users::find(1));
        $this->assertSame(1,DB::table('images')->count());
        Storage::disk('public')->assertExists('uploads/photo.jpg');
        $this->assertSame(0,DB::table('account_cleanup_tasks')->count());
    }
    public function test_provider_cleanup_failure_is_retained_and_retried(): void
    {
        $provider = new class extends \App\Services\FirebaseAccounts {
            public bool $fail = true;
            public int $calls = 0;
            public function delete(string $uid): void { $this->calls++; if ($this->fail) throw new \RuntimeException('Isolated provider failure'); }
        };
        app()->instance(\App\Services\FirebaseAccounts::class,$provider);
        DB::table('users')->where('id',1)->update(['firebase_uid'=>'verified-fixture']);
        AccountDeletion::delete(1);
        $this->assertNull(Users::find(1));
        $this->assertNull(DB::table('account_cleanup_tasks')->value('completed_at'));
        $this->assertSame('verified-fixture',DB::table('account_cleanup_tasks')->value('firebase_uid'));
        $provider->fail=false;
        $this->assertSame(0, AccountDeletion::clean());
        $this->assertSame(1, $provider->calls);
        $this->travel(7)->minutes();
        AccountDeletion::clean();
        $this->assertNotNull(DB::table('account_cleanup_tasks')->value('completed_at'));
        $this->assertNull(DB::table('account_cleanup_tasks')->value('firebase_uid'));
        $this->assertSame(2,$provider->calls);
    }

    public function test_deletion_updates_other_users_follow_and_post_counters(): void
    {
        DB::statement('ALTER TABLE users ADD COLUMN following INTEGER DEFAULT 0');
        DB::statement('ALTER TABLE users ADD COLUMN followers INTEGER DEFAULT 0');
        DB::table('users')->where('id',2)->update(['following'=>1,'followers'=>1]);
        DB::table('following_lists')->insert([['id'=>1,'my_user_id'=>1,'user_id'=>2],['id'=>2,'my_user_id'=>2,'user_id'=>1]]);
        DB::statement('CREATE TABLE posts (id INTEGER PRIMARY KEY, user_id INTEGER, likes_count INTEGER, comments_count INTEGER)');
        DB::statement('CREATE TABLE likes (id INTEGER PRIMARY KEY, user_id INTEGER, post_id INTEGER)');
        DB::statement('CREATE TABLE comments (id INTEGER PRIMARY KEY, user_id INTEGER, post_id INTEGER)');
        DB::table('posts')->insert(['id'=>1,'user_id'=>2,'likes_count'=>1,'comments_count'=>1]);
        DB::table('likes')->insert(['id'=>1,'user_id'=>1,'post_id'=>1]);
        DB::table('comments')->insert(['id'=>1,'user_id'=>1,'post_id'=>1]);
        AccountDeletion::delete(1);
        $this->assertSame(0,DB::table('users')->where('id',2)->value('following'));
        $this->assertSame(0,DB::table('users')->where('id',2)->value('followers'));
        $this->assertSame(0,DB::table('posts')->value('likes_count'));
        $this->assertSame(0,DB::table('posts')->value('comments_count'));
    }

    public function test_permanent_failure_is_held_without_erasing_identity_or_repeating_calls(): void
    {
        $fake = new class extends \App\Services\FirebaseAccounts {
            public int $calls = 0;
            public function delete(string $uid): void {
                $this->calls++;
                throw new \App\Services\CleanupReviewRequired('firebase_http_400');
            }
        };
        app()->instance(\App\Services\FirebaseAccounts::class, $fake);
        DB::table('users')->where('id', 1)->update(['firebase_uid' => 'fake-uid']);
        AccountDeletion::delete(1);
        $this->travel(2)->days();
        $this->artisan('accounts:cleanup --status')->assertExitCode(1);
        $this->artisan('accounts:cleanup')->assertExitCode(1);
        $task = DB::table('account_cleanup_tasks')->first();
        $this->assertSame(1, $fake->calls);
        $this->assertNotNull($task->review_at);
        $this->assertNull($task->completed_at);
        $this->assertSame('fake-uid', $task->firebase_uid);
        $this->assertSame('firebase_http_400', $task->failure_code);
    }

    public function test_shared_or_reused_identity_is_never_sent_for_deletion(): void
    {
        $fake = new class extends \App\Services\FirebaseAccounts {
            public int $calls = 0;
            public function delete(string $uid): void { $this->calls++; }
        };
        app()->instance(\App\Services\FirebaseAccounts::class, $fake);
        DB::table('users')->update(['firebase_uid' => 'shared']);
        AccountDeletion::delete(1);
        $this->assertNotNull(DB::table('account_cleanup_tasks')->value('completed_at'));
        DB::table('account_cleanup_tasks')->update(['completed_at' => null, 'firebase_uid' => 'shared', 'identity_hash' => hash('sha256','shared')]);
        $this->assertSame(0, AccountDeletion::clean());
        $this->assertSame(0, $fake->calls);
        $this->assertSame('identity_review', DB::table('account_cleanup_tasks')->value('failure_code'));
    }

    public function test_cleanup_lifecycle_and_transient_failures_are_bounded(): void
    {
        $fake = new class extends \App\Services\FirebaseAccounts {
            public int $calls = 0;
            public function delete(string $uid): void { $this->calls++; throw new \RuntimeException('private data'); }
        };
        app()->instance(\App\Services\FirebaseAccounts::class, $fake);
        DB::table('users')->where('id', 1)->update(['firebase_uid' => 'fake-uid']);
        AccountDeletion::delete(1);
        for ($i=0; $i<12; $i++) {
            $this->travel(1)->day();
            AccountDeletion::clean();
        }
        $this->assertSame(8, $fake->calls);
        $task = DB::table('account_cleanup_tasks')->first();
        $this->assertSame('firebase_unavailable', $task->failure_code);
        $this->assertNotNull($task->review_at);
        $this->assertNull($task->completed_at);
    }

    public function test_only_confirmed_missing_identity_is_accepted_on_error(): void
    {
        $response = fn ($code, $message) => new \Illuminate\Http\Client\Response(
            new \GuzzleHttp\Psr7\Response($code, [], json_encode(['error'=>['message'=>$message]]))
        );
        \App\Services\FirebaseAccounts::checkDeletion($response(400, 'USER_NOT_FOUND'));
        try {
            \App\Services\FirebaseAccounts::checkDeletion($response(503, 'untrusted'));
            $this->fail();
        } catch (\RuntimeException $error) {
            $this->assertSame('firebase_transient', $error->getMessage());
        }
        $this->expectException(\App\Services\CleanupReviewRequired::class);
        $this->expectExceptionMessage('firebase_http_400');
        \App\Services\FirebaseAccounts::checkDeletion($response(400, 'untrusted'));
    }

    public function test_pre_migration_runaway_tasks_are_held_and_new_media_cleanup_still_works(): void
    {
        (require database_path('migrations/2026_12_19_210000_bound_account_cleanup_retries.php'))->down();
        DB::table('account_cleanup_tasks')->insert(['id'=>'fixture','user_id'=>99,'files'=>'[]','attempts'=>13012,'created_at'=>now()->subDays(45)]);
        AccountDeletion::delete(1);
        $this->artisan('accounts:cleanup')->assertExitCode(1);
        $this->assertNotNull(DB::table('account_cleanup_tasks')->where('user_id',1)->value('completed_at'));
        $this->assertSame(13012, DB::table('account_cleanup_tasks')->where('user_id',99)->value('attempts'));
        $this->assertNull(DB::table('account_cleanup_tasks')->where('user_id',99)->value('completed_at'));
    }
}
