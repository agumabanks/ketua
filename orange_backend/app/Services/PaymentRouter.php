<?php

namespace App\Services;

use Illuminate\Support\Facades\{Cache, DB, Schema};

class PaymentRouter
{
    public function __construct(private KetuaPesapal $pesapal, private ObPay $obpay) {}

    /** Pre-migration orders can only be Pesapal. A migrated, unassigned row stays on hold. */
    public static function installed(): bool
    {
        return Schema::hasColumn('commerce_orders', 'payment_provider');
    }

    private function normalize(object $row): object
    {
        if (property_exists($row, 'payment_provider')) return $row;
        return (object) ((array) $row + [
            'payment_provider'=>'pesapal', 'provider_reference'=>$row->id, 'phone_last4'=>null,
            'submission_state'=>'legacy', 'next_check_at'=>null, 'check_attempts'=>0,
        ]);
    }

    public function route(bool $modern, bool $lock = false): string
    {
        if (!self::installed()) return 'pesapal';
        if (!Schema::hasTable('payment_routing')) return 'paused';
        $query = DB::table('payment_routing')->where('id', 1);
        $provider = ($lock ? $query->lockForUpdate() : $query)->value('provider');
        return match ($provider) {
            'obpay' => $modern ? 'obpay' : 'pesapal',
            'pesapal' => 'pesapal',
            default => 'paused',
        };
    }

    public function available(string $provider): bool
    {
        return match ($provider) {
            'obpay' => $this->obpay->ready(false),
            'pesapal' => $this->pesapal->configured(),
            default => false,
        };
    }

    public function present(object $order): array
    {
        $order = $this->normalize($order);
        $redirect = $order->status === 'pending' && $order->payment_provider === 'pesapal'
            && KetuaPesapal::trustedUrl($order->checkout_url ?? '');
        return [
            'id' => $order->id, 'idempotency_key' => $order->idempotency_key,
            'amount_minor' => (int)$order->amount_minor, 'currency_code' => $order->currency_code,
            'kind' => $order->kind, 'created_at' => $order->created_at, 'payment_provider' => $order->payment_provider,
            'status' => $order->status, 'phone_last4' => $order->phone_last4,
            'retry_after' => max(0, strtotime($order->next_check_at ?? '') - now()->timestamp),
            'next_action' => match (true) {
                $order->status !== 'pending' => $order->status,
                $redirect => 'redirect',
                $order->submission_state === 'prompt_sent' => 'await_prompt',
                default => 'check_status',
            },
        ];
    }

    // Only the transaction that inserted the order can call this method.
    // Unknown outcomes are always retained, even if persistence after HTTP fails.
    public function initiate(object $order, object $user, ?string $phone, ?string $name): void
    {
        try {
            $legacy = !property_exists($order, 'payment_provider');
            if (!$legacy && $order->payment_provider === 'obpay') {
                $changes = $this->obpay->submit($order, $phone, $name);
            } else {
                $result = $this->pesapal->start($order, $user);
                $changes = ['tracking_id'=>$result['order_tracking_id'], 'checkout_url'=>$result['redirect_url'],
                    'submission_state'=>'redirect', 'payment_review'=>null, 'next_check_at'=>now()->addMinutes(2)];
            }
            if ($legacy) {
                $changes = array_intersect_key($changes, array_flip(['tracking_id','checkout_url']));
            }
            DB::table('commerce_orders')->where('id', $order->id)->where('status','pending')
                ->update($changes + ['updated_at'=>now()]);
        } catch (\Throwable $e) {
            \Log::warning('Payment initiation needs verification', ['order_id'=>$order->id, 'exception'=>get_class($e)]);
        }
    }

    public function verify(object $order): string
    {
        return Cache::lock('ketua.reconcile.'.$order->id, 90)->block(2, function () use ($order) {
            $query = DB::table('commerce_orders')->where('id', $order->id)->where('kind','topup');
            $current = $query->first();
            $legacy = $current && !property_exists($current, 'payment_provider');
            if ($legacy) $current = $this->normalize($current);
            if (!$current || !$current->tracking_id || $current->provider_reference !== $current->id
                || !in_array($current->payment_provider, ['obpay','pesapal'], true)) {
                throw new \DomainException('Order requires manual review.');
            }
            $ob = $current->payment_provider === 'obpay';
            if ($current->status === 'reversed' || ($ob && $current->status !== 'pending')) return $current->status;
            if ($ob && strtotime($current->next_check_at ?? '') > now()->timestamp) return $current->status;

            $delay = $current->status === 'settled' ? 86400 : min(3600, 30 * (2 ** min(7, $current->check_attempts)));
            if (!$legacy) $query->update(['check_attempts'=>DB::raw('check_attempts + 1'), 'next_check_at'=>now()->addSeconds($delay)]);
            try {
                $details = $ob ? $this->obpay->verify($current) : $this->pesapal->status($current->tracking_id);
                if (($details['currency'] ?? null) !== 'UGX' || !is_numeric($details['amount'] ?? null)
                    || (float)$details['amount'] !== (float)$current->amount_minor
                    || !in_array($details['status_code'] ?? null, [0,1,2,3,'0','1','2','3'], true)) {
                    throw new \DomainException('Payment details do not match.');
                }
                $code = (int)$details['status_code'];
                if (($current->status === 'failed' && $code !== 2)
                    || ($current->status === 'settled' && !in_array($code, [1,3], true))
                    || ($current->status !== 'settled' && $code === 3)) {
                    throw new \DomainException('Conflicting payment status.');
                }
                return DB::transaction(function () use ($details, $current, $query, $legacy) {
                    Commerce::reconcile($current->id, $details);
                    $status = DB::table('commerce_orders')->where('id', $current->id)->value('status');
                    if ($legacy) {
                        $query->update(['updated_at'=>now()]);
                        return $status;
                    }
                    $changes = ['payment_review'=>null];
                    if ($status === 'pending' && $current->created_at < now()->subMinutes(30)->toDateTimeString()) {
                        $changes['payment_review'] = 'overdue';
                    }
                    if ($status === 'settled') $changes['next_check_at'] = now()->addDay();
                    if (isset($details['fee_minor'])) $changes['provider_fee_minor'] = $details['fee_minor'];
                    $query->update($changes);
                    return $status;
                });
            } catch (\Throwable $e) {
                if (!$legacy) $query->update(['payment_review'=>$e instanceof \DomainException ? 'mismatch' : 'unavailable']);
                throw $e;
            }
        });
    }
}
