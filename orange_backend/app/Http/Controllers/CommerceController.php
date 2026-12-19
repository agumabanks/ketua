<?php

namespace App\Http\Controllers;

use App\Services\{Commerce, ObPay, PaymentRouter, SystemControl};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CommerceController extends Controller
{
    public function wallet(Request $request)
    {
        $me = auth('app_users')->user();
        $router = app(PaymentRouter::class);
        $modern = $request->integer('payment_version') >= 2;
        $provider = $router->route($modern);
        $pending = DB::table('commerce_orders')->where('user_id', $me->id)
            ->where('kind','topup')->where('status','pending')->orderByDesc('created_at')
            ->when(!$modern, fn($q) => $q->when(PaymentRouter::installed(), fn($q) => $q->where('payment_provider', 'pesapal'))->limit(10))
            ->get()->map(fn($order) => $router->present($order));
        return response()->json([
            'status'=>true, 'gift_coins'=>(int)($me->wallet ?? 0),
            'wallets'=>DB::table('cash_wallets')->where('user_id',$me->id)->get(['currency_code','balance_minor','frozen']),
            'coin_packs'=>DB::table('super_like_packs')->where('reward_type','coins')->where('enabled',true)
                ->when(!$me->qa_coin_mode,fn($q)=>$q->where('qa_only',false))->get(),
            'payments_available'=>$router->available($provider), 'payment_provider'=>$provider, 'service_fee_bps'=>$provider === 'obpay' ? (int) config('payments.fees.obpay_service_bps', 675) : 0,
            'pending_orders'=>$pending,
            'transactions'=>DB::table('cash_ledger')->where('user_id',$me->id)->orderByDesc('id')
                ->limit(50)->get(['currency_code','amount_minor','kind','created_at']),
        ]);
    }

 private function validated(Request $r):array{return $r->validate(['kind'=>'required|in:topup,plan,pack,ticket,content,reservation','item_id'=>'nullable|string|max:80','period_days'=>'nullable|integer|min:1|max:366','currency_code'=>'required|regex:/^[A-Z]{3}$/|exists:currencies,code','amount_minor'=>'nullable|integer|min:1|max:1000000000','expected_amount_minor'=>'nullable|integer|min:1|max:1000000000','idempotency_key'=>'required|uuid']);}
 private function order(array $v,int $id, ?bool &$created = null){$old=DB::table('commerce_orders')->where('user_id',$id)->where('idempotency_key',$v['idempotency_key'])->first();if($old){$created=false;if($old->kind!==$v['kind'] || (string)$old->item_id!==(string)($v['item_id']??'') || $old->currency_code!==$v['currency_code'] || ($v['kind']==='topup' && (int)($old->subtotal_minor ?? $old->amount_minor)!=(int)($v['amount_minor']??0)) || ($v['kind']==='plan' && ($old->period_days??30)!=($v['period_days']??30)))throw new \DomainException('Checkout retry conflicts with original purchase');return $old;}
  $price=Commerce::price($v,$id);if(DB::table('users')->where('id',$id)->value('qa_coin_mode')||DB::table('cash_ledger')->where('user_id',$id)->where('kind','qa_credit')->exists()){$snapshot=json_decode($price['snapshot'],true);$snapshot['cash_eligible']=false;$price['snapshot']=json_encode($snapshot);}if(isset($v['expected_amount_minor']) && !in_array((int)$v['expected_amount_minor'], [(int)$price['amount_minor'], (int)($price['subtotal_minor'] ?? $price['amount_minor'])], true))throw new \DomainException('Price changed. Refresh before buying.');$created=true;$uuid=(string)Str::uuid();DB::table('commerce_orders')->insert(['id'=>$uuid,'user_id'=>$id,'idempotency_key'=>$v['idempotency_key'],'kind'=>$v['kind'],'item_id'=>$v['item_id']??null,'period_days'=>$v['kind']==='plan'?($v['period_days']??30):null,'currency_code'=>$v['currency_code'],'amount_minor'=>$price['amount_minor'],'subtotal_minor'=>$price['subtotal_minor'] ?? $price['amount_minor'],'service_fee_minor'=>$price['service_fee_minor'] ?? 0,'service_fee_bps'=>$price['service_fee_bps'] ?? 0,'snapshot'=>$price['snapshot'],'created_at'=>now(),'updated_at'=>now()]);return DB::table('commerce_orders')->find($uuid);
 }
 public function purchase(Request $r){$v=$this->validated($r);$id=auth('app_users')->user()?->id;if($v['kind']==='topup')return response()->json(['status'=>false,'message'=>'Use mobile money to top up.'],422);
  try{return DB::transaction(function()use($v,$id){DB::table('users')->where('id',$id)->lockForUpdate()->first();$o=$this->order($v,$id);if($o->status==='settled')return response()->json(['status'=>true,'order_id'=>$o->id,'message'=>'Already purchased.']);if($o->status!=='pending')throw new \DomainException('Order unavailable');$wallet=DB::table('cash_wallets')->where('user_id',$id)->where('currency_code',$o->currency_code)->lockForUpdate()->first();if(!$wallet || $wallet->frozen || $wallet->balance_minor<$o->amount_minor)throw new \DomainException('Insufficient account balance. Top up first.');DB::table('cash_wallets')->where('id',$wallet->id)->decrement('balance_minor',$o->amount_minor);Commerce::apply($o);DB::table('cash_ledger')->insert(['order_id'=>$o->id,'user_id'=>$id,'currency_code'=>$o->currency_code,'amount_minor'=>-$o->amount_minor,'kind'=>$o->kind,'created_at'=>now(),'updated_at'=>now()]);DB::table('commerce_orders')->where('id',$o->id)->update(['status'=>'settled','updated_at'=>now()]);return response()->json(['status'=>true,'order_id'=>$o->id,'message'=>'Purchase complete.']);});}catch(\DomainException $e){return response()->json(['status'=>false,'message'=>$e->getMessage()],409);}
 }

    public function topup(Request $request)
    {
        if (SystemControl::enabled('maintenance_mode') || SystemControl::enabled('read_only_mode') || !SystemControl::get('new_topups_enabled', true)) {
            return response()->json(['status'=>false,'message'=>'Top-ups are temporarily paused. Please try again later.'], 503);
        }
        $v = $this->validated($request);
        if ($v['kind'] !== 'topup') return response()->json(['status'=>false], 422);
        $request->validate([
            'payment_version'=>'sometimes|integer|min:1',
            'payment_provider'=>'sometimes|in:pesapal,obpay,paused',
            'phone_number'=>'nullable|string|max:32',
            'customer_name'=>'nullable|string|max:120',
        ]);
        $router = app(PaymentRouter::class);
        $me = auth('app_users')->user();
        try {
            [$order,$created,$phone,$name] = DB::transaction(function () use ($router,$v,$me,$request) {
                if (!DB::table('users')->where('id', $me->id)->lockForUpdate()->first()) {
                    throw new \DomainException('User unavailable.');
                }
                $provider = $router->route($request->integer('payment_version') >= 2, true);
                $v['payment_provider'] = $provider;
                $order = $this->order($v, $me->id, $created);
                if (!$created) return [$order,false,null,null];
                if ($request->has('payment_provider') && $request->input('payment_provider') !== $provider) {
                    throw new \DomainException('Payment method changed. Refresh your wallet first.');
                }
                if (!$router->available($provider)) throw new \DomainException('Mobile money unavailable. Refresh your wallet.');
                if (!property_exists($order, 'payment_provider')) {
                    if ($provider !== 'pesapal') throw new \DomainException('Refresh before paying.');
                    return [$order,true,null,null];
                }
                $fields = [
                    'payment_provider'=>$provider, 'provider_reference'=>$order->id,
                    'submission_state'=>'uncertain', 'next_check_at'=>now()->addSeconds(30),
                ];
                $phone = $name = null;
                if ($provider === 'obpay') {
                    if ($request->input('payment_provider') !== 'obpay') {
                        throw new \DomainException('Confirm the payment method before continuing.');
                    }
                    $phone = ObPay::phone($request->input('phone_number'));
                    $name = trim($request->input('customer_name') ?: ($me->fullname ?? ''));
                    if ($name === '') throw new \DomainException('Confirm your full name before continuing.');
                    $fields += [
                        'tracking_id'=>$order->id, 'provider_merchant'=>config('payments.obpay.merchant_id'),
                        'phone_last4'=>substr($phone, -4),
                    ];
                } else {
                    $fields['payment_review'] = 'awaiting_tracking';
                }
                DB::table('commerce_orders')->where('id', $order->id)->update($fields);
                return [DB::table('commerce_orders')->find($order->id),true,$phone,$name];
            });

            if ($created) $router->initiate($order, $me, $phone, $name);
            $current = DB::table('commerce_orders')->find($order->id);
            if (!in_array($current->status, ['pending','settled'], true)) {
                throw new \DomainException('This payment is closed. Start a new top-up.');
            }
            $data = $router->present($current);
            $data['order_id'] = $current->id;
            $data['settled'] = $current->status === 'settled';
            if ($data['next_action'] === 'redirect') $data['checkout_url'] = $current->checkout_url;
            if ($data['next_action'] === 'check_status') {
                $data['message'] = 'Checking your original payment. Do not send another payment.';
            }
            return response()->json(['status'=>true] + $data);
        } catch (\DomainException $e) {
            $notSubmitted = !DB::table('commerce_orders')->where('user_id',$me->id)
                ->where('idempotency_key',$v['idempotency_key'])->exists();
            return response()->json(['status'=>false,'not_submitted'=>$notSubmitted,'message'=>$e->getMessage()],409);
        } catch (\Throwable $e) {
            \Log::warning('Payment checkout unavailable', ['exception'=>get_class($e)]);
            return response()->json(['status'=>false,'message'=>'Check the original payment before trying again.'],503);
        }
    }

    public function status(Request $request)
    {
        $v = $request->validate([
            'order_id'=>'required_without:idempotency_key|uuid',
            'idempotency_key'=>'required_without:order_id|uuid',
        ]);
        $order = DB::table('commerce_orders')->where('user_id',auth('app_users')->id())->where('kind','topup')
            ->when(isset($v['order_id']), fn($q) => $q->where('id',$v['order_id']))
            ->when(isset($v['idempotency_key']), fn($q) => $q->where('idempotency_key',$v['idempotency_key']))->first();
        if (!$order) return response()->json(['status'=>false],404);
        $router = app(PaymentRouter::class);
        $message = null;
        if ($order->tracking_id && (!property_exists($order,'payment_provider') || $order->payment_provider) && $order->status === 'pending') {
            try {
                $router->verify($order);
            } catch (\Throwable $e) {
                $message = 'Verification unavailable. Your payment is retained.';
            }
        }
        $data = $router->present(DB::table('commerce_orders')->find($order->id));
        return response()->json(['status'=>true,'message'=>$message,'data'=>$data]);
    }

    public function ipn(Request $request)
    {
        $tracking = $request->input('OrderTrackingId');
        $reference = $request->input('OrderMerchantReference');
        if (!is_string($tracking) || strlen($tracking)>120 || !is_string($reference) || strlen($reference)>80) {
            return response()->json(['status'=>false],422);
        }
        $order = DB::table('commerce_orders')->where('kind','topup')->when(PaymentRouter::installed(), fn($q) => $q->where('payment_provider','pesapal'))
            ->where('id',$reference)->where('tracking_id',$tracking)->first();
        if (!$order) return response()->json(['status'=>false],404);
        try {
            app(PaymentRouter::class)->verify($order);
            return response()->json(['orderNotificationType'=>'IPNCHANGE','orderTrackingId'=>$tracking,
                'orderMerchantReference'=>$reference,'status'=>200]);
        } catch (\Throwable $e) {
            return response()->json(['status'=>false],503);
        }
    }

    public function callback()
    {
        return response('Return to KETUA and tap Check payment. Your account is updated only after payment verification.',200)
            ->header('Content-Type','text/plain');
    }
}
