<?php
namespace App\Http\Controllers;
use App\Services\{LiveMedia,LiveAccess,EarnerAccess,ExplorePayments};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class LiveRoomController extends Controller {
 private function me():int {return (int)auth('app_users')->id();}
 public function index(LiveMedia $media) {
  $id=$this->me();
  $query=DB::table('live_rooms')->where('status','open')->where('ends_at','>',now())
   ->when(\Illuminate\Support\Facades\Schema::hasColumn('live_rooms','unlisted'),fn($q)=>$q->where('unlisted',false))->whereNotNull('host_seen_at')->where('host_seen_at','>=',now()->subSeconds(90))->orderByDesc('updated_at')->limit(100);$rooms=$query->get();
  $data=[];foreach($rooms as $r){try{LiveAccess::room($r->id,$id,false);$data[]=$this->details($r);}catch(\DomainException $e){}}
  return response()->json(['status'=>true,'available'=>$media->configured(),'can_host'=>EarnerAccess::approved($id,'live_host'),'allowance'=>\App\Services\LiveDailyAccess::status($id),'test_mode'=>(bool)(auth('app_users')->user()->qa_coin_mode??false),'server_now'=>now()->toIso8601String(),'data'=>$data])->header('Cache-Control','private, no-store');
 }
 private function details($r):array {
  $event=$r->experience_id?DB::table('experiences')->find($r->experience_id):null;
  return ['test_mode'=>(bool)DB::table('users')->where('id',$r->host_id)->value('qa_coin_mode'),'id'=>$r->id,'title'=>$r->title,'host_id'=>$r->host_id,'private'=>(bool)$r->private,'unlisted'=>(bool)($r->unlisted??false),'experience_id'=>$r->experience_id,'amount_minor'=>$event?->amount_minor??0,'currency_code'=>$event?->currency_code??'UGX','ends_at'=>$r->ends_at,'show_viewer_count'=>(bool)($r->show_viewer_count??true),'cover_available'=>($r->cover_status??'none')==='approved','ticket_owned'=>$r->experience_id?DB::table('experience_tickets')->where('experience_id',$r->experience_id)->where('user_id',$this->me())->where('status','confirmed')->exists():false];
 }
 public function show(string $id,LiveMedia $media) {
  try {$room=LiveAccess::room($id,$this->me(),false);return response()->json(['status'=>true,'available'=>$media->configured(),'data'=>$this->details($room)])->header('Cache-Control','private, no-store');}catch(\DomainException $e){return response()->json(['status'=>false,'code'=>'live_unavailable','message'=>$e->getMessage()],404);}
 }
 public function create(Request $r,LiveMedia $media) {
  $v=$r->validate(['title'=>'required|string|max:120','private'=>'required|boolean','unlisted'=>'sometimes|boolean','amount_minor'=>'required|integer|min:0|max:1000000','experience_id'=>'nullable|integer|min:1']);
  abort_if(($v['unlisted']??false)&&!\Illuminate\Support\Facades\Schema::hasColumn('live_rooms','unlisted'),503,'Private link rooms are being prepared.');
  if($v['private'] && empty($v['experience_id']) && $v['amount_minor']<1)throw \Illuminate\Validation\ValidationException::withMessages(['amount_minor'=>'VIP rooms require a paid ticket price.']);
  abort_unless($media->configured(),503,'Live hosting is being prepared.');$id=$this->me();EarnerAccess::require($id,'live_host');
  $u=auth('app_users')->user();abort_unless($u->dob&&\Carbon\Carbon::parse($u->dob)->age>=18,403,'Live hosts must be adults.');
  $room=DB::transaction(function()use($v,$id){
   DB::table('users')->where('id',$id)->lockForUpdate()->first();
   $existing=DB::table('live_rooms')->where('host_id',$id)->where('status','open')->where('ends_at','>',now())->first();
   if($existing){abort_if(array_key_exists('unlisted',$v)&&(bool)($existing->unlisted??false)!==(bool)$v['unlisted'],409,'End your current live before changing who can find it.');abort_if($existing->private&&(!$existing->experience_id||(int)DB::table('experiences')->where('id',$existing->experience_id)->value('amount_minor')<1),422,'Set a paid VIP price before starting this room.');abort_if(!empty($v['experience_id'])&&(int)$existing->experience_id!==(int)$v['experience_id'],409,'End your current live before starting another event.');return $existing;}
   $end=now()->addHours(2);$event=null;$title=$v['title'];$private=$v['private'];$cover=null;$coverStatus='none';
   if(!empty($v['experience_id'])){
    $scheduled=DB::table('experiences')->where('id',$v['experience_id'])->lockForUpdate()->first();
    abort_unless($scheduled&&(int)$scheduled->owner_id===$id&&$scheduled->category==='live'&&$scheduled->published&&$scheduled->review_status==='approved'&&!$scheduled->is_demo,403,'This scheduled live is unavailable.');
    abort_if($scheduled->private&&(int)$scheduled->amount_minor<=0,422,'VIP rooms require a paid ticket price.');
    abort_if($scheduled->starts_at>now()->addMinutes(15)||$scheduled->ends_at<=now(),409,'Start within 15 minutes of the scheduled time, before the event ends.');
    $prior=DB::table('live_rooms')->where('experience_id',$scheduled->id)->first();
    if($prior){abort_if($prior->status==='banned',403,'This live room is unavailable.');DB::table('live_rooms')->where('id',$prior->id)->update(['status'=>'open','host_seen_at'=>null,'ends_at'=>\Carbon\Carbon::parse($scheduled->ends_at)->min(now()->addHours(2)),'updated_at'=>now()]);return DB::table('live_rooms')->find($prior->id);}
    $event=$scheduled->id;$title=$scheduled->title;$private=(bool)$scheduled->private;$end=\Carbon\Carbon::parse($scheduled->ends_at)->min($end);$cover=$scheduled->cover_path;$coverStatus=$scheduled->cover_status;
   }elseif($v['amount_minor']>0){
    ExplorePayments::hostSnapshot($id,'live_host',(string)$end);
    $event=DB::table('experiences')->insertGetId(['owner_id'=>$id,'title'=>$title,'category'=>'live','description'=>'Live stream admission. Gifts are optional and purchased separately.','venue'=>'KETUA live room','starts_at'=>now(),'ends_at'=>$end,'currency_code'=>'UGX','amount_minor'=>$v['amount_minor'],'capacity'=>100,'published'=>1,'is_demo'=>0,'review_status'=>'approved','private'=>$private,'created_at'=>now(),'updated_at'=>now()]);
   }
   $rid=(string)Str::uuid();DB::table('live_rooms')->insert((\Illuminate\Support\Facades\Schema::hasColumn('live_rooms','unlisted')?['unlisted'=>(bool)($v['unlisted']??false)]:[])+['id'=>$rid,'host_id'=>$id,'title'=>$title,'private'=>$private,'experience_id'=>$event,'status'=>'open','ends_at'=>$end,'cover_path'=>$cover,'cover_status'=>$coverStatus,'created_at'=>now(),'updated_at'=>now()]);
   if(!empty($v['experience_id']))foreach(DB::table('experience_invites')->where('experience_id',$event)->where('invited',true)->get() as $invite)DB::table('live_room_members')->insertOrIgnore(['room_id'=>$rid,'user_id'=>$invite->user_id,'invited'=>true,'created_at'=>now(),'updated_at'=>now()]);
   return DB::table('live_rooms')->find($rid);
  });
  return response()->json(['status'=>true,'data'=>$this->details($room)]);
 }
 public function join(Request $r,LiveMedia $media) {
  $v=$r->validate(['room_id'=>'required|uuid']);$id=$this->me();
  try {
   $room=LiveAccess::room($v['room_id'],$id);$host=$id===(int)$room->host_id;
   $media->call('CreateRoom',['name'=>$room->id,'empty_timeout'=>120,'departure_timeout'=>20,'max_participants'=>101]);
   // Recheck after the remote operation: a refund/end/revocation may have occurred.
   return DB::transaction(function()use($room,$id,$media,$host){
    DB::table('users')->where('id',$id)->lockForUpdate()->first();
    $room=LiveAccess::room($room->id,$id);
    \App\Services\LiveDailyAccess::admit($room,$id);
    if(!$host&&$room->experience_id&&(int)DB::table('experiences')->where('id',$room->experience_id)->value('amount_minor')>0)DB::table('experience_tickets')->where('experience_id',$room->experience_id)->where('user_id',$id)->where('status','confirmed')->whereNull('checked_in_at')->update(['checked_in_at'=>now(),'updated_at'=>now()]);
    DB::table('live_room_members')->insertOrIgnore(['room_id'=>$room->id,'user_id'=>$id,'invited'=>false,'created_at'=>now(),'updated_at'=>now()]);
    DB::table('live_room_members')->where('room_id',$room->id)->where('user_id',$id)->update(['admitted_at'=>now(),'updated_at'=>now()]);
    \App\Services\LiveInteractions::arrival($room,$id);
    return response()->json(['status'=>true,'url'=>$media->url(),'token'=>$media->token('user-'.$id,['roomJoin'=>true,'room'=>$room->id,'canPublish'=>$host,'canSubscribe'=>true,'canPublishData'=>false],auth('app_users')->user()->fullname??'Member'),'host'=>$host]);
   });
  } catch(\DomainException $e){
   $current=DB::table('live_rooms')->find($v['room_id']);
   $code=$e->getCode()===429?'live_daily_limit':'live_access_denied';
   if(!$current||$current->status==='ended'||$current->ends_at<=now())$code='live_ended';
   elseif($current->status==='banned'||DB::table('live_room_members')->where('room_id',$v['room_id'])->where('user_id',$id)->value('removed'))$code='live_removed';
   return response()->json(['status'=>false,'message'=>$e->getMessage(),'code'=>$code],403);
  }
 }
 public function heartbeat(Request $r) {
  $v=$r->validate(['room_id'=>'required|uuid']);$room=LiveAccess::room($v['room_id'],$this->me());abort_unless((int)$room->host_id===$this->me(),403);DB::table('live_rooms')->where('id',$room->id)->where('status','open')->update(['host_seen_at'=>now(),'updated_at'=>now()]);return response()->json(['status'=>true]);
 }
 public function invite(Request $r,LiveMedia $media) {
  $v=$r->validate(['room_id'=>'required|uuid','user_id'=>'required|integer|exists:users,id','invited'=>'required|boolean']);
  $room=DB::table('live_rooms')->find($v['room_id']);abort_unless($room&&(int)$room->host_id===$this->me(),403);
  $guest=DB::table('users')->find($v['user_id']);$host=auth('app_users')->user();
  abort_unless($guest&&!$guest->is_block&&(bool)$guest->qa_coin_mode===(bool)$host->qa_coin_mode&&!in_array((string)$guest->id,explode(',',(string)$host->blocked_users),true)&&!in_array((string)$host->id,explode(',',(string)$guest->blocked_users),true),403,'This invitation is unavailable.');
  DB::table('live_room_members')->updateOrInsert(['room_id'=>$room->id,'user_id'=>$v['user_id']],array_merge(['invited'=>$v['invited'],'updated_at'=>now(),'created_at'=>now()],$v['invited']?['removed'=>false]:[]));
  if($v['invited']){try{\App\Services\UserAlerts::send($v['user_id'],'VIP invitation',(auth('app_users')->user()->fullname?:'A host').' invited you to '.$room->title.'. A paid ticket is required.');}catch(\Throwable $e){}}
  return response()->json(['status'=>true]);
 }
 public function end(Request $r,LiveMedia $media) {
  $v=$r->validate(['room_id'=>'required|uuid']);$room=DB::table('live_rooms')->find($v['room_id']);abort_unless($room&&(int)$room->host_id===$this->me(),403);
  DB::transaction(function()use($room){DB::table('users')->where('id',$room->host_id)->lockForUpdate()->first();DB::table('live_rooms')->where('id',$room->id)->update(['status'=>'ended','updated_at'=>now()]);});
  $media->call('DeleteRoom',['room'=>$room->id]);
  return response()->json(['status'=>true]);
 }
 public function gift(Request $r) {
  $v=$r->validate(['room_id'=>'required|uuid','client_key'=>'required|uuid','gift_id'=>'required|integer|min:1','quantity'=>'nullable|integer|min:1|max:10000','request_text'=>'nullable|string|max:240']);
  // A lost response remains recoverable even after the host ends the room.
  $old=DB::table('gift_transactions')->where('sender_id',$this->me())->where('client_key',$v['client_key'])->first();
  if($old){
   if((int)$old->gift_id!==(int)$v['gift_id']||$old->context!=='live:'.$v['room_id']||(int)($old->quantity??1)!==(int)($v['quantity']??1)||trim($old->request_text??'')!==trim($v['request_text']??''))return response()->json(['status'=>false,'message'=>'This gift request key already belongs to another delivery.'],409);
   return response()->json(['status'=>true,'transaction_id'=>$old->id,'wallet'=>(int)DB::table('users')->where('id',$this->me())->value('wallet'),'message'=>'Gift already delivered.']);
  }

  try {$room=\App\Services\LiveInteractions::admitted($v['room_id'],$this->me());}catch(\DomainException $e){return response()->json(['status'=>false,'message'=>$e->getMessage()],403);}
  $r->merge(['receiver_id'=>$room->host_id,'context'=>'live:'.$room->id]);return app(GiftController::class)->sendGift($r);
 }
}
