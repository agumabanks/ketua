<?php
namespace App\Http\Controllers;
use App\Models\{Conversation,Message,Users};
use App\Services\{PrivateMessages,LocationPrivacy,ProfileVisibility};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrivacyController extends Controller {
 private function conversation(string $id,bool $create=false):Conversation {
  $me=auth('app_users')->user();abort_unless($me,401);
  $parts=explode('_',$id);abort_unless(count($parts)===2&&ctype_digit($parts[0])&&ctype_digit($parts[1])&&(int)$parts[0]<(int)$parts[1]&&in_array((string)$me->id,$parts,true),403);
  $other=Users::find($parts[0]==$me->id?$parts[1]:$parts[0]);
  abort_unless($other&&!$other->is_block&&!in_array($other->id,ProfileVisibility::ids($me->blocked_users))&&!in_array($me->id,ProfileVisibility::ids($other->blocked_users)),403);
  $c=Conversation::where('conversation_id',$id)->first();
  if(!$c&&$create){abort_unless(ProfileVisibility::allows($me,$other),403);$c=Conversation::firstOrCreate(['conversation_id'=>$id],['user_a'=>(int)$parts[0],'user_b'=>(int)$parts[1]]);}
  abort_unless($c&&!$c->blocked_by_a&&!$c->blocked_by_b,403);
  return $c;
 }
 public function chatSettings(Request $r){
  $v=$r->validate(['conversation_id'=>'required|string|max:80','seconds'=>'required|integer|in:0,86400,604800']);
  $c=$this->conversation($v['conversation_id'],true);$me=auth('app_users')->user();
  $state=DB::transaction(function()use($c,$me,$v){
   $c=Conversation::whereKey($c->id)->lockForUpdate()->first();
   $field=(int)$c->user_a===(int)$me->id?'disappear_request_a':'disappear_request_b';
   $seconds=(int)$v['seconds'];$before=PrivateMessages::settings($c,$me->id);
   if(!$seconds){$c->disappear_request_a=0;$c->disappear_request_b=0;}else{$c->$field=$seconds;}
   $c->disappear_after_seconds=$c->disappear_request_a===$c->disappear_request_b?(int)$c->disappear_request_a:0;
   $c->save();$state=PrivateMessages::settings($c,$me->id);
   if($state!==$before){
    $label=$seconds===86400?'24 hours':'7 days';
    $body=!$seconds?'Disappearing messages are off.':($state['seconds']?"New messages disappear $label after reading.":"{$me->fullname} asked to turn on disappearing messages ($label after reading).");
    PrivateMessages::event($c,$me->id,'privacy_setting',$body);
   }
   return $state;
  });
  return response()->json(['status'=>true,'privacy'=>$state]);
 }
 public function capture(Request $r){
  $v=$r->validate(['conversation_id'=>'required|string|max:80','kind'=>'required|in:screenshot,recording']);
  $c=$this->conversation($v['conversation_id']);$me=auth('app_users')->user();
  $notice=DB::transaction(function()use($c,$me,$v){
   Conversation::whereKey($c->id)->lockForUpdate()->first();
   if(Message::where('conversation_id',$c->conversation_id)->where('sender_id',$me->id)->where('privacy_event',$v['kind'])->where('created_at','>',now()->subSeconds(15))->exists())return;
   $body=$v['kind']==='screenshot'?"{$me->fullname} took a screenshot.":"{$me->fullname} started screen recording.";
   PrivateMessages::event($c,$me->id,$v['kind'],$body);return $body;
  });
  $recipient=(int)$c->user_a===(int)$me->id?$c->user_b:$c->user_a;
  $muted=(int)$c->user_a===(int)$recipient?$c->muted_by_a:$c->muted_by_b;
  if($notice&&!$muted){try{\App\Services\UserAlerts::send((int)$recipient,'Chat privacy alert',$notice);}catch(\Throwable $e){}}
  return response()->json(['status'=>true]);
 }
 public function openSnap(Request $r){
  $v=$r->validate(['message_id'=>'required|integer|min:1']);$me=auth('app_users')->user();abort_unless($me,401);
  $result=DB::transaction(function()use($v,$me){
   $m=Message::withoutGlobalScope('privacy_expiry')->whereKey($v['message_id'])->lockForUpdate()->firstOrFail();
   abort_unless((int)$m->receiver_id===(int)$me->id&&$m->view_once,404);
   $c=$this->conversation($m->conversation_id);
   $clear=(int)$c->{(int)$c->user_a===(int)$me->id?'cleared_through_a':'cleared_through_b'};
   abort_if($m->is_deleted||$m->id<=$clear||PrivateMessages::expired($m)||$m->viewed_at,410,'This Snap has expired or was already opened.');
   $token=bin2hex(random_bytes(32));
   $m->forceFill(['viewed_at'=>now(),'is_read'=>true,'read_at'=>now(),'view_session_hash'=>hash('sha256',$token),'view_session_expires_at'=>now()->addSeconds(90),'expires_at'=>now()->addSeconds(90)])->save();
   return ['media_url'=>url('/api/chat/media/'.$m->id),'token'=>$token,'message_type'=>$m->message_type,'expires_at'=>$m->expires_at->toIso8601String()];
  });
  return response()->json(['status'=>true,'data'=>$result])->header('Cache-Control','no-store, private');
 }
 public function closeSnap(Request $r){
  $v=$r->validate(['message_id'=>'required|integer|min:1','token'=>'required|string|size:64']);$me=auth('app_users')->user();abort_unless($me,401);
  DB::transaction(function()use($v,$me){
   $m=Message::withoutGlobalScope('privacy_expiry')->whereKey($v['message_id'])->lockForUpdate()->firstOrFail();
   abort_unless((int)$m->receiver_id===(int)$me->id&&$m->view_once,404);
   if(!$m->view_session_hash)return;
   abort_unless(hash_equals($m->view_session_hash,hash('sha256',$v['token'])),403);
   $m->forceFill(['expires_at'=>now(),'view_session_hash'=>null,'view_session_expires_at'=>null])->save();
  });
  PrivateMessages::purge();return response()->json(['status'=>true]);
 }
 public function location(){
  $me=auth('app_users')->user();abort_unless($me,401);
  return response()->json(['status'=>true,'data'=>LocationPrivacy::state($me)])->header('Cache-Control','no-store, private');
 }
 public function ghost(Request $r){
  $v=$r->validate(['enabled'=>'required|boolean']);$me=auth('app_users')->user();abort_unless($me,401);
  DB::transaction(function()use($me,$v){
   Users::whereKey($me->id)->lockForUpdate()->first();
   DB::table('users')->where('id',$me->id)->update(['ghost_mode'=>(bool)$v['enabled'],'show_on_map'=>$v['enabled']?0:1]);
   if($v['enabled']){DB::table('location_shares')->where('owner_id',$me->id)->delete();DB::table('private_locations')->where('user_id',$me->id)->delete();}
  });
  return response()->json(['status'=>true,'data'=>LocationPrivacy::state($me->fresh())]);
 }
 public function shareLocation(Request $r){
  $v=$r->validate(['user_id'=>'required|integer|min:1','enabled'=>'required|boolean']);$me=auth('app_users')->user();abort_unless($me,401);
  $other=Users::findOrFail($v['user_id']);abort_if((int)$me->id===(int)$other->id,422);
  DB::transaction(function()use($me,$other,$v){
   // Both consent directions and Ghost Mode changes use the same pair of locks.
   Users::whereIn('id',[$me->id,$other->id])->orderBy('id')->lockForUpdate()->get();
   $me=$me->fresh();$other=$other->fresh();
   if(!$v['enabled']){LocationPrivacy::revokePair($me->id,$other->id);return;}
   $token=LocationPrivacy::connection($me,$other);abort_unless($token,403,'Choose a mutual connection.');
   abort_if($me->ghost_mode,409,'Turn off Ghost Mode before choosing someone.');
   DB::table('location_shares')->updateOrInsert(['owner_id'=>$me->id,'viewer_id'=>$other->id],['connection_token'=>$token,'created_at'=>now(),'updated_at'=>now()]);
  });
  return response()->json(['status'=>true,'data'=>LocationPrivacy::state($me->fresh())]);
 }
 public function updateLocation(Request $r){
  $v=$r->validate(['latitude'=>'required|numeric|between:-90,90','longitude'=>'required|numeric|between:-180,180']);$me=auth('app_users')->user();abort_unless($me,401);
  DB::transaction(function()use($me,$v){
   $me=Users::whereKey($me->id)->lockForUpdate()->first();abort_if($me->ghost_mode,409,'Your location is hidden.');
   abort_unless(collect(LocationPrivacy::state($me)['friends'])->contains(fn($u)=>$u['active']),409,'No mutual location sharing is active.');
   // Store only an approximate area; precise GPS never enters the sharing table.
   DB::table('private_locations')->updateOrInsert(['user_id'=>$me->id],['latitude'=>round((float)$v['latitude'],2),'longitude'=>round((float)$v['longitude'],2),'updated_at'=>now()]);
  });
  return response()->json(['status'=>true]);
 }
}
