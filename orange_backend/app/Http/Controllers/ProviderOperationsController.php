<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Services\{EarnerAccess,ProviderSubmission,ReservationHolds};

class ProviderOperationsController extends Controller {
    public function place(Request $request) {
        return ProviderSubmission::run($request,'place',function()use($request){
            if(!$request->filled('id'))return (new PlaceController)->submitNew($request);
            $v=$request->validate((new PlaceController)->rules()+['id'=>'required|integer']);
            $place=DB::table('place_listings')->where('id',$v['id'])->where('owner_id',auth('app_users')->id())->lockForUpdate()->first();abort_unless($place,404);
            EarnerAccess::require($place->owner_id,EarnerAccess::placeCategory($v['category']));
            (new PlaceController)->unit($v);(new PlaceController)->enabledCurrency($v['currency_code']);
            $this->placeUnbooked($place->id);
            // Existing slot prices must still fit the edited listing; currency
            // and category changes require the old slots to be removed by staff.
            if(DB::table('place_slots')->where('listing_id',$place->id)->exists()){
                if($place->category!==$v['category']||$place->currency_code!==$v['currency_code'])throw ValidationException::withMessages(['category'=>'Existing availability requires the same category and currency.']);
                if(DB::table('place_slots')->where('listing_id',$place->id)->where('ends_at','>',now())->where(fn($q)=>$q->where('amount_minor','<',$v['price_min'])->orWhere('amount_minor','>',$v['price_max']))->exists())throw ValidationException::withMessages(['price_min'=>'Keep all existing availability within the listing price range.']);
            }
            unset($v['id']);DB::table('place_listings')->where('id',$place->id)->update($v+['status'=>'pending','published'=>false,'review_note'=>null,'updated_at'=>now()]);
            return response()->json(['status'=>true,'data'=>['id'=>$place->id],'message'=>'Changes submitted for publication review.']);
        });
    }
    public function event(Request $request) {
        return ProviderSubmission::run($request,'event',function()use($request){
            if(!$request->filled('id'))return (new ExperienceController)->submitNew($request);
            $v=$request->validate(['private'=>'nullable|boolean','id'=>'required|integer','title'=>'required|string|max:120','category'=>'required|in:event,party,live','description'=>'required|string|max:5000','venue'=>'required|string|max:160','starts_at'=>'required|date|after:now','ends_at'=>'required|date|after:starts_at','currency_code'=>'required|exists:currencies,code','amount_minor'=>'required|integer|min:0|max:1000000000','capacity'=>'required|integer|min:1|max:100000']);
            $event=DB::table('experiences')->where('id',$v['id'])->where('owner_id',auth('app_users')->id())->lockForUpdate()->first();abort_unless($event,404);
            if(($v['private']??false)&&$v['category']!=='live')throw ValidationException::withMessages(['private'=>'VIP entry is available for live events.']);
            if(($v['private']??$event->private??false)&&(int)$v['amount_minor']<1)throw ValidationException::withMessages(['amount_minor'=>'VIP events require a paid ticket price.']);
            EarnerAccess::require($event->owner_id,EarnerAccess::eventCategory($v['category']));$this->eventUnbooked($event->id);
            (new PlaceController)->enabledCurrency($v['currency_code']);
            $v['starts_at']=\Carbon\Carbon::parse($v['starts_at'])->utc();$v['ends_at']=\Carbon\Carbon::parse($v['ends_at'])->utc();unset($v['id']);
            DB::table('experiences')->where('id',$event->id)->update($v+['review_status'=>'pending','published'=>false,'review_note'=>null,'updated_at'=>now()]);
            return response()->json(['status'=>true,'data'=>['id'=>$event->id],'message'=>'Changes submitted for publication review.']);
        });
    }
    private function placeUnbooked(int $id): void {
        if(DB::table('place_reservations as r')->where('r.listing_id',$id)->where(fn($q)=>ReservationHolds::active($q))->where(function($q){$q->whereNotExists(fn($s)=>$s->selectRaw('1')->from('place_reservation_slots')->whereColumn('reservation_id','r.id'))->orWhereExists(fn($s)=>$s->selectRaw('1')->from('place_reservation_slots as rs')->join('place_slots as s','s.id','=','rs.slot_id')->whereColumn('rs.reservation_id','r.id')->where('s.ends_at','>',now()));})->exists())throw ValidationException::withMessages(['id'=>'Resolve active bookings and holds with support before changing or withdrawing this place.']);
    }
    private function eventUnbooked(int $id): void {
        if(DB::table('experience_tickets')->where('experience_id',$id)->where('status','confirmed')->exists())throw ValidationException::withMessages(['id'=>'Resolve issued tickets with support before changing or withdrawing this event.']);
    }
    public function withdraw(Request $request) {
        $v=$request->validate(['id'=>'required|integer','kind'=>'required|in:place,event']);
        return DB::transaction(function()use($v){
            $table=$v['kind']==='place'?'place_listings':'experiences';
            $owned=DB::table($table)->where('id',$v['id'])->where('owner_id',auth('app_users')->id())->lockForUpdate()->first();abort_unless($owned,404);
            if($v['kind']==='place')$this->placeUnbooked($owned->id);else $this->eventUnbooked($owned->id);
            DB::table($table)->where('id',$owned->id)->update(['published'=>false,'updated_at'=>now()]);
            return response()->json(['status'=>true,'message'=>'Offering withdrawn from Explore.']);
        });
    }
    public function availability(Request $request) {
        $v=$request->validate(['id'=>'required|integer','enabled'=>'required|boolean']);
        return DB::transaction(function()use($v){
            $slot=DB::table('place_slots')->find($v['id']);abort_unless($slot,404);
            $place=DB::table('place_listings')->where('id',$slot->listing_id)->where('owner_id',auth('app_users')->id())->lockForUpdate()->first();abort_unless($place,404);
            EarnerAccess::require($place->owner_id,EarnerAccess::placeCategory($place->category));
            if(DB::table('place_reservation_slots as rs')->join('place_reservations as r','r.id','=','rs.reservation_id')->where('rs.slot_id',$slot->id)->where(fn($q)=>ReservationHolds::active($q))->exists())throw ValidationException::withMessages(['slot'=>'Resolve active bookings and holds before changing this availability.']);
            if($v['enabled'] && $slot->starts_at<=now())throw ValidationException::withMessages(['slot'=>'Past availability cannot be enabled.']);
            DB::table('place_slots')->where('id',$slot->id)->update(['enabled'=>$v['enabled'],'updated_at'=>now()]);
            return response()->json(['status'=>true,'message'=>'Availability updated.']);
        });
    }
}
