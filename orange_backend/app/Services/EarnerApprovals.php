<?php
namespace App\Services;
use App\Models\{AdminActivityLog,Myfunction,UserNotification,Users};
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class EarnerApprovals {
 public static function installed():bool {return Schema::hasTable('earner_approval_rules');}
 public static function eligible(object $u):bool {
  if($u->is_block||($u->qa_coin_mode??false)||in_array($u->moderation_status??'active',['blocked','banned'],true)||!trim($u->fullname??'')||!($u->dob??null))return false;
  try{return Carbon::parse($u->dob)->age>=18;}catch(\Throwable $e){return false;}
 }
 public static function schedule(string $category):array {
  $rule=DB::table('earner_approval_rules')->where('category',$category)->lockForUpdate()->first();
  return ['applied_at'=>now(),'auto_approve_at'=>$rule?->enabled?now()->addMinutes($rule->delay_minutes):null,'auto_generation'=>$rule?->enabled?$rule->generation:null,'review_source'=>null];
 }
 public static function applications(int $id):array {
  $rules=self::installed()?DB::table('earner_approval_rules')->get()->keyBy('category'):collect();
  return DB::table('earner_services')->where('user_id',$id)->orderBy('id')->get()->map(function($s)use($rules){
   $row=(array)$s;$rule=$rules->get($s->category);
   $valid=$s->status==='pending'&&($s->auto_approve_at??null)&&$rule?->enabled&&(int)$rule->generation===(int)$s->auto_generation;
   $row['auto_approve_at']=$valid?Carbon::parse($s->auto_approve_at,'UTC')->toIso8601String():null;
   if($s->applied_at??null)$row['applied_at']=Carbon::parse($s->applied_at,'UTC')->toIso8601String();
   return $row;
  })->all();
 }
 public static function syncAccount(int $id,?string $note=null):void {
  $q=DB::table('earner_services')->where('user_id',$id);
  $state=(clone $q)->where('status','approved')->exists()?'approved':((clone $q)->where('status','pending')->exists()?'pending':'suspended');
  DB::table('earner_accounts')->where('user_id',$id)->update(['status'=>$state,'review_note'=>$note,'updated_at'=>now()]);
 }
 private static function event(object $s,string $status,string $source,?string $actor,?string $note):void {
  DB::table('earner_service_events')->insert(['service_id'=>$s->id,'user_id'=>$s->user_id,'category'=>$s->category,'from_status'=>$s->status,'to_status'=>$status,'source'=>$source,'actor'=>$actor,'note'=>$note,'created_at'=>now()]);
 }
 // Caller holds the user and service locks. The decision and inbox notice commit together.
 private static function decide(object $s,string $status,string $note,string $source,string $actor):bool {
  if($s->status===$status)return false;
  $version=(int)$s->review_version+1;
  DB::table('earner_services')->where('id',$s->id)->update(['status'=>$status,'review_note'=>$note,'reviewed_at'=>now(),'review_source'=>$source,'review_version'=>$version,'auto_approve_at'=>null,'auto_generation'=>null,'updated_at'=>now()]);
  if($s->category==='live_host')DB::table('users')->where('id',$s->user_id)->update(['can_go_live'=>$status==='approved'?2:0]);
  if($status!=='approved'){
   $place=['airstay'=>'stay','date_venues'=>'date','spa'=>'spa'][$s->category]??null;
   if($place)DB::table('place_listings')->where('owner_id',$s->user_id)->where('category',$place)->update(['published'=>false,'updated_at'=>now()]);
   if($s->category==='creator'&&Schema::hasTable('premium_content'))DB::table('premium_content')->where('creator_id',$s->user_id)->update(['published'=>false,'updated_at'=>now()]);
   $event=['events'=>'event','parties'=>'party','live_host'=>'live'][$s->category]??null;
   if($event)DB::table('experiences')->where('owner_id',$s->user_id)->where('category',$event)->update(['published'=>false,'updated_at'=>now()]);
  }
  self::syncAccount($s->user_id,$note);self::event($s,$status,$source,$actor,$note);
  $label=EarnerAccess::CATEGORIES[$s->category];
  $message=match($status){'approved'=>"Approved: $label. You can now offer this service.",'rejected'=>"Not approved: $label. You can update your answers and apply again.",default=>"Paused: $label. Contact support before offering this service."};
  if($note&&$source!=='automatic')$message.=' '.$note;
  $n=new UserNotification;$n->user_id=$s->user_id;$n->my_user_id=$s->user_id;$n->type=8;$n->message=$message;$n->action='earn';$n->save();
  DB::table('earner_approval_deliveries')->insert(['service_id'=>$s->id,'review_version'=>$version,'user_id'=>$s->user_id,'notification_id'=>$n->id,'category'=>$s->category,'status'=>$status,'attempts'=>0,'next_attempt_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
  return true;
 }
 public static function manual(array $v):bool {
  return DB::transaction(function()use($v){
   $u=DB::table('users')->where('id',$v['user_id'])->lockForUpdate()->first();
   $account=DB::table('earner_accounts')->where('user_id',$u->id)->lockForUpdate()->first();abort_unless($account,409,'No earning application was submitted.');
   $q=DB::table('earner_services')->where('user_id',$u->id);
   if(!empty($v['service_id']))$q->where('id',$v['service_id']);
   elseif((clone $q)->count()!==1)throw ValidationException::withMessages(['service_id'=>'Choose the service to review.']);
   $s=$q->lockForUpdate()->first();abort_unless($s,404);
   if($v['status']==='approved'&&!self::eligible($u))throw ValidationException::withMessages(['status'=>'Approval requires an active adult profile. Blocked and test-coin accounts cannot be approved.']);
   $changed=self::decide($s,$v['status'],$v['note'],'manual',(string)session('user_name','admin'));
   if($changed)AdminActivityLog::record('earner.service.'.$v['status'],'earner_service',$s->id,$v['note']);
   return $changed;
  });
 }
 public static function saveRules(array $rules):void {
  $wanted=array_keys(EarnerAccess::CATEGORIES);$keys=array_keys($rules);sort($wanted);sort($keys);
  if($keys!==$wanted)throw ValidationException::withMessages(['rules'=>'Provide settings for each supported service.']);
  DB::transaction(function()use($rules){
   foreach($rules as $category=>$v){
    $old=DB::table('earner_approval_rules')->where('category',$category)->lockForUpdate()->first();
    $enabled=(bool)$v['enabled'];$minutes=(int)$v['delay_minutes'];
    DB::table('earner_approval_rules')->where('category',$category)->update(['enabled'=>$enabled,'delay_minutes'=>$minutes,'generation'=>$old->generation+((bool)$old->enabled!==$enabled?1:0),'updated_by'=>(string)session('user_name','admin'),'updated_at'=>now()]);
   }
   AdminActivityLog::record('earner.approval.rules','earner_approval_rules',null,'Updated per-service approval modes and waiting times.');
  });
 }
 public static function processDue(int $limit=100):int {
  if(!self::installed())return 0;$approved=0;
  $ids=DB::table('earner_services')->where('status','pending')->whereNotNull('auto_approve_at')->where('auto_approve_at','<=',now())->orderBy('auto_approve_at')->limit($limit)->pluck('id');
  foreach($ids as $id)$approved+=DB::transaction(function()use($id){
   $snapshot=DB::table('earner_services')->find($id);if(!$snapshot)return 0;
   $u=DB::table('users')->where('id',$snapshot->user_id)->lockForUpdate()->first();
   $s=DB::table('earner_services')->where('id',$id)->lockForUpdate()->first();
   if(!$u||!$s||$s->status!=='pending'||!$s->auto_approve_at||Carbon::parse($s->auto_approve_at,'UTC')->isFuture())return 0;
   $rule=DB::table('earner_approval_rules')->where('category',$s->category)->lockForUpdate()->first();
   if(!$rule?->enabled||(int)$rule->generation!==(int)$s->auto_generation||!self::eligible($u)){
    DB::table('earner_services')->where('id',$id)->update(['auto_approve_at'=>null,'auto_generation'=>null,'updated_at'=>now()]);
    self::event($s,'pending','automatic','system','Automatic approval stopped; manual review required.');return 0;
   }
   return self::decide($s,'approved','Automatically approved under the service approval policy.','automatic','system')?1:0;
  });
  return $approved;
 }
 public static function deliverNotices(int $limit=100,?callable $sender=null):int {
  if(!self::installed())return 0;$sent=0;
  $ids=DB::table('earner_approval_deliveries')->whereNull('delivered_at')->where('next_attempt_at','<=',now())->where(fn($q)=>$q->whereNull('claimed_until')->orWhere('claimed_until','<',now()))->orderBy('id')->limit($limit)->pluck('id');
  foreach($ids as $id){
   $claimed=DB::table('earner_approval_deliveries')->where('id',$id)->whereNull('delivered_at')->where('next_attempt_at','<=',now())->where(fn($q)=>$q->whereNull('claimed_until')->orWhere('claimed_until','<',now()))->update(['claimed_until'=>now()->addMinutes(2)]);if(!$claimed)continue;
   $n=DB::table('earner_approval_deliveries')->find($id);if(!$n)continue;
   $s=DB::table('earner_services')->find($n->service_id);$u=Users::find($n->user_id);$ok=false;
   if(!$s||(int)$s->review_version!==(int)$n->review_version||$s->status!==$n->status||!$u||!$u->is_notification||$u->is_block)$ok=true;
   elseif($u->device_token){try{$payload=['action'=>'earn','category'=>$n->category,'status'=>$n->status];$ok=$sender?$sender($u->device_token,$payload):Myfunction::sendPushToUser('Earn update','',$u->device_token,$payload);}catch(\Throwable $e){}}
   $values=['attempts'=>$n->attempts+1,'claimed_until'=>null,'updated_at'=>now()];
   if($ok){$values['delivered_at']=now();$sent++;}else $values['next_attempt_at']=now()->addMinutes(min(60,2**min($n->attempts,6)));
   DB::table('earner_approval_deliveries')->where('id',$id)->update($values);
  }
  return $sent;
 }
}
