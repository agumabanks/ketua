<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;use Illuminate\Support\Facades\DB;use Illuminate\Support\Str;use Illuminate\Validation\ValidationException;
class PlaceController extends Controller {
 private function availablePlaces(){
  $qa=(bool)(auth('app_users')->user()?->qa_coin_mode??false);
  return DB::table('place_listings')->where(function($q)use($qa){
   if(!$qa)$q->whereNull('owner_id');
   $q->orWhereIn('owner_id',fn($u)=>$u->select('id')->from('users')->where('is_block',0)->where('qa_coin_mode',$qa));
  });
 }

 private function owner(){return auth('app_users')->user()?->id;}
 private function adult(){ $u=auth('app_users')->user();return $u && !$u->is_block && $u->dob && \Carbon\Carbon::parse($u->dob)->age>=18; }
 public function rules(){return ['title'=>'required|string|max:120','category'=>'required|in:date,stay,spa','description'=>'required|string|max:4000','country'=>'required|string|max:100','district'=>'required|string|max:100','town'=>'required|string|max:100','address'=>'required|string|max:250','latitude'=>'required|numeric|between:-90,90','longitude'=>'required|numeric|between:-180,180','currency_code'=>'required|exists:currencies,code','price_min'=>'required|integer|min:0|max:1000000000','price_max'=>'required|integer|gte:price_min|max:1000000000','price_unit'=>'required|in:person,night,session','includes'=>'required|string|max:3000','image_url'=>'nullable|url|starts_with:https://|max:500'];}
 public function unit($v){$expected=['date'=>'person','stay'=>'night','spa'=>'session'][$v['category']];if($v['price_unit']!==$expected)throw ValidationException::withMessages(['price_unit'=>'Use '.$expected.' pricing for this category.']);}
 public function enabledCurrency($code){if(!DB::table('currencies')->where('code',$code)->where('enabled',true)->exists())throw ValidationException::withMessages(['currency_code'=>'Choose an enabled currency.']);}
 public function index(Request $r){$v=$r->validate(['category'=>'nullable|in:date,stay,spa','currency'=>'required|exists:currencies,code','budget_min'=>'nullable|integer|min:0','budget_max'=>'nullable|integer|min:0|gte:budget_min','district'=>'nullable|string|max:100']);$q=$this->availablePlaces()->where('published',true)->where('status','approved')->where('currency_code',$v['currency']);$this->enabledCurrency($v['currency']);foreach(['category','district'] as $k)if(!empty($v[$k]))$q->where($k,$v[$k]);if(isset($v['budget_min']))$q->where('price_max','>=',$v['budget_min']);if(isset($v['budget_max']))$q->where('price_min','<=',$v['budget_max']);return response()->json(['status'=>true,'data'=>\App\Services\PlaceAudience::filter($q->select('owner_id','id','title','category','description','country','district','town','address','latitude','longitude','currency_code','price_min','price_max','price_unit','includes','image_url')->orderBy('price_min')->limit(80)->get(),(int)$this->owner())->map(function($p){unset($p->owner_id);return $p;})->values(),'message'=>'Price ranges are estimates. Select an available slot for an exact reservation quote.']);}
 public function slots($id){$p=$this->availablePlaces()->where('id',$id)->where('status','approved')->where('published',true)->first();if(!$p||!\App\Services\PlaceAudience::visible($p,(int)$this->owner()))return response()->json(['status'=>false],404);$slots=DB::table('place_slots')->where('listing_id',$id)->where('enabled',true)->where('starts_at','>',now())->orderBy('starts_at')->limit(100)->get();foreach($slots as $s){$used=DB::table('place_reservation_slots as rs')->join('place_reservations as r','r.id','=','rs.reservation_id')->where('rs.slot_id',$s->id)->where(fn($q)=>\App\Services\ReservationHolds::active($q))->sum('rs.quantity');$s->remaining=max(0,$s->capacity-$used);$s->starts_at=\Carbon\Carbon::parse($s->starts_at,'UTC')->toIso8601String();$s->ends_at=\Carbon\Carbon::parse($s->ends_at,'UTC')->toIso8601String();}return response()->json(['status'=>true,'data'=>$slots,'listing'=>array_intersect_key((array)$p,array_flip(['id','title','category','description','country','district','town','address','latitude','longitude','currency_code','price_min','price_max','price_unit','includes','image_url']))]);}
 public function submit(Request $r){return (new ProviderOperationsController)->place($r);}
 public function submitNew(Request $r){if(!$this->adult())return response()->json(['status'=>false,'message'=>'Complete an adult profile first.'],403);$v=$r->validate($this->rules());\App\Services\EarnerAccess::require($this->owner(),\App\Services\EarnerAccess::placeCategory($v['category']));$this->unit($v);$this->enabledCurrency($v['currency_code']);$v['owner_id']=$this->owner();$v['status']='pending';$v['published']=false;$v['created_at']=$v['updated_at']=now();$id=DB::table('place_listings')->insertGetId($v);return response()->json(['status'=>true,'data'=>['id'=>$id,'status'=>'pending'],'message'=>'Listing submitted for administrator review.']);}
 public function ownerReservations(){
  $rows=DB::table('place_reservations as r')->join('place_listings as p','p.id','=','r.listing_id')->where('p.owner_id',$this->owner())->select('r.id','r.reference','r.quantity','r.total_minor','r.currency_code','r.status','r.review_note','r.created_at','r.payment_status','r.payment_due_at','p.title','p.category')->orderByDesc('r.id')->limit(100)->get();
  foreach($rows as $row){$times=DB::table('place_reservation_slots as rs')->join('place_slots as s','s.id','=','rs.slot_id')->where('rs.reservation_id',$row->id)->selectRaw('MIN(s.starts_at) as starts_at, MAX(s.ends_at) as ends_at')->first();$row->starts_at=$times?->starts_at?\Carbon\Carbon::parse($times->starts_at,'UTC')->toIso8601String():null;$row->ends_at=$times?->ends_at?\Carbon\Carbon::parse($times->ends_at,'UTC')->toIso8601String():null;if(\App\Services\ReservationHolds::expired($row))$row->status='expired';if($row->status==='requested'&&$row->created_at<=now()->subDay())$row->status='expired';}
  return response()->json(['status'=>true,'data'=>$rows,'message'=>'Admin confirms availability. Guests pay confirmed bookings from their KETUA account; paid bookings create pending host earnings.']);
 }
 public function mine(){return response()->json(['status'=>true,'data'=>DB::table('place_listings')->where('owner_id',$this->owner())->orderByDesc('id')->limit(100)->get()]);}
 public function reservations(){ $rows=DB::table('place_reservations as r')->join('place_listings as p','p.id','=','r.listing_id')->where('r.user_id',$this->owner())->select('r.*','p.title','p.category','p.address','p.town')->orderByDesc('r.id')->limit(100)->get();foreach($rows as $row){$times=DB::table('place_reservation_slots as rs')->join('place_slots as s','s.id','=','rs.slot_id')->where('rs.reservation_id',$row->id)->selectRaw('MIN(s.starts_at) as starts_at, MAX(s.ends_at) as ends_at')->first();$row->starts_at=$times?->starts_at?\Carbon\Carbon::parse($times->starts_at,'UTC')->toIso8601String():null;$row->ends_at=$times?->ends_at?\Carbon\Carbon::parse($times->ends_at,'UTC')->toIso8601String():null;if(\App\Services\ReservationHolds::expired($row))$row->status='expired';if($row->status==='requested'&&$row->created_at<=now()->subDay())$row->status='expired';}return response()->json(['status'=>true,'data'=>$rows]); }
 public function reserve(Request $r){if(!$this->adult())return response()->json(['status'=>false,'message'=>'Complete an adult profile first.'],403);$v=$r->validate(['listing_id'=>'required|integer','slot_ids'=>'required|array|min:1|max:7','slot_ids.*'=>'required|integer|distinct','quantity'=>'required|integer|min:1|max:20','request_key'=>'required|uuid']);$me=$this->owner();return DB::transaction(function()use($v,$me){$account=DB::table('users')->where('id',$me)->lockForUpdate()->first();if(!$account || $account->is_block)return response()->json(['status'=>false],403);$p=$this->availablePlaces()->where('id',$v['listing_id'])->lockForUpdate()->first();if(!$p||!$p->published||$p->status!=='approved'||!\App\Services\PlaceAudience::visible($p,(int)$me))return response()->json(['status'=>false,'message'=>'Listing unavailable.'],409);$old=DB::table('place_reservations')->where('user_id',$me)->where('request_key',$v['request_key'])->first();if($old){$ids=DB::table('place_reservation_slots')->where('reservation_id',$old->id)->pluck('slot_id')->sort()->values()->all();$new=$v['slot_ids'];sort($new);if($old->listing_id!=$p->id||$old->quantity!=$v['quantity']||$ids!=$new)return response()->json(['status'=>false,'message'=>'Request key already used for another reservation.'],409);return response()->json(['status'=>true,'data'=>$old]);}
 $this->enabledCurrency($p->currency_code);$slots=DB::table('place_slots')->where('listing_id',$p->id)->whereIn('id',$v['slot_ids'])->orderBy('starts_at')->lockForUpdate()->get();if($slots->count()!=count($v['slot_ids'])||($p->category!=='stay'&&$slots->count()!=1))return response()->json(['status'=>false,'message'=>'Choose valid availability.'],422);
 $total=0;$last=null;foreach($slots as $s){if(!$s->enabled||$s->starts_at<=now())return response()->json(['status'=>false,'message'=>'This slot is unavailable.'],409);if($p->category==='stay'&&(\Carbon\Carbon::parse($s->ends_at)->diffInSeconds(\Carbon\Carbon::parse($s->starts_at),true)!=86400||($last!==null&&$last!=$s->starts_at)))return response()->json(['status'=>false,'message'=>'Choose consecutive nights, up to one week.'],422);$last=$s->ends_at;$used=DB::table('place_reservation_slots as rs')->join('place_reservations as r','r.id','=','rs.reservation_id')->where('rs.slot_id',$s->id)->where(fn($q)=>\App\Services\ReservationHolds::active($q))->sum('rs.quantity');if($used+$v['quantity']>$s->capacity)return response()->json(['status'=>false,'message'=>'Not enough availability.'],409);$total+=$s->amount_minor*$v['quantity'];}
 $id=DB::table('place_reservations')->insertGetId(['reference'=>(string)Str::uuid(),'user_id'=>$me,'listing_id'=>$p->id,'request_key'=>$v['request_key'],'quantity'=>$v['quantity'],'total_minor'=>$total,'currency_code'=>$p->currency_code,'status'=>'requested','payment_status'=>$total>0?'unpaid':'not_required','created_at'=>now(),'updated_at'=>now()]);foreach($slots as $s)DB::table('place_reservation_slots')->insert(['reservation_id'=>$id,'slot_id'=>$s->id,'quantity'=>$v['quantity']]);if($p->owner_id && $p->owner_id!=$me)\App\Services\UserAlerts::send($p->owner_id,'KETUA bookings','New reservation request for '.$p->title.'. Open your listing bookings to review.');return response()->json(['status'=>true,'data'=>DB::table('place_reservations')->find($id),'message'=>'Request sent. Once confirmed, pay securely from your KETUA account before arrival.']);});}
 public function cancel(Request $r){
  $v=$r->validate(['id'=>'required|integer']);
  try{return DB::transaction(function()use($v){
   DB::table('users')->where('id',$this->owner())->lockForUpdate()->first();
   $res=DB::table('place_reservations')->where('id',$v['id'])->where('user_id',$this->owner())->first();if(!$res)return response()->json(['status'=>false],404);
   DB::table('place_listings')->where('id',$res->listing_id)->lockForUpdate()->first();
   $res=DB::table('place_reservations')->where('id',$res->id)->lockForUpdate()->first();
   if(!in_array($res->status,['requested','confirmed']))return response()->json(['status'=>true]);
   if($res->payment_status==='paid'){
    $start=DB::table('place_reservation_slots as rs')->join('place_slots as s','s.id','=','rs.slot_id')->where('rs.reservation_id',$res->id)->min('s.starts_at');
    if(!$start||$start<=now())throw new \DomainException('The service has started. Contact support for cancellation review.');
    \App\Services\ExplorePayments::refund($res->payment_order_id);
   }
   DB::table('place_reservations')->where('id',$res->id)->update(['status'=>'cancelled','payment_status'=>$res->payment_status==='paid'?'refunded':$res->payment_status,'updated_at'=>now()]);
   return response()->json(['status'=>true,'message'=>'Reservation cancelled. Any eligible payment was returned to your KETUA wallet.']);
  });}catch(\DomainException $e){return response()->json(['status'=>false,'message'=>$e->getMessage()],409);}
 }
 public function admin(Request $request){
  $airStayOnly=$request->routeIs('places.airstay');
  $category=$request->validate(['category'=>'nullable|in:date,spa,stay'])['category']??null;
  $places=DB::table('place_listings');
  $reservations=DB::table('place_reservations as r')->join('place_listings as p','p.id','=','r.listing_id')->select('r.*','p.title');
  $slots=DB::table('place_slots');
  if($category && !$airStayOnly)$places->where('category',$category);
  $filters=$request->validate(['q'=>'nullable|string|max:100','listing_status'=>'nullable|in:pending,approved,rejected']);
  if(!empty($filters['q']))$places->where(fn($q)=>$q->where('title','like','%'.$filters['q'].'%')->orWhere('town','like','%'.$filters['q'].'%')->orWhere('district','like','%'.$filters['q'].'%'));
  if(!empty($filters['listing_status']))$places->where('status',$filters['listing_status']);
  if($airStayOnly){
   $places->where('category','stay');
   $reservations->where('p.category','stay');
   $slots->whereIn('listing_id',fn($query)=>$query->select('id')->from('place_listings')->where('category','stay'));
  }
  $selected=null;
  if($request->filled('listing')){
   $selectedQuery=DB::table('place_listings')->where('id',$request->validate(['listing'=>'required|integer|min:1'])['listing']);
   if($airStayOnly)$selectedQuery->where('category','stay');
   $selected=$selectedQuery->first();
   abort_unless($selected,404);
  }
  $editing=$selected || $request->boolean('create');
  $listingPage=$places->orderByDesc('id')->paginate(24,['*'],'listings_page')->withQueryString();
  $reservationPage=$reservations->orderByDesc('r.id')->paginate(20,['*'],'reservations_page')->withQueryString();
  $slotPage=$selected ? DB::table('place_slots')->where('listing_id',$selected->id)->orderByDesc('starts_at')->paginate(30,['*'],'slots_page')->withQueryString() : null;
  return view('places',[
   'selectedListing'=>$selected,
   'editingListing'=>$editing,
   'editorSlots'=>$slotPage?->getCollection()??collect(),'slotPage'=>$slotPage,'listingPage'=>$listingPage,'reservationPage'=>$reservationPage,
   'airStayOnly'=>$airStayOnly,
   'places'=>$listingPage->getCollection(),
   'reservations'=>$reservationPage->getCollection()->map(function($row){$times=DB::table('place_reservation_slots as rs')->join('place_slots as s','s.id','=','rs.slot_id')->where('rs.reservation_id',$row->id)->selectRaw('MIN(s.starts_at) as starts_at, MAX(s.ends_at) as ends_at')->first();$row->starts_at=$times?->starts_at;$row->ends_at=$times?->ends_at;return $row;}),
   'currencies'=>DB::table('currencies')->where('enabled',true)->get(),
   'slots'=>$slots->orderByDesc('id')->limit(200)->get(),
  ]);
 }
 public function save(Request $r){$v=$r->validate($this->rules()+['id'=>'nullable|integer|exists:place_listings,id','owner_id'=>'nullable|integer|exists:users,id','status'=>'required|in:pending,approved,rejected','published'=>'required|boolean','review_note'=>'nullable|string|max:2000']);$this->unit($v);$this->enabledCurrency($v['currency_code']);if(!empty($v['owner_id']))\App\Services\EarnerAccess::require($v['owner_id'],\App\Services\EarnerAccess::placeCategory($v['category']));DB::transaction(function()use($v){$id=$v['id']??null;unset($v['id']);$v['published']=$v['status']==='approved'&&$v['published'];$v['updated_at']=now();if($id){$old=DB::table('place_listings')->where('id',$id)->lockForUpdate()->first();if(array_key_exists('owner_id',$v) && (string)$v['owner_id']!==(string)$old->owner_id && DB::table('place_reservations')->where('listing_id',$id)->whereIn('status',['requested','confirmed'])->exists())throw ValidationException::withMessages(['owner_id'=>'Resolve active reservations before changing the host.']);if($old->currency_code!==$v['currency_code']&&DB::table('place_reservations')->where('listing_id',$id)->exists())throw ValidationException::withMessages(['currency_code'=>'Keep the currency for existing reservations.']);DB::table('place_listings')->where('id',$id)->update($v);}else{$v['created_at']=now();DB::table('place_listings')->insert($v);}});return back()->with('success','Listing saved.');}
 public function ownSlots(){
  $rows=DB::table('place_slots')->whereIn('listing_id',fn($q)=>$q->select('id')->from('place_listings')->where('owner_id',$this->owner()))->orderBy('starts_at')->limit(300)->get();
  $reserved=DB::table('place_reservation_slots as rs')->join('place_reservations as r','r.id','=','rs.reservation_id')->whereIn('rs.slot_id',$rows->pluck('id'))->where(fn($q)=>\App\Services\ReservationHolds::active($q))->selectRaw('rs.slot_id, SUM(rs.quantity) as reserved')->groupBy('rs.slot_id')->pluck('reserved','slot_id');
  foreach($rows as $row)$row->reserved=(int)($reserved[$row->id]??0);
  return response()->json(['status'=>true,'data'=>$rows]);
 }
 public function ownSlotSave(Request $request){return \App\Services\ProviderSubmission::run($request,'availability',fn()=>$this->ownSlotSaveNew($request));}
 public function ownSlotSaveNew(Request $request){
  $listing=DB::table('place_listings')->where('id',$request->input('listing_id'))->where('owner_id',$this->owner())->first();if(!$listing)abort(404);
  \App\Services\EarnerAccess::require($this->owner(),\App\Services\EarnerAccess::placeCategory($listing->category));
  $request->attributes->set('provider_slot',true);$this->slotSave($request);
  return response()->json(['status'=>true,'message'=>'Availability added.']);
 }
 public function slotSave(Request $r){$v=$r->validate(['id'=>'nullable|integer|exists:place_slots,id','listing_id'=>'required|integer|exists:place_listings,id','starts_at'=>'required|date|after:now','ends_at'=>'required|date|after:starts_at','amount_minor'=>'required|integer|min:0|max:1000000000','capacity'=>'required|integer|min:1|max:1000']);DB::transaction(function()use($v,$r){$p=DB::table('place_listings')->where('id',$v['listing_id'])->lockForUpdate()->first();if($r->attributes->get('provider_slot') && (int)$p->owner_id!==(int)$this->owner())abort(403);if($v['amount_minor']<$p->price_min||$v['amount_minor']>$p->price_max)throw ValidationException::withMessages(['amount_minor'=>'Keep the slot price within the listing price range.']);$start=\Carbon\Carbon::parse($v['starts_at'])->utc();$end=\Carbon\Carbon::parse($v['ends_at'])->utc();if($p->category==='stay'&&$start->diffInSeconds($end,true)!=86400)throw ValidationException::withMessages(['ends_at'=>'An AirStay slot must be exactly one night (24 hours).']);if(DB::table('place_slots')->where('listing_id',$p->id)->where('starts_at','<',$end)->where('ends_at','>',$start)->when(!empty($v['id']),fn($q)=>$q->where('id','!=',$v['id']))->exists())throw ValidationException::withMessages(['starts_at'=>'Availability overlaps an existing slot.']);$v['starts_at']=$start;$v['ends_at']=$end;$v['updated_at']=now();
 if(!empty($v['id'])){
  $slot=DB::table('place_slots')->where('id',$v['id'])->where('listing_id',$p->id)->first();if(!$slot)throw ValidationException::withMessages(['id'=>'Use a slot from this listing.']);
  $used=DB::table('place_reservation_slots as rs')->join('place_reservations as r','r.id','=','rs.reservation_id')->where('rs.slot_id',$slot->id)->where(fn($q)=>\App\Services\ReservationHolds::active($q))->exists();
  if($used)throw ValidationException::withMessages(['id'=>'Resolve active bookings and holds before editing this slot.']);
  $slotId=$v['id'];unset($v['id']);DB::table('place_slots')->where('id',$slotId)->update($v);
 }else{unset($v['id']);$v['created_at']=now();DB::table('place_slots')->insert($v);}});return back()->with('success','Availability added.');}
 public function review(Request $r){$v=$r->validate(['id'=>'required|integer|exists:place_reservations,id','status'=>'required|in:confirmed,rejected,cancelled','review_note'=>'nullable|string|max:2000']);DB::transaction(function()use($v){$res=DB::table('place_reservations')->find($v['id']);DB::table('users')->where('id',$res->user_id)->lockForUpdate()->first();$p=DB::table('place_listings')->where('id',$res->listing_id)->lockForUpdate()->first();$res=DB::table('place_reservations')->find($v['id']);if(!in_array($res->status,['requested','confirmed']))throw ValidationException::withMessages(['status'=>'This request is closed.']);if($v['status']==='confirmed'&&$res->status==='requested'&&$res->created_at<=now()->subDay())throw ValidationException::withMessages(['status'=>'This hold has expired. Request new availability.']);if($v['status']==='confirmed'&&(!$p->published||$p->status!=='approved'))throw ValidationException::withMessages(['status'=>'Approve and publish the listing first.']);if($v['status']==='confirmed'){
 if(\App\Services\ReservationHolds::expired($res))throw ValidationException::withMessages(['status'=>'Payment deadline expired. Ask the guest to make a new request.']);
 $assigned=DB::table('place_reservation_slots')->where('reservation_id',$res->id)->get();
 $slots=DB::table('place_slots')->where('listing_id',$res->listing_id)->whereIn('id',$assigned->pluck('slot_id'))->lockForUpdate()->get();
 if($assigned->isEmpty()||$assigned->count()!==$slots->count()||$slots->contains(fn($slot)=>!$slot->enabled||$slot->starts_at<=now()))throw ValidationException::withMessages(['status'=>'This availability has expired or been withdrawn. Request a new slot.']);
 if(($res->payment_status??null)==='unpaid' && empty($res->payment_due_at) && \Illuminate\Support\Facades\Schema::hasColumn('place_reservations','payment_due_at'))$v['payment_due_at']=min(now()->addDay()->toDateTimeString(),$slots->min('starts_at'));
 }
 if(in_array($v['status'],['rejected','cancelled']) && ($res->payment_status??'unpaid')==='paid'){
  $start=DB::table('place_reservation_slots as rs')->join('place_slots as s','s.id','=','rs.slot_id')->where('rs.reservation_id',$res->id)->min('s.starts_at');
  if(!$start||$start<=now())throw ValidationException::withMessages(['status'=>'Service already started. Escalate this paid cancellation for support review.']);
  try{\App\Services\ExplorePayments::refund($res->payment_order_id);}catch(\DomainException $e){throw ValidationException::withMessages(['status'=>$e->getMessage()]);}
  $v['payment_status']='refunded';
 }
 unset($v['id']);$v['updated_at']=now();DB::table('place_reservations')->where('id',$res->id)->update($v);\App\Services\UserAlerts::send($res->user_id,'KETUA reservation','Your reservation at '.$p->title.' is '.$v['status'].'. '.($v['review_note']??''));});return back()->with('success','Reservation updated.');}
}
