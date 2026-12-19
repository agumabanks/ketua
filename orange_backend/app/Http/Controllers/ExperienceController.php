<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class ExperienceController extends Controller {
 public function index(Request $request) {
  $v=$request->validate(['category'=>'nullable|in:event,party,live','tonight'=>'nullable|boolean']);
  $q=DB::table('experiences')->where('published',true)->where('review_status','approved')->where('ends_at','>',now())->where(fn($q)=>$q->whereNull('owner_id')->orWhereIn('owner_id',fn($u)=>$u->select('id')->from('users')->where('is_block',0)));
  if(\Illuminate\Support\Facades\Schema::hasColumn('live_rooms','unlisted'))$q->whereNotExists(fn($x)=>$x->selectRaw('1')->from('live_rooms')->whereColumn('live_rooms.experience_id','experiences.id')->where(fn($live)=>$live->where('unlisted',true)->orWhere(fn($live)=>$live->where('status','open')->where('host_seen_at','>=',now()->subSeconds(90))->where('ends_at','>',now()))));
  if(isset($v['category']))$q->where('category',$v['category']);
  $night=now('Africa/Kampala');$nightEnd=$night->copy()->startOfDay()->addHours(6);if($night->hour>=6)$nightEnd->addDay();
  if($request->boolean('tonight'))$q->where('category','party')->where('starts_at','<',$nightEnd->utc());
  $rows=$q->orderBy('starts_at')->limit(100)->get()->filter(fn($e)=>\App\Services\ExperienceAudience::visible($e,(int)auth('app_users')->id()))->values();
  $currencies=DB::table('currencies')->where('enabled',true)->pluck('decimals','code');
  $rows=$rows->filter(fn($e)=>$currencies->has($e->currency_code))->values();
  $counts=DB::table('experience_tickets')->whereIn('experience_id',$rows->pluck('id'))->where('status','confirmed')->selectRaw('experience_id, count(*) as total')->groupBy('experience_id')->pluck('total','experience_id');
  foreach($rows as $e){$e->cover_available=($e->cover_status??'none')==='approved';unset($e->cover_path);$e->private=(bool)($e->private??false);$e->starts_at=\Carbon\Carbon::parse($e->starts_at,'UTC')->toIso8601String();$e->ends_at=\Carbon\Carbon::parse($e->ends_at,'UTC')->toIso8601String();$e->timezone='Africa/Kampala';$e->decimals=$currencies[$e->currency_code];$e->remaining=max(0,$e->capacity-($counts[$e->id]??0));$e->checkout_available=!$e->is_demo && $e->amount_minor>0 && $e->starts_at>now()->toIso8601String();}
  return response()->json(['status'=>true,'server_now'=>now()->toIso8601String(),'data'=>$rows]);
 }
 public function reserve(Request $request) {
  $me=auth('app_users')->user();if(!$me)return response()->json(['status'=>false],401);
  $v=$request->validate(['experience_id'=>'required|integer|min:1']);
  return DB::transaction(function()use($v,$me){
   DB::table('users')->where('id',$me->id)->lockForUpdate()->first();
   $e=DB::table('experiences')->where('id',$v['experience_id'])->lockForUpdate()->first();
   if(!$e || !$e->published || $e->review_status!=='approved' || $e->starts_at<=now() || !DB::table('currencies')->where('code',$e->currency_code)->where('enabled',true)->exists())return response()->json(['status'=>false,'message'=>'This experience is unavailable.'],404);
   if(!\App\Services\ExperienceAudience::visible($e,(int)$me->id))return response()->json(['status'=>false,'message'=>'This event is unavailable.'],403);
   if($e->owner_id && (!DB::table('users')->where('id',$e->owner_id)->where('is_block',0)->exists()))return response()->json(['status'=>false,'message'=>'This provider is unavailable.'],409);
   if($e->is_demo)return response()->json(['status'=>false,'message'=>'This is a preview. Tickets are not issued for demo events.'],409);
   $existing=DB::table('experience_tickets')->where('experience_id',$e->id)->where('user_id',$me->id)->first();
   if($existing && $existing->status==='confirmed')return response()->json(['status'=>true,'data'=>$existing]);
   if($e->amount_minor>0)return response()->json(['status'=>false,'message'=>'Buy paid tickets using your KETUA wallet.'],409);
   if(DB::table('experience_tickets')->where('experience_id',$e->id)->where('status','confirmed')->count()>=$e->capacity)return response()->json(['status'=>false,'message'=>'This experience is sold out.'],409);
   $ticketData=['ticket_code'=>(string)Str::uuid(),'status'=>'confirmed','checked_in_at'=>null,'payment_order_id'=>null,'created_at'=>now(),'updated_at'=>now()];
   DB::table('experience_tickets')->updateOrInsert(['experience_id'=>$e->id,'user_id'=>$me->id],$ticketData);
   return response()->json(['status'=>true,'data'=>DB::table('experience_tickets')->where('experience_id',$e->id)->where('user_id',$me->id)->first()]);
  });
 }
 public function tickets(){
  $me=auth('app_users')->user();if(!$me)return response()->json(['status'=>false],401);
  $rows=DB::table('experience_tickets')->join('experiences','experiences.id','=','experience_tickets.experience_id')->where('user_id',$me->id)->select('experience_tickets.*','experiences.title','experiences.venue','experiences.starts_at')->orderByDesc('experience_tickets.id')->limit(100)->get();
  foreach($rows as $row)$row->starts_at=\Carbon\Carbon::parse($row->starts_at,'UTC')->toIso8601String();
  return response()->json(['status'=>true,'data'=>$rows]);
 }
 public function cancelTicket(Request $request){
  $v=$request->validate(['id'=>'required|integer']);$me=auth('app_users')->user();
  try{return DB::transaction(function()use($v,$me){
   DB::table('users')->where('id',$me->id)->lockForUpdate()->first();
   $ticket=DB::table('experience_tickets')->where('id',$v['id'])->where('user_id',$me->id)->first();if(!$ticket)return response()->json(['status'=>false],404);
   $event=DB::table('experiences')->where('id',$ticket->experience_id)->lockForUpdate()->first();
   $ticket=DB::table('experience_tickets')->where('id',$ticket->id)->lockForUpdate()->first();
   if($ticket->status==='cancelled')return response()->json(['status'=>true]);
   if(!$event||$ticket->checked_in_at||$event->starts_at<=now())throw new \DomainException('This event has started or the ticket has been used. Contact support.');
   \App\Services\ExplorePayments::refund($ticket->payment_order_id);
   DB::table('experience_tickets')->where('id',$ticket->id)->update(['status'=>'cancelled','updated_at'=>now()]);return response()->json(['status'=>true,'message'=>'Ticket cancelled. Any eligible payment was refunded to your KETUA wallet.']);
  });}catch(\DomainException $e){return response()->json(['status'=>false,'message'=>$e->getMessage()],409);}
 }
 public function admin(Request $request){
  $category=$request->validate(['category'=>'nullable|in:event,party,live'])['category']??null;
  $query=DB::table('experiences');if($category)$query->where('category',$category);
  return view('experiences',['experiences'=>$query->orderByDesc('id')->get(),'currencies'=>DB::table('currencies')->where('enabled',true)->get(),'categoryFilter'=>$category]);
 }
 public function mine(){
  $events=DB::table('experiences')->where('owner_id',auth('app_users')->id())->orderByDesc('id')->limit(100)->get();
  foreach($events as $e){$room=$e->category==='live'?DB::table('live_rooms')->where('experience_id',$e->id)->first():null;$e->live_status=$room?->status;$e->live_room_id=$room?->id;}
  return response()->json(['status'=>true,'data'=>$events])->header('Cache-Control','private, no-store');
 }
 public function submit(Request $request){return (new ProviderOperationsController)->event($request);}
 public function submitNew(Request $request){
  $v=$request->validate(['private'=>'nullable|boolean','live_request_id'=>'nullable|uuid','title'=>'required|string|max:120','category'=>'required|in:event,party,live','description'=>'required|string|max:5000','venue'=>'required|string|max:160','starts_at'=>'required|date|after:now','ends_at'=>'required|date|after:starts_at','currency_code'=>'required|exists:currencies,code','amount_minor'=>'required|integer|min:0|max:1000000000','capacity'=>'required|integer|min:1|max:100000']);
  \App\Services\EarnerAccess::require(auth('app_users')->id(),\App\Services\EarnerAccess::eventCategory($v['category']));
  if(!DB::table('currencies')->where('code',$v['currency_code'])->where('enabled',true)->exists())throw \Illuminate\Validation\ValidationException::withMessages(['currency_code'=>'Choose an enabled currency.']);
  if(($v['private']??false)&&$v['category']!=='live')throw \Illuminate\Validation\ValidationException::withMessages(['private'=>'VIP entry is available for live events.']);
  $v['private']=(bool)($v['private']??false);
  if($v['private']&&(int)$v['amount_minor']<1)throw \Illuminate\Validation\ValidationException::withMessages(['amount_minor'=>'VIP events require a paid ticket price.']);
  $requestId=$v['live_request_id']??null;unset($v['live_request_id']);
  if($requestId){$liveRequest=DB::table('live_event_requests')->where('id',$requestId)->lockForUpdate()->first();abort_unless($liveRequest&&(int)$liveRequest->recipient_id===(int)auth('app_users')->id()&&in_array($liveRequest->status,['pending','accepted'],true)&&!$liveRequest->experience_id&&$v['category']==='live',409,'This live request cannot be scheduled again.');}
  $v['owner_id']=auth('app_users')->id();$v['review_status']='pending';$v['published']=false;$v['is_demo']=false;$v['starts_at']=\Carbon\Carbon::parse($v['starts_at'])->utc();$v['ends_at']=\Carbon\Carbon::parse($v['ends_at'])->utc();$v['created_at']=$v['updated_at']=now();
  $id=DB::table('experiences')->insertGetId($v);
  if($requestId){DB::table('live_event_requests')->where('id',$requestId)->update(['status'=>'scheduled','experience_id'=>$id,'updated_at'=>now()]);if($v['private']??false)DB::table('experience_invites')->insert(['experience_id'=>$id,'user_id'=>$liveRequest->sender_id,'invited'=>true,'created_at'=>now(),'updated_at'=>now()]);}
  return response()->json(['status'=>true,'data'=>['id'=>$id],'message'=>'Submitted for admin review.']);
 }
 public function save(Request $request){
  $v=$request->validate(['private'=>'nullable|boolean','id'=>'nullable|integer|exists:experiences,id','owner_id'=>'nullable|integer|exists:users,id','review_status'=>'required|in:pending,approved,rejected','review_note'=>'nullable|string|max:2000','title'=>'required|string|max:120','category'=>'required|in:event,party,live','description'=>'required|string|max:5000','venue'=>'required|string|max:160','starts_at'=>'required|date','ends_at'=>'required|date|after:starts_at','currency_code'=>'required|exists:currencies,code','amount_minor'=>'required|integer|min:0|max:1000000000','capacity'=>'required|integer|min:1|max:100000','published'=>'required|boolean','is_demo'=>'required|boolean']);
  if(($v['private']??false)&&((int)$v['amount_minor']<1||$v['category']!=='live'))throw \Illuminate\Validation\ValidationException::withMessages(['amount_minor'=>'VIP live events require a paid ticket price.']);
  if(!empty($v['owner_id']))\App\Services\EarnerAccess::require($v['owner_id'],\App\Services\EarnerAccess::eventCategory($v['category']));
  DB::transaction(function()use($v){$id=$v['id']??null;unset($v['id']);$v['published']=$v['review_status']==='approved' && $v['published'];$v['updated_at']=now();$v['starts_at']=\Carbon\Carbon::parse($v['starts_at'])->utc();$v['ends_at']=\Carbon\Carbon::parse($v['ends_at'])->utc();
   if(!DB::table('currencies')->where('code',$v['currency_code'])->where('enabled',true)->exists())throw \Illuminate\Validation\ValidationException::withMessages(['currency_code'=>'Choose an enabled currency.']);
   if($id){$old=DB::table('experiences')->where('id',$id)->lockForUpdate()->first();$v['private']=$v['private']??($old->private??false);if($v['private']&&$v['published']&&((int)$v['amount_minor']<1||$v['category']!=='live'))throw \Illuminate\Validation\ValidationException::withMessages(['amount_minor'=>'VIP live events require a paid ticket price.']);$count=DB::table('experience_tickets')->where('experience_id',$id)->where('status','confirmed')->count();if($count){foreach(['owner_id','currency_code','amount_minor','starts_at','ends_at','category','private'] as $field)if((string)($v[$field]??null)!==(string)$old->$field)throw \Illuminate\Validation\ValidationException::withMessages([$field=>'Issued tickets exist. Preserve the organizer, price, currency, category and schedule; resolve tickets before changing them.']);}if($count && ($v['capacity']<$count || $v['is_demo']))throw \Illuminate\Validation\ValidationException::withMessages(['capacity'=>'Preserve issued tickets and their capacity.']);DB::table('experiences')->where('id',$id)->update($v);}else{$v['created_at']=now();DB::table('experiences')->insert($v);}
  });return redirect()->route('experiences.admin')->with('success','Experience saved.');
 }
 public function invite(Request $request,\App\Services\LiveMedia $media){
  $v=$request->validate(['id'=>'required|integer','user_id'=>'required|integer|exists:users,id','invited'=>'required|boolean']);
  $roomId=DB::transaction(function()use($v){
   $event=DB::table('experiences')->where('id',$v['id'])->lockForUpdate()->first();abort_unless($event&&(int)$event->owner_id===(int)auth('app_users')->id()&&$event->category==='live'&&$event->private,403);
   $guest=DB::table('users')->find($v['user_id']);$host=auth('app_users')->user();abort_unless($guest&&!$guest->is_block&&(bool)$guest->qa_coin_mode===(bool)$host->qa_coin_mode,403);
   DB::table('experience_invites')->updateOrInsert(['experience_id'=>$event->id,'user_id'=>$v['user_id']],['invited'=>$v['invited'],'created_at'=>now(),'updated_at'=>now()]);
   $room=DB::table('live_rooms')->where('experience_id',$event->id)->first();if($room)DB::table('live_room_members')->updateOrInsert(['room_id'=>$room->id,'user_id'=>$v['user_id']],array_merge(['invited'=>$v['invited'],'created_at'=>now(),'updated_at'=>now()],$v['invited']?['removed'=>false]:[]));return $room?->id;
  });
  return response()->json(['status'=>true]);
 }
 public function earn(){
  $me=auth('app_users')->user();if(!$me)return response()->json(['status'=>false],401);
  return response()->json(['status'=>true,'data'=>array_merge(\App\Services\FundedStars::summary($me->id),['received_gifts'=>DB::table('gift_transactions')->where('receiver_id',$me->id)->count(),'received_coins'=>(int)DB::table('gift_transactions')->where('receiver_id',$me->id)->sum('coin_price'),'wallet_coins'=>(int)$me->wallet,'payout_available'=>(bool)DB::table('earning_policy')->where('id',1)->value('withdrawals_enabled') && !$me->qa_coin_mode,'verified'=>(int)$me->is_verified===2,'message'=>'Funded gifts, paid Stars and settled sales can earn cash at the creator share. Free Stars do not. Open Earnings & withdrawals to apply and view released earnings.'])]);
 }
}
