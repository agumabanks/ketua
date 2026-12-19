<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;

class LiveDailyAccess
{
 public const FREE_LIMIT=3;
 private static function day():string {return now()->timezone('Africa/Kampala')->toDateString();}
 public static function status(int $user):array {
  $premium=PremiumAccess::plan($user)!=='free';
  $used=DB::table('live_daily_admissions')->where('user_id',$user)->where('day',self::day())->count();
  return ['limit'=>self::FREE_LIMIT,'used'=>$used,'remaining'=>$premium?null:max(0,self::FREE_LIMIT-$used),
   'unlimited'=>$premium,'resets_at'=>now()->timezone('Africa/Kampala')->addDay()->startOfDay()->utc()->toIso8601String()];
 }
 /** Call after current ticket/invitation checks, holding the user's row lock. */
 public static function admit(object $room,int $user):void {
  // A paid ticket remains valid even when free admissions are exhausted.
  if((int)$room->host_id===$user || ($room->experience_id && (int)DB::table('experiences')->where('id',$room->experience_id)->value('amount_minor')>0) || PremiumAccess::plan($user)!=='free')return;
  $query=DB::table('live_daily_admissions')->where('user_id',$user)->where('day',self::day());
  if((clone $query)->where('room_id',$room->id)->exists())return;
  if($query->count()>=self::FREE_LIMIT)throw new \DomainException('Your 3 free lives for today are used. Upgrade to watch more.',429);
  DB::table('live_daily_admissions')->insert(['user_id'=>$user,'day'=>self::day(),'room_id'=>$room->id,'created_at'=>now(),'updated_at'=>now()]);
 }
}
