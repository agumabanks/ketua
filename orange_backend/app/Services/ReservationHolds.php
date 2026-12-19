<?php
namespace App\Services;
use Illuminate\Support\Facades\{DB,Schema};

class ReservationHolds
{
    public static function active($query, string $prefix = 'r.'): void {
        $query->where(function($confirmed) use ($prefix) {
            $confirmed->where($prefix.'status','confirmed');
            if(Schema::hasColumn('place_reservations','payment_due_at')) {
                $confirmed->where(fn($paid)=>$paid->where($prefix.'payment_status','!=','unpaid')
                    ->orWhereNull($prefix.'payment_due_at')->orWhere($prefix.'payment_due_at','>',now()));
            }
        })->orWhere(fn($requested)=>$requested->where($prefix.'status','requested')->where($prefix.'created_at','>',now()->subDay()));
    }
    public static function expired($reservation): bool {
        return $reservation->status==='confirmed' && ($reservation->payment_status??null)==='unpaid'
            && !empty($reservation->payment_due_at) && \Carbon\Carbon::parse($reservation->payment_due_at)->lte(now());
    }
    public static function expire(int $limit=500): int {
        $ids=DB::table('place_reservations')->where('status','confirmed')->where('payment_status','unpaid')->where('payment_due_at','<=',now())->limit($limit)->pluck('id');
        $count=0;
        foreach($ids as $id) DB::transaction(function()use($id,&$count){
            $row=DB::table('place_reservations')->find($id); if(!$row)return;
            DB::table('users')->where('id',$row->user_id)->lockForUpdate()->first();
            DB::table('place_listings')->where('id',$row->listing_id)->lockForUpdate()->first();
            $row=DB::table('place_reservations')->where('id',$id)->lockForUpdate()->first();
            if(self::expired($row)) $count+=DB::table('place_reservations')->where('id',$id)->update(['status'=>'expired','updated_at'=>now()]);
        });
        return $count;
    }
}
