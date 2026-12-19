<?php

namespace Tests\Feature;

use App\Http\Controllers\CommerceController;
use App\Services\{KetuaPesapal, PaymentRouter};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB, Http};
use Illuminate\Support\Str;

class PaymentRoutingTest extends ExploreOperationsFixture
{
    private KetuaPesapal $pesapal;
    private const ADMIN = '/payment-operations/providers';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->pesapal = new class extends KetuaPesapal {
            public array $orders = [];
            public function configured(): bool { return true; }
            public function start($order, $user): array {
                $this->orders[] = $order->id;
                return ['order_tracking_id'=>'track-'.$order->id, 'redirect_url'=>'https://pay.pesapal.com/test'];
            }
            public function status(string $tracking): array {
                return ['merchant_reference'=>substr($tracking,6),'amount'=>10000,'currency'=>'UGX','status_code'=>1];
            }
        };
        app()->instance(KetuaPesapal::class, $this->pesapal);
        config(['payments.admin_ids'=>[51], 'payments.obpay.merchant_id'=>'merchant',
            'payments.obpay.key'=>'fixture-key','payments.obpay.webhook_secret'=>'fixture-secret',
            'payments.obpay.approved'=>true]);
        Cache::put('obpay:inbox:heartbeat',true);
        Cache::put('obpay:inbox:tested',hash('sha256','merchant|fixture-secret'));
        $this->withSession(['admin_id'=>51, 'user_type'=>1, 'user_name'=>'staff', 'admin_mfa_verified'=>true,'admin_mfa_at'=>time()]);
    }

    private function gateway(bool $uncertain = false): void
    {
        Http::fake([
            '*/ping'=>Http::response(['success'=>true,'data'=>['merchant_id'=>'merchant','live'=>true]]),
            '*/collect'=>fn ($request) => $uncertain ? Http::response(['submission_state'=>'uncertain'],202) :
                Http::response(['success'=>true,'data'=>['reference'=>$request['reference'],'type'=>'collection',
                    'amount'=>10675,'currency'=>'UGX','status'=>'pending','prompt_sent'=>true,'checkout_url'=>null]]),
            '*/transactions/*'=>fn ($request) => Http::response(['success'=>true,'data'=>[
                'reference'=>basename($request->url()),'currency'=>'UGX','type'=>'collection','amount'=>10675,'status'=>'success']]),
        ]);
    }

    private function change(string $provider, int $version): array
    {
        return ['version'=>$version,'provider'=>$provider,'reason'=>'Controlled routing test','confirmed'=>1];
    }

    private function request(string $key, array $extras = []): Request
    {
        return Request::create('/', 'POST', $extras + [
            'kind'=>'topup','currency_code'=>'UGX','amount_minor'=>10000,'idempotency_key'=>$key,
        ]);
    }

    private function obpay(): array
    {
        return ['payment_version'=>2,'payment_provider'=>'obpay','phone_number'=>'0772000111','customer_name'=>'Test Payer'];
    }

    public function test_switch_preserves_orders_and_old_clients_and_pause_allows_recovery(): void
    {
        $this->gateway();
        $api = new CommerceController();
        $key = (string) Str::uuid();
        $legacy = $api->topup($this->request($key))->getData(true);
        $this->assertSame('redirect', $legacy['next_action']);
        $this->post(self::ADMIN, $this->change('obpay',1))->assertSessionHasNoErrors();
        $this->assertSame('obpay',DB::table('payment_routing')->value('provider'));
        $this->assertSame('pesapal',app(PaymentRouter::class)->route(false));
        $this->assertSame('obpay',app(PaymentRouter::class)->route(true));
        $old = $api->topup($this->request($key))->getData(true);
        $this->assertSame($legacy['order_id'],$old['order_id']);
        $this->assertCount(1, $this->pesapal->orders);

        $key2 = (string) Str::uuid();
        $prompt = $api->topup($this->request($key2,$this->obpay()))->getData(true);
        $this->assertSame('await_prompt', $prompt['next_action']);
        $this->assertSame('0111',$prompt['phone_last4']);
        $this->assertArrayNotHasKey('checkout_url',$prompt);
        $this->assertSame(0,DB::table('cash_ledger')->count());
        $this->post(self::ADMIN, $this->change('paused',2))->assertSessionHasNoErrors();
        $this->assertTrue($api->topup($this->request((string)Str::uuid()))->getData(true)['not_submitted']);
        $this->assertSame($prompt['order_id'],$api->topup($this->request($key2,$this->obpay()))->getData(true)['order_id']);
        $this->assertSame(2,DB::table('commerce_orders')->count());
        $this->assertSame(2,DB::table('payment_route_changes')->count());
        DB::table('commerce_orders')->update(['next_check_at'=>now()->subMinute()]);
        $this->artisan('payments:reconcile')->assertExitCode(0);
        $this->assertSame(2, DB::table('cash_ledger')->count());
        $this->assertSame(10675, $prompt['amount_minor']);
        $this->assertSame(10000, DB::table('cash_ledger')->where('order_id',$prompt['order_id'])->value('amount_minor'));
        $this->artisan('payments:audit-topups')->assertExitCode(0);
        $this->assertSame(520000, DB::table('cash_wallets')->where('user_id',1)->value('balance_minor'));
        $this->assertSame('settled',$api->status(Request::create('/','POST',['idempotency_key'=>$key2]))->getData(true)['data']['status']);
        Http::assertSentCount(3);
    }

    public function test_unknown_outcome_and_conflicting_retries_do_not_trigger_duplicate_prompts(): void
    {
        $this->gateway(true);
        DB::table('payment_routing')->update(['provider'=>'obpay']);
        $api = new CommerceController();
        $key = (string) Str::uuid();
        foreach ([1,2] as $n) {
            $result=$api->topup($this->request($key,$this->obpay()))->getData(true);
            $this->assertSame('check_status',$result['next_action']);
        }
        $this->assertSame(409,$api->topup($this->request($key,['amount_minor'=>20000]+$this->obpay()))->getStatusCode());
        $this->assertSame(1,DB::table('commerce_orders')->count());
        $this->assertSame('pending',$api->status(Request::create('/','POST',['idempotency_key'=>$key]))->getData(true)['data']['status']);
        Http::assertSentCount(2);
        $this->assertSame(0,DB::table('cash_ledger')->count());
    }

    public function test_activation_requires_approval_recent_mfa_readiness_and_version(): void
    {
        $this->withSession(['admin_id'=>52])->postJson(self::ADMIN,$this->change('paused',1))->assertForbidden();
        $this->withSession(['admin_id'=>51,'admin_mfa_at'=>time()-700])->postJson(self::ADMIN,$this->change('paused',1))->assertStatus(422);
        $this->withSession(['admin_mfa_at'=>time()])->postJson(self::ADMIN,$this->change('paused',5))->assertStatus(422);
        Cache::forget('obpay:inbox:heartbeat');
        $this->postJson(self::ADMIN,$this->change('obpay',1))->assertStatus(422);
        $this->withSession(['user_type'=>3])->postJson(self::ADMIN,$this->change('paused',1))->assertForbidden();
        $this->assertSame(0,DB::table('payment_route_changes')->count());
        $this->assertSame('pesapal',DB::table('payment_routing')->value('provider'));
        Http::assertNothingSent();
    }

    public function test_pre_migration_schema_preserves_pesapal_checkout_and_verification(): void
    {
        (require database_path('migrations/2026_12_19_010000_payment_routing.php'))->down();
        DB::statement('CREATE TABLE super_like_packs (id INTEGER PRIMARY KEY, reward_type TEXT, enabled INTEGER, qa_only INTEGER)');
        $api = new CommerceController();
        $key = (string) Str::uuid();
        $result = $api->topup($this->request($key))->getData(true);
        $this->assertSame('redirect',$result['next_action']);
        $this->assertSame($result['order_id'],$api->topup($this->request($key))->getData(true)['order_id']);
        $this->assertCount(1, $this->pesapal->orders);
        $this->assertSame('pesapal',$api->wallet(Request::create('/'))->getData(true)['pending_orders'][0]['payment_provider']);
        $this->get('/payment-operations?review=1')->assertOk()->assertSee('Pesapal is the current provider');
        $this->artisan('payments:reconcile --dry-run')->assertExitCode(0);
        $this->assertSame(0, DB::table('cash_ledger')->count());
        $ipn = Request::create('/', 'GET', ['OrderTrackingId'=>'track-'.$result['order_id'], 'OrderMerchantReference'=>$result['order_id']]);
        $this->assertSame(200, $api->ipn($ipn)->getStatusCode());
        $this->assertSame(1, DB::table('cash_ledger')->count());
        $this->assertSame('settled', $api->status(Request::create('/', 'POST', ['order_id'=>$result['order_id']]))->getData(true)['data']['status']);
        Http::assertNothingSent();
    }
}
