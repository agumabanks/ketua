<?php

namespace Tests\Feature;

use App\Http\Controllers\EarningsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EarningApplicationTest extends ProfileFixture
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('ALTER TABLE users ADD COLUMN qa_coin_mode INTEGER DEFAULT 0');
        DB::statement('ALTER TABLE users ADD COLUMN is_notification INTEGER DEFAULT 0');
        DB::statement('ALTER TABLE user_notification ADD COLUMN message TEXT');
        DB::statement('ALTER TABLE user_notification ADD COLUMN created_at TEXT');
        DB::statement('ALTER TABLE user_notification ADD COLUMN updated_at TEXT');
        DB::statement('CREATE TABLE earner_accounts (user_id INTEGER PRIMARY KEY, status TEXT, note TEXT, created_at TEXT, updated_at TEXT)');
        (require database_path('migrations/2026_10_30_170000_preserve_earner_application_notes.php'))->up();
        DB::table('earner_accounts')->insert([
            'user_id'=>1, 'status'=>'pending', 'note'=>'I plan to publish cooking content and receive funded gifts.',
            'created_at'=>now(), 'updated_at'=>now(),
        ]);
    }

    public function test_review_preserves_the_applicants_plan_and_notifies_the_user(): void
    {
        (new EarningsController)->account(Request::create('/', 'POST', [
            'user_id'=>1, 'status'=>'approved', 'note'=>'Your cooking content plan is approved.',
        ]));
        $account=DB::table('earner_accounts')->where('user_id',1)->first();
        $this->assertSame('approved', $account->status);
        $this->assertSame('I plan to publish cooking content and receive funded gifts.', $account->note);
        $this->assertSame('Your cooking content plan is approved.', $account->review_note);
        $this->assertStringContainsString('Your cooking content plan is approved.', DB::table('user_notification')->value('message'));
    }

    public function test_blocked_applicant_cannot_be_approved(): void
    {
        DB::table('users')->where('id',1)->update(['is_block'=>1]);
        try {
            (new EarningsController)->account(Request::create('/', 'POST', [
                'user_id'=>1, 'status'=>'approved', 'note'=>'Approve this plan.',
            ]));
            $this->fail('Blocked applicant was approved.');
        } catch (ValidationException $e) {
            $this->assertSame('pending', DB::table('earner_accounts')->value('status'));
            $this->assertNull(DB::table('earner_accounts')->value('review_note'));
        }
    }

    public function test_admin_defaults_to_pending_applications_with_identity_and_pagination(): void
    {
        DB::table('users')->where('id',1)->update(['fullname'=>'Cooking Creator','username'=>'cook']);
        DB::table('earner_accounts')->insert(['user_id'=>2,'status'=>'approved','note'=>'Existing creator']);
        DB::statement('CREATE TABLE earning_policy (id INTEGER)');
        DB::statement('CREATE TABLE gift_cash_earnings (id INTEGER)');
        DB::statement('CREATE TABLE creator_sales (id INTEGER)');
        DB::statement('CREATE TABLE earning_withdrawals (created_at TEXT)');
        $controller=new EarningsController;
        $data=$controller->admin(Request::create('/earnings-admin'))->getData();
        $this->assertSame('pending',$data['accountFilter']);
        $this->assertSame(1,$data['accounts']->total());
        $this->assertSame('Cooking Creator',$data['accounts']->first()->fullname);
        $this->assertSame(1,(int)$data['accountCounts']->get('approved'));
        $all=$controller->admin(Request::create('/earnings-admin','GET',['account_status'=>'all']))->getData();
        $this->assertSame(2,$all['accounts']->total());
    }
}
