<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;

class ExplorePayments {
    public static function hostSnapshot(?int $owner,string $category,string $endsAt): array {
        if(!$owner)return [];
        if(!EarnerAccess::approved($owner,$category))throw new \DomainException('This provider is not approved for this service.');
        $share=DB::table('earning_policy')->where('id',1)->value('host_creator_bps');
        if($share===null)throw new \DomainException('Host payment setup is awaiting administrator revenue-share configuration.');
        return ['creator_id'=>$owner,'host_bps'=>(int)$share,'service_category'=>$category,'service_ends_at'=>$endsAt];
    }
    public static function reservationPrice(int $id,int $buyer,string $currency): array {
        $reservation=DB::table('place_reservations')->where('id',$id)->where('user_id',$buyer)->first();
        if(!$reservation)throw new \DomainException('Reservation not found.');
        $place=DB::table('place_listings')->where('id',$reservation->listing_id)->lockForUpdate()->first();
        $reservation=DB::table('place_reservations')->where('id',$id)->lockForUpdate()->first();
        if(ReservationHolds::expired($reservation))throw new \DomainException('Payment deadline expired. Make a new reservation.');
        if(!PlaceAudience::visible($place,$buyer))throw new \DomainException('This listing is unavailable.');
        if(!$place || !$place->published || $place->status!=='approved' || $reservation->status!=='confirmed' || $reservation->payment_status!=='unpaid' || $reservation->currency_code!==$currency)throw new \DomainException('Only an unpaid, confirmed reservation can be paid.');
        if((int)$place->owner_id===$buyer)throw new \DomainException('You cannot pay yourself for a reservation.');
        $slots=DB::table('place_reservation_slots as rs')->join('place_slots as s','s.id','=','rs.slot_id')->where('rs.reservation_id',$id)->get(['s.starts_at','s.ends_at','s.enabled']);
        if($slots->isEmpty()||$slots->contains(fn($slot)=>!$slot->enabled||$slot->starts_at<=now()))throw new \DomainException('This reservation has expired availability.');
        return ['amount_minor'=>(int)$reservation->total_minor,'snapshot'=>json_encode(self::hostSnapshot($place->owner_id,EarnerAccess::placeCategory($place->category),$slots->max('ends_at'))+['reservation_id'=>$id])];
    }
    public static function applyReservation($order): void {
        $snapshot=json_decode($order->snapshot,true);
        $updated=DB::table('place_reservations')->where('id',$snapshot['reservation_id'])->where('user_id',$order->user_id)->where('status','confirmed')->where('payment_status','unpaid')->update(['payment_status'=>'paid','payment_order_id'=>$order->id,'updated_at'=>now()]);
        if(!$updated)throw new \DomainException('Reservation payment changed. Refresh before paying.');
        self::hostSale($order);
    }
    public static function hostSale($order): void {
        $snapshot=json_decode($order->snapshot,true);
        if(empty($snapshot['creator_id']))return;
        DB::table('creator_sales')->insert(['order_id'=>$order->id,'creator_id'=>$snapshot['creator_id'],'currency_code'=>$order->currency_code,'gross_minor'=>$order->amount_minor,'source_kind'=>$order->kind,'service_category'=>$snapshot['service_category'],'creator_bps'=>$snapshot['host_bps'],'service_ends_at'=>$snapshot['service_ends_at'],'created_at'=>now(),'updated_at'=>now()]);
    }
    // Caller holds the buyer and listing/event locks. Refunds return to the same
    // cash wallet; provider payouts cannot be silently undone.
    public static function refund(?string $id): void {
        if(!$id)return;
        $order=DB::table('commerce_orders')->where('id',$id)->lockForUpdate()->first();
        if(!$order || $order->status==='refunded')return;
        if($order->status!=='settled'||!in_array($order->kind,['reservation','ticket'],true))throw new \DomainException('This order needs payment support review.');
        $sale=DB::table('creator_sales')->where('order_id',$id)->lockForUpdate()->first();
        if($sale && in_array($sale->status,['reserved','paid'],true))throw new \DomainException('Host payout is already in progress. Contact support for refund review.');
        DB::table('cash_wallets')->where('user_id',$order->user_id)->where('currency_code',$order->currency_code)->lockForUpdate()->first();
        DB::table('cash_wallets')->insertOrIgnore(['user_id'=>$order->user_id,'currency_code'=>$order->currency_code,'balance_minor'=>0,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('cash_wallets')->where('user_id',$order->user_id)->where('currency_code',$order->currency_code)->increment('balance_minor',$order->amount_minor);
        DB::table('cash_ledger')->insert(['order_id'=>$id.':refund','user_id'=>$order->user_id,'currency_code'=>$order->currency_code,'amount_minor'=>$order->amount_minor,'kind'=>'refund','created_at'=>now(),'updated_at'=>now()]);
        DB::table('commerce_orders')->where('id',$id)->update(['status'=>'refunded','updated_at'=>now()]);
        if($sale)DB::table('creator_sales')->where('id',$sale->id)->update(['status'=>'refunded','net_minor'=>0,'updated_at'=>now()]);
    }
}
