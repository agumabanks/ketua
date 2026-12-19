<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\{Artisan, DB, Http};

class AuditTopupsTest extends ExploreOperationsFixture
{
    private function order(string $status, string $date = '2026-12-19 23:59:59'): void
    {
        Http::preventStrayRequests();
        DB::table('commerce_orders')->insert(['id'=>'private-order','user_id'=>1,'kind'=>'topup',
            'tracking_id'=>'private-reference','currency_code'=>'UGX','amount_minor'=>5000,'status'=>$status,
            'created_at'=>$date,'payment_provider'=>'obpay','provider_fee_minor'=>80]);
    }

    private function entry(bool $reverse = false, int $user = 1): void
    {
        DB::table('cash_ledger')->insert(['order_id'=>'private-order'.($reverse ? ':reversed' : ''),
            'user_id'=>$user,'currency_code'=>'UGX','amount_minor'=>$reverse ? -5000 : 5000,
            'kind'=>$reverse ? 'reversal' : 'topup']);
    }

    public function test_reversal_requires_both_entries_and_does_not_cancel_a_wrong_owner(): void
    {
        $this->order('reversed');
        $this->entry();
        $this->assertSame(1, Artisan::call('payments:audit-topups'));
        $this->entry(true, 2);
        $this->assertSame(1, Artisan::call('payments:audit-topups'));
        $this->assertSame(1,json_decode(Artisan::output(),true)['ledger_mismatches']);
        DB::table('cash_ledger')->update(['user_id'=>1]);
        $this->assertSame(0, Artisan::call('payments:audit-topups --date=2026-12-19'));
        $out = Artisan::output();
        $this->assertStringNotContainsString('private-', $out);
        $row = json_decode($out,true)['groups'][0];
        $this->assertSame(5000,$row['credits_minor']);
        $this->assertSame(-5000,$row['reversals_minor']);
        $this->assertSame(80,$row['known_fees_minor']);
        $this->assertSame(0, Artisan::call('payments:audit-topups --date=2026-12-20'));
        $this->assertSame([],json_decode(Artisan::output(),true)['groups']);
        $this->assertSame(2, Artisan::call('payments:audit-topups --date=2026-02-29'));
    }

    public function test_legacy_pending_is_held_without_issuing_credit_or_exposing_references(): void
    {
        $this->order('pending');
        DB::table('commerce_orders')->update(['payment_provider'=>null,'tracking_id'=>null]);
        (require database_path('migrations/2026_12_19_010000_payment_routing.php'))->down();
        $this->assertSame(1, Artisan::call('payments:audit-topups'));
        $result = json_decode(Artisan::output(),true);
        $this->assertSame(1,$result['orders_for_review']);
        $this->assertSame(0,$result['ledger_mismatches']);
        $this->assertSame('unknown',$result['groups'][0]['provider']);
        $this->assertSame(0,DB::table('cash_ledger')->count());
        $this->entry();
        $this->assertSame(1, Artisan::call('payments:audit-topups'));
        $this->assertSame(1,json_decode(Artisan::output(),true)['ledger_mismatches']);
    }
}
