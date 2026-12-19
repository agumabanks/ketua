<?php

namespace App\Console\Commands;

use App\Services\PaymentRouter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile {--limit=50} {--dry-run}';
    protected $description = 'Verify due top-ups and review Pesapal settlements for reversals';

    public function handle(PaymentRouter $router): int
    {
        $limit = max(1,min(200,(int)$this->option('limit')));
        if (!PaymentRouter::installed()) {
            $orders = DB::table('commerce_orders')->where('kind','topup')->whereNotNull('tracking_id')
                ->whereIn('status',['pending','settled'])->where('created_at','>',now()->subDays(30))
                ->orderBy('updated_at')->limit($limit)->get();
            $this->info("{$orders->count()} pre-migration top-ups eligible.");
            if ($this->option('dry-run')) return self::SUCCESS;
            return $this->verifyOrders($router, $orders);
        }
        $due = DB::table('commerce_orders')->where('kind','topup')
            ->whereIn('payment_provider',['pesapal','obpay'])->whereNotNull('tracking_id')
            ->where(fn($q)=>$q->whereNull('payment_review')->orWhereIn('payment_review',['overdue','unavailable']))
            ->where(fn($q)=>$q->whereNull('next_check_at')->orWhere('next_check_at','<=',now()))
            ->orderBy('next_check_at')->orderBy('created_at')->orderBy('id');
        $pending = (clone $due)->where('status','pending')->limit($limit)->get();
        // ObPay terminal states are final. Only Pesapal requires reversal polling.
        $reversals = (clone $due)->where('status','settled')->where('payment_provider','pesapal')
            ->where('created_at','>',now()->subDays(30))->limit(max(1,intdiv($limit,4)))->get();
        $review = DB::table('commerce_orders')->where('kind','topup')->whereNotNull('payment_review')->count();
        $this->info("{$pending->count()} pending, {$reversals->count()} reversal checks due, $review flagged for review.");
        if ($this->option('dry-run')) return self::SUCCESS;
        return $this->verifyOrders($router, $pending->concat($reversals));
    }

    private function verifyOrders(PaymentRouter $router, iterable $orders): int
    {
        $failures = 0;
        foreach ($orders as $order) {
            try {
                $router->verify($order);
            } catch (\Throwable $e) {
                ++$failures;
                \Log::warning('Payment verification deferred', ['order_id'=>$order->id,'exception'=>get_class($e)]);
            }
        }
        return $failures ? self::FAILURE : self::SUCCESS;
    }
}
