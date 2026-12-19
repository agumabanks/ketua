<?php

namespace App\Console\Commands;

use App\Services\PaymentRouter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class AuditTopups extends Command
{
    protected $signature = 'payments:audit-topups {--date= : Filter by UTC order creation date (YYYY-MM-DD)}';
    protected $description = 'Compare local top-ups with credits and reversals. Aggregate output only, no provider calls';

    public function handle(): int
    {
        $date = $this->option('date');
        if ($date !== null && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]))) {
            $this->error('Use a valid YYYY-MM-DD date.');
            return self::INVALID;
        }
        $routed = PaymentRouter::installed();
        $reverseId = DB::getDriverName() === 'sqlite' ? "o.id || ':reversed'" : "CONCAT(o.id, ':reversed')";
        $orders = DB::table('commerce_orders as o')->where('o.kind','topup')
            ->leftJoin('users as u','u.id','=','o.user_id')
            ->leftJoin('cash_ledger as c','c.order_id','=','o.id')
            ->leftJoin('cash_ledger as r','r.order_id','=',DB::raw($reverseId))
            ->select(['o.id','o.status','o.user_id','o.currency_code','o.amount_minor','o.tracking_id',
                'u.id as current_user','u.qa_coin_mode','u.is_fake',
                'c.user_id as c_user','c.kind as c_kind','c.currency_code as c_currency','c.amount_minor as c_amount',
                'r.user_id as r_user','r.kind as r_kind','r.currency_code as r_currency','r.amount_minor as r_amount']);
        if (\Illuminate\Support\Facades\Schema::hasColumn('commerce_orders', 'subtotal_minor')) {
            $orders->addSelect('o.subtotal_minor', 'o.service_fee_minor');
        }
        if ($routed) $orders->addSelect('o.payment_provider','o.payment_review','o.provider_fee_minor');
        if ($date !== null) {
            $start = new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
            $orders->where('o.created_at','>=',$start)->where('o.created_at','<',$start->modify('+1 day'));
        }
        $groups = [];
        $exceptions = $mismatches = 0;
        foreach ($orders->orderBy('o.id')->cursor() as $o) {
            $cohort = !$o->current_user ? 'deleted' : (($o->qa_coin_mode || $o->is_fake) ? 'qa_or_demo' : 'standard');
            $provider = $routed ? ($o->payment_provider ?? 'unknown') : ($o->tracking_id ? 'legacy_tracked' : 'unknown');
            $key = json_encode([$provider,$cohort,$o->currency_code,$o->status], JSON_THROW_ON_ERROR);
            $groups[$key] ??= [
                'provider'=>$provider,'cohort'=>$cohort,'currency'=>$o->currency_code,'status'=>$o->status,
                'orders'=>0,'ordered_minor'=>0,'credits_minor'=>0,'reversals_minor'=>0,
                'known_fees_minor'=>0,'missing_fees'=>0,'ledger_mismatches'=>0,'review'=>0,
            ];
            $g = &$groups[$key];
            $amount = (int)($o->subtotal_minor ?? $o->amount_minor);
            $credited = in_array($o->status, ['settled','reversed'], true);
            $reversed = $o->status === 'reversed';
            $creditOk = $credited ? $o->c_kind === 'topup' && $o->c_user == $o->user_id
                && $o->c_currency === $o->currency_code && (int)$o->c_amount === $amount : $o->c_amount === null;
            $reverseOk = $reversed ? $o->r_kind === 'reversal' && $o->r_user == $o->user_id
                && $o->r_currency === $o->currency_code && (int)$o->r_amount === -$amount : $o->r_amount === null;
            $mismatch = !$creditOk || !$reverseOk || $amount + (int)($o->service_fee_minor ?? 0) !== (int)$o->amount_minor;
            $g['orders']++;
            $g['ordered_minor'] += (int)$o->amount_minor;
            // Keep amounts in their own currency even when a ledger row has drifted.
            if ($o->c_currency === $o->currency_code) $g['credits_minor'] += (int)$o->c_amount;
            if ($o->r_currency === $o->currency_code) $g['reversals_minor'] += (int)$o->r_amount;
            if ($credited && !isset($o->provider_fee_minor)) $g['missing_fees']++;
            $g['known_fees_minor'] += (int)($o->provider_fee_minor ?? 0);
            if ($mismatch) {
                $mismatches++;
                $g['ledger_mismatches']++;
            }
            if ($mismatch || !$o->current_user || !$o->tracking_id || $provider === 'unknown'
                || !empty($o->payment_review) || !in_array($o->status,['settled','failed','reversed'],true)) {
                $g['review']++;
                $exceptions++;
            }
            unset($g);
        }
        $this->line(json_encode(['created_utc'=>$date,'orders_for_review'=>$exceptions,
            'ledger_mismatches'=>$mismatches,'groups'=>array_values($groups)], JSON_THROW_ON_ERROR));
        return $exceptions ? self::FAILURE : self::SUCCESS;
    }
}
