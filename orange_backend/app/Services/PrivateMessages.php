<?php
namespace App\Services;
use App\Models\{Conversation,Message};
use Illuminate\Support\Facades\{DB,Schema,Storage};

class PrivateMessages {
 private static ?\WeakMap $schemas=null;
 public static function supported():bool {
  self::$schemas??=new \WeakMap;$pdo=DB::connection()->getPdo();
  return self::$schemas[$pdo]??=Schema::hasColumn('messages','expires_at');
 }
 public static function resetSchema():void { self::$schemas=null; }
 public static function prepare(Message $m):void {
  if(!self::supported()||$m->privacy_event||!in_array($m->message_type??'text',['text','image','video'],true))return;
  if($m->view_once){$m->expires_at=now()->addDay();return;}
  $seconds=(int)Conversation::where('conversation_id',$m->conversation_id)->value('disappear_after_seconds');
  if($seconds>0){$m->disappear_after_seconds=$seconds;$m->expires_at=now()->addDays(30);}
 }
 public static function settings(?Conversation $c,int $me):array {
  $a=$c&&(int)$c->user_a===$me;
  return ['seconds'=>(int)($c?->disappear_after_seconds??0),'mine'=>(int)($c?->{$a?'disappear_request_a':'disappear_request_b'}??0),'theirs'=>(int)($c?->{$a?'disappear_request_b':'disappear_request_a'}??0)];
 }
 public static function expired(Message $m):bool {return $m->expires_at&&$m->expires_at->lte(now());}
 public static function event(Conversation $c,int $actor,string $kind,string $body):Message {
  $m=Message::create(['conversation_id'=>$c->conversation_id,'sender_id'=>$actor,'receiver_id'=>(int)$c->user_a===$actor?$c->user_b:$c->user_a,'message_type'=>'text','privacy_event'=>$kind,'body'=>$body]);
  $c->forceFill(['last_message'=>$body,'last_message_by'=>$actor,'last_message_at'=>now()])->save();
  return $m;
 }
 public static function purge(int $limit=200):int {
  if(!self::supported())return 0;$count=0;
  $ids=Message::withoutGlobalScope('privacy_expiry')->whereNotNull('expires_at')->where('expires_at','<=',now())->whereNull('privacy_purged_at')->limit($limit)->pluck('id');
  foreach($ids as $id)DB::transaction(function()use($id,&$count){
   $m=Message::withoutGlobalScope('privacy_expiry')->whereKey($id)->lockForUpdate()->first();
   if(!$m||!self::expired($m)||$m->privacy_purged_at)return;
   // Retain an idempotency tombstone, but remove the content and private file.
   if($m->media&&str_starts_with($m->media,'chat_media/')){
    if(!Storage::disk('local')->delete($m->media))return;
   }
   $m->forceFill(['body'=>null,'media'=>null,'view_session_hash'=>null,'view_session_expires_at'=>null,'privacy_purged_at'=>now()])->save();
   Conversation::where('conversation_id',$m->conversation_id)->where('last_message_at','<=',$m->created_at)->update(['last_message'=>null,'last_message_by'=>null,'last_message_at'=>null]);
   $count++;
  });
  return $count;
 }
}
