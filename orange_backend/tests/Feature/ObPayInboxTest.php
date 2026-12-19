<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\{Cache, DB, Http, Schema};
use Illuminate\Support\Str;

class ObPayInboxTest extends ExploreOperationsFixture
{
    private string $ref;
    private const SECRET = 'local-inbox-test-secret';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['payments.obpay.merchant_id'=>'fixture', 'payments.obpay.webhook_secret'=>self::SECRET, 'payments.obpay.key'=>'fixture-key']);
        if (!Schema::hasTable('payment_routing')) (require database_path('migrations/2026_12_19_010000_payment_routing.php'))->up();
        (require database_path('migrations/2026_12_19_020000_create_obpay_webhook_events.php'))->up();
        $this->ref = (string) Str::uuid();
        DB::table('commerce_orders')->insert([
            'id'=>$this->ref, 'user_id'=>1, 'kind'=>'topup', 'idempotency_key'=>Str::uuid()->toString(),
            'amount_minor'=>1800, 'currency_code'=>'UGX', 'status'=>'pending', 'snapshot'=>'{}',
            'payment_provider'=>'obpay', 'provider_merchant'=>'fixture', 'provider_reference'=>$this->ref,
            'tracking_id'=>$this->ref, 'created_at'=>now(), 'updated_at'=>now(),
        ]);
    }

    private function deliver(string $event = 'collection.success', bool $tamper = false)
    {
        $body = json_encode(['event'=>$event, 'data'=>['reference'=>$this->ref, 'type'=>'collection']], JSON_PRETTY_PRINT);
        return $this->call('POST', '/api/payments/obpay/webhook', [], [], [], [
            'CONTENT_TYPE'=>'application/json',
            'HTTP_X_OBPAY_SIGNATURE'=>hash_hmac('sha256', $body, self::SECRET),
        ], $body.($tamper ? ' ' : ''));
    }

    private function fakeProvider(int $amount = 1800): void
    {
        Http::fake([
            '*/ping'=>Http::response(['success'=>true,'data'=>['merchant_id'=>'fixture','live'=>true]]),
            '*/transactions/'.$this->ref=>Http::response(['success'=>true, 'data'=>[
                'reference'=>$this->ref, 'currency'=>'UGX', 'type'=>'collection', 'status'=>'success',
                'amount'=>$amount, 'fee_amount'=>25,
            ]]),
        ]);
    }

    public function test_raw_signature_and_test_ping_do_not_authorize_credit(): void
    {
        $this->deliver('collection.success', true)->assertStatus(401);
        $this->deliver('test.ping')->assertNoContent();
        $this->deliver('payout.success')->assertNoContent();
        $this->assertSame(1, DB::table('obpay_webhook_events')->count());
        $this->assertTrue(Cache::has('obpay:inbox:tested'));
        $this->artisan('payments:obpay-inbox')->assertExitCode(0);
        $this->assertTrue(Cache::has('obpay:inbox:heartbeat'));
        $this->assertSame(0, DB::table('cash_ledger')->count());
        Http::assertNothingSent();
    }

    public function test_duplicate_events_are_acknowledged_and_credit_once_only_after_verification(): void
    {
        $this->fakeProvider();
        $this->deliver()->assertNoContent();
        $this->deliver()->assertNoContent();
        $this->assertSame(1, DB::table('obpay_webhook_events')->count());
        $this->assertSame(0, DB::table('cash_ledger')->count());
        $this->artisan('payments:obpay-inbox --status')->assertExitCode(0);
        Http::assertNothingSent();
        $this->artisan('payments:obpay-inbox')->assertExitCode(0);
        $this->deliver()->assertNoContent();
        $this->artisan('payments:obpay-inbox')->assertExitCode(0);
        $this->assertSame('done', DB::table('obpay_webhook_events')->value('state'));
        $this->assertSame(501800, DB::table('cash_wallets')->where('user_id',1)->value('balance_minor'));
        $this->assertSame(1, DB::table('cash_ledger')->count());
        Http::assertSentCount(2);
    }

    public function test_foreign_provider_reference_goes_to_review_without_lookup(): void
    {
        DB::table('commerce_orders')->update(['payment_provider'=>'pesapal']);
        $this->deliver()->assertNoContent();
        $this->artisan('payments:obpay-inbox')->assertExitCode(1);
        $this->assertSame('unknown_reference', DB::table('obpay_webhook_events')->value('reason'));
        $this->assertFalse(Cache::has('obpay:inbox:heartbeat'));
        Http::assertNothingSent();
    }

    public function test_mismatched_confirmed_amount_must_not_credit(): void
    {
        $this->fakeProvider(1799);
        $this->deliver()->assertNoContent();
        $this->artisan('payments:obpay-inbox')->assertExitCode(1);
        $this->assertSame('review', DB::table('obpay_webhook_events')->value('state'));
        $this->assertSame(0, DB::table('cash_ledger')->count());
    }

    public function test_uncertain_lookup_does_not_repeat_immediately(): void
    {
        Http::fake(['*'=>Http::response([], 503)]);
        $this->deliver()->assertNoContent();
        $this->artisan('payments:obpay-inbox')->assertExitCode(0);
        $this->artisan('payments:obpay-inbox')->assertExitCode(0);
        $this->assertSame(1, DB::table('obpay_webhook_events')->value('attempts'));
        $this->assertSame('queued', DB::table('obpay_webhook_events')->value('state'));
        $this->assertSame(0, DB::table('cash_ledger')->count());
        Http::assertSentCount(1);
    }
}
