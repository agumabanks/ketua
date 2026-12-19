<?php
namespace App\Services;
use Illuminate\Support\Facades\{DB,Schema};
class LiveAccess {
 public static function room(string $id,int $viewer,bool $paid=true) {
  $room=DB::table('live_rooms')->find($id);if($room&&$room->status==='banned')throw new \DomainException('This live was removed by an administrator.');if(!$room||$room->status!=='open'||$room->ends_at<=now())throw new \DomainException('This live room has ended.');
  if($room->private && (!$room->experience_id || (int)DB::table('experiences')->where('id',$room->experience_id)->value('amount_minor')<=0))throw new \DomainException('The host must set a paid ticket price before this VIP room opens.');
  $host=DB::table('users')->find($room->host_id);$user=DB::table('users')->find($viewer);
  if(!$host||!$user||$host->is_block||$user->is_block||!EarnerAccess::approved($host->id,'live_host')||!$host->dob||\Carbon\Carbon::parse($host->dob)->age<18)throw new \DomainException('This live room is unavailable.');
  if((bool)($host->qa_coin_mode??false)!==(bool)($user->qa_coin_mode??false))throw new \DomainException('This live room belongs to a different testing environment.');
  if(in_array((string)$viewer,explode(',',(string)$host->blocked_users),true)||in_array((string)$host->id,explode(',',(string)$user->blocked_users),true))throw new \DomainException('This live room is unavailable.');
  if($viewer===(int)$room->host_id)return $room;
  if(DB::table('live_room_members')->where('room_id',$id)->where('user_id',$viewer)->value('removed'))throw new \DomainException('You have been removed from this live.');
  if(!$room->host_seen_at || $room->host_seen_at<now()->subSeconds(90))throw new \DomainException('The host is not broadcasting right now. Please try again shortly.');
  if($paid&&$room->experience_id && (int)DB::table('experiences')->where('id',$room->experience_id)->value('amount_minor')>0) {
   $ticket=DB::table('experience_tickets')->where('experience_id',$room->experience_id)->where('user_id',$viewer)->where('status','confirmed')->first();
   if(!$ticket||!DB::table('commerce_orders')->where('id',$ticket->payment_order_id)->where('user_id',$viewer)->where('kind','ticket')->where('item_id',(string)$room->experience_id)->where('status','settled')->exists()||DB::table('cash_wallets')->where('user_id',$viewer)->where('frozen',true)->exists())throw new \DomainException('Buy a ticket before joining this live room.');
  }
  return $room;
 }
 public static function ticket(int $experience,int $viewer):bool {
  if(!Schema::hasTable('live_rooms'))return false;
  $room=DB::table('live_rooms')->where('experience_id',$experience)->lockForUpdate()->first();if(!$room)return false;
  self::room($room->id,$viewer,false);return true;
 }
}
