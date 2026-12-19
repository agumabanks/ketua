<?php
namespace App\Services;
use App\Models\Users;
use Illuminate\Support\Facades\DB;

class PaidContentAccess
{
 public static function mark(object $content,Users $viewer):string {
  // Opaque and traceable without publishing a person's phone number or email.
  return strtoupper(substr(hash_hmac('sha256','paid:'.$content->id.':'.$viewer->id,(string)config('app.key')),0,12));
 }
 public static function allows(object $content,Users $viewer):bool {
  if($viewer->is_block || DB::table('cash_wallets')->where('user_id',$viewer->id)->where('frozen',true)->exists())return false;
  if(!ProfileVisibility::allows($viewer,Users::find($content->creator_id)))return false;
  if((int)$content->creator_id===(int)$viewer->id)return true;
  return DB::table('content_unlocks as u')->join('commerce_orders as o','o.id','=','u.order_id')
   ->where('u.user_id',$viewer->id)->where('u.content_id',$content->id)->where('o.user_id',$viewer->id)
   ->where('o.kind','content')->where('o.item_id',(string)$content->id)->where('o.status','settled')->exists();
 }
}
