<?php
namespace App\Services;
use App\Models\Users;
use Illuminate\Support\Facades\{DB,Schema};

class LocationPrivacy {
 public static function available():bool {return Schema::hasTable('location_shares');}
 public static function revokePair(int $a,int $b):void {
  if(!self::available())return;
  DB::table('location_shares')->where(fn($q)=>$q->where('owner_id',$a)->where('viewer_id',$b))->orWhere(fn($q)=>$q->where('owner_id',$b)->where('viewer_id',$a))->delete();
 }
 private static function links(Users $me):array {
  if(!self::available()||$me->is_block||$me->anonymous||!$me->dob||\Carbon\Carbon::parse($me->dob)->age<18)return [];
  $tokens=[];$liked=[];
  foreach(['like_profiles','following_lists'] as $table){
   $rows=DB::table($table)->where('my_user_id',$me->id)->orWhere('user_id',$me->id)->get();
   $out=[];$in=[];
   foreach($rows as $r){if((int)$r->my_user_id===(int)$me->id)$out[(int)$r->user_id]=$r;else $in[(int)$r->my_user_id]=$r;}
   if($table==='like_profiles')$liked=array_keys($out);
   foreach($out as $id=>$r){
    if(isset($tokens[$id])||!isset($in[$id]->id,$r->id))continue;
    $ids=[$r->id,$in[$id]->id];sort($ids);$tokens[$id]=hash('sha256',$table.':'.implode(':',$ids));
   }
  }
  if(!$tokens)return [];
  $incognito=PremiumAccess::plan($me->id)!=='free'&&(bool)DB::table('premium_usage')->where('user_id',$me->id)->value('incognito');
  $profiles=ProfileVisibility::query($me,Users::whereIn('id',array_keys($tokens)))->limit(200)->get();
  $result=[];
  foreach($profiles as $u){
   // The incoming policy is the same as ProfileVisibility: an incognito viewer
   // must already have liked this person; hidden/blocked relationships deny.
   if(in_array((int)$me->id,ProfileVisibility::ids($u->hidden_user_ids))||($incognito&&!in_array((int)$u->id,$liked,true)))continue;
   $result[(int)$u->id]=['user'=>$u,'token'=>$tokens[$u->id]];
  }
  return $result;
 }
 public static function connection(Users $a,Users $b):?string {return self::links($a)[(int)$b->id]['token']??null;}
 public static function friends(Users $me):array {return array_values(array_map(fn($r)=>$r['user'],self::links($me)));}
 public static function mutual(Users $a,Users $b):bool {
  if(!self::available()||($a->ghost_mode??true)||($b->ghost_mode??true))return false;
  $token=self::connection($a,$b);if(!$token)return false;
  return DB::table('location_shares')->where('connection_token',$token)->where(fn($q)=>$q->where(fn($q)=>$q->where('owner_id',$a->id)->where('viewer_id',$b->id))->orWhere(fn($q)=>$q->where('owner_id',$b->id)->where('viewer_id',$a->id)))->count()===2;
 }
 private static function distance(object $a,object $b):int {
  $lat=deg2rad((float)$b->latitude-(float)$a->latitude);$lng=deg2rad((float)$b->longitude-(float)$a->longitude);
  $v=sin($lat/2)**2+cos(deg2rad((float)$a->latitude))*cos(deg2rad((float)$b->latitude))*sin($lng/2)**2;
  $km=6371*2*atan2(sqrt(max(0,$v)),sqrt(max(0,1-$v)));
  return max(5,(int)ceil($km/5)*5);
 }
 public static function state(Users $me):array {
  $links=self::links($me);$ids=array_keys($links);
  $grants=DB::table('location_shares')->where(fn($q)=>$q->where('owner_id',$me->id)->whereIn('viewer_id',$ids))->orWhere(fn($q)=>$q->where('viewer_id',$me->id)->whereIn('owner_id',$ids))->get()->keyBy(fn($r)=>$r->owner_id.'_'.$r->viewer_id);
  $locations=DB::table('private_locations')->whereIn('user_id',array_merge($ids,[$me->id]))->where('updated_at','>',now()->subMinutes(15))->get()->keyBy('user_id');
  $rows=[];
  foreach($links as $id=>$link){
   $u=$link['user'];$token=$link['token'];
   $mine=($grants->get($me->id.'_'.$id)?->connection_token)===$token;
   $theirs=($grants->get($id.'_'.$me->id)?->connection_token)===$token;
   $active=!($me->ghost_mode??true)&&!($u->ghost_mode??true)&&$mine&&$theirs;
   $location=$active?$locations->get($id):null;$own=$locations->get($me->id);
   $rows[]=['id'=>$id,'name'=>$u->fullname,'sharing_by_me'=>$mine,'sharing_by_them'=>$theirs,'active'=>$active,
    'distance_km'=>$location&&$own?self::distance($own,$location):null,
    'location'=>$location?['latitude'=>(float)$location->latitude,'longitude'=>(float)$location->longitude,'updated_at'=>\Carbon\Carbon::parse($location->updated_at,'UTC')->toIso8601String()]:null];
  }
  return ['ghost_mode'=>(bool)($me->ghost_mode??true),'friends'=>$rows,'tile_url'=>config('privacy.map_tiles','https://tile.openstreetmap.org/{z}/{x}/{y}.png')];
 }
}
