<?php
namespace App\Services;
use Illuminate\Support\Facades\{DB,Schema};
class ExperienceAudience {
 public static function visible($event,int $viewer):bool {
  if(!$event)return false;
  $owner=(int)($event->owner_id??0);$user=DB::table('users')->find($viewer);
  if(!$user||$user->is_block)return false;
  if($owner){$host=DB::table('users')->find($owner);if(!$host||$host->is_block||(bool)($host->qa_coin_mode??false)!==(bool)($user->qa_coin_mode??false))return false;
   if(in_array((string)$viewer,explode(',',(string)$host->blocked_users),true)||in_array((string)$owner,explode(',',(string)$user->blocked_users),true))return false;
  }
  return !($event->private??false)||(int)$event->amount_minor>0;
 }
}
