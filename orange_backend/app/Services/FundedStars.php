<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;

class FundedStars
{
    public static function issue($order, int $quantity): void {
        DB::table('star_funding_lots')->insertOrIgnore(['user_id'=>$order->user_id,'source_order'=>$order->id,
            'currency_code'=>$order->currency_code,'stars_remaining'=>$quantity,'value_remaining'=>$order->amount_minor,'created_at'=>now(),'updated_at'=>now()]);
    }

    public static function summary(int $user): array {
        if (!\Illuminate\Support\Facades\Schema::hasTable('star_transactions')) return ['stars_received'=>0,'paid_stars_received'=>0,'star_receipts'=>[]];
        $legacy=DB::table('like_profiles as l')->where('l.user_id',$user)->where('l.star',1)
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('star_transactions as t')->whereColumn('t.sender_id','l.my_user_id')->whereColumn('t.receiver_id','l.user_id'))->count();
        return ['stars_received'=>$legacy+DB::table('star_transactions')->where('receiver_id',$user)->count(),
            'paid_stars_received'=>DB::table('star_transactions')->where('receiver_id',$user)->where('gross_minor','>',0)->count(),
            'star_receipts'=>DB::table('star_transactions as t')->leftJoin('gift_cash_earnings as e','e.star_transaction_id','=','t.id')
                ->where('t.receiver_id',$user)->orderByDesc('t.id')->limit(50)
                ->get(['t.id','t.funding_type','t.currency_code','t.gross_minor','t.created_at','e.net_minor','e.status'])];
    }

    /** Caller holds both account locks and the sender's entitlement lock. */
    public static function deliver(int $sender,int $receiver,bool $included,?string $key): array {
        $lot=$included?null:DB::table('star_funding_lots')->where('user_id',$sender)->where('stars_remaining','>',0)->orderBy('id')->lockForUpdate()->first();
        $value=0;
        if($lot){
            $value=$lot->stars_remaining===1?(int)$lot->value_remaining:intdiv($lot->value_remaining,$lot->stars_remaining);
            DB::table('star_funding_lots')->where('id',$lot->id)->update(['stars_remaining'=>$lot->stars_remaining-1,'value_remaining'=>$lot->value_remaining-$value,'updated_at'=>now()]);
        }
        $funded=$lot && $value>0 && FundedCoins::sourceSafe($lot->source_order) && !DB::table('users')->where('id',$receiver)->value('qa_coin_mode');
        $id=DB::table('star_transactions')->insertGetId(['sender_id'=>$sender,'receiver_id'=>$receiver,'client_key'=>$key,
            'funding_type'=>$included?'included':($lot?'purchased':'untracked'),
            'source_order'=>$lot?->source_order,'currency_code'=>$lot?->currency_code,'gross_minor'=>$funded?$value:0,'created_at'=>now(),'updated_at'=>now()]);
        if($funded) DB::table('gift_cash_earnings')->insert(['gift_transaction_id'=>null,'star_transaction_id'=>$id,
            'creator_id'=>$receiver,'source_order'=>$lot->source_order,'currency_code'=>$lot->currency_code,'gross_minor'=>$value,
            'creator_bps'=>DB::table('earning_policy')->where('id',1)->value('gift_creator_bps'),'created_at'=>now(),'updated_at'=>now()]);
        return ['transaction_id'=>$id,'recipient_earning_pending'=>(bool)$funded];
    }
}
