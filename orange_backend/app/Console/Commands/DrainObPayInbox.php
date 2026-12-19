<?php

namespace App\Console\Commands;

use App\Services\PaymentRouter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Cache, DB, Schema};

final class DrainObPayInbox extends Command
{
    protected $signature = 'payments:obpay-inbox {--status : Display aggregate health without making provider requests}';
    protected $description = 'Verify signed ObPay collection notifications against pinned orders';

    public function handle(): int
    {
        if (!Schema::hasTable('obpay_webhook_events')) return $this->option('status') ? self::FAILURE : self::SUCCESS;
        if (!$this->option('status')) {
            $events = DB::table('obpay_webhook_events')->where('state', 'queued')
                ->where('next_attempt_at', '<=', now())->orderBy('next_attempt_at')->orderBy('id')->limit(30)->get();
            $deadline = microtime(true) + 40;
            foreach ($events as $event) {
                if (microtime(true) >= $deadline) break;
                $this->process($event);
            }
            Cache::put('obpay:inbox:heartbeat', true, now()->addMinutes(3));
        }
        $queued = DB::table('obpay_webhook_events')->where('state', 'queued');
        $review = DB::table('obpay_webhook_events')->where('state', 'review')->count();
        $overdue = (clone $queued)->where('next_attempt_at', '<', now()->subMinutes(10))->count();
        $this->line("Queued {$queued->count()}, review {$review}, overdue {$overdue}");
        if ($overdue || $review) {
            if (!$this->option('status')) Cache::forget('obpay:inbox:heartbeat');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }

    private function process(object $event): void
    {
        $attempt = $event->attempts + 1;
        $claimed = DB::table('obpay_webhook_events')->where('id', $event->id)
            ->where('state', 'queued')->where('attempts', $event->attempts)
            ->update(['attempts' => $attempt, 'next_attempt_at' => now()->addMinutes(3), 'updated_at' => now()]);
        if (!$claimed) return;

        $state = 'review';
        $reason = 'unknown_reference';
        $order = DB::table('commerce_orders')->where('kind', 'topup')->where('payment_provider', 'obpay')
            ->where('provider_reference', $event->reference)->first();
        if ($order && $order->id === $event->reference && $order->provider_reference === $event->reference
            && $order->provider_merchant === (string) config('payments.obpay.merchant_id')) {
            $reason = 'verification_unavailable';
            $state = 'queued';
            try {
                $status = app(PaymentRouter::class)->verify($order);
                if ($status === 'pending') {
                    $reason = 'awaiting_confirmation';
                } elseif (($status === 'settled' && $event->event === 'collection.success')
                    || ($status === 'failed' && $event->event === 'collection.failed')) {
                    $state = 'done';
                    $reason = null;
                } else {
                    $state = 'review';
                    $reason = 'status_conflict';
                }
            } catch (\DomainException $e) {
                $state = 'review';
                $reason = 'verification_conflict';
            } catch (\Throwable $e) {
                // Network and transport failures retain the original reference for retry.
            }
            if ($state === 'queued' && $attempt >= 10) $state = 'review';
        }
        DB::table('obpay_webhook_events')->where('id', $event->id)->where('attempts', $attempt)
            ->update([
                'state' => $state, 'reason' => $reason, 'updated_at' => now(),
                'next_attempt_at' => $state === 'queued' ? now()->addSeconds(min(1800, 60 * 2 ** min(5, $attempt - 1))) : null,
            ]);
        if ($state === 'review') \Log::warning('ObPay delivery needs review', ['event_id' => $event->id, 'reason' => $reason]);
    }
}
