<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Models\{Users,AdminActivityLog};
use App\Services\ExplorePayments;

class ExploreOperationsController extends Controller {
    public function moderate(Request $request){
        $v=$request->validate(['user_id'=>'required|integer|exists:users,id','action'=>'required|in:block,ban,restore','note'=>'required|string|min:5|max:2000']);
        DB::transaction(function()use($v){
            $user=Users::whereKey($v['user_id'])->lockForUpdate()->firstOrFail();
            $user->is_block=$v['action']==='restore'?0:1;
            $user->moderation_status=['restore'=>'active','block'=>'blocked','ban'=>'banned'][$v['action']];
            $user->moderation_note=$v['note'];$user->save();
            if($user->is_block)DB::table('personal_access_tokens')->where('tokenable_id',$user->id)->whereIn('tokenable_type',[Users::class,\App\Models\User::class])->delete();
            AdminActivityLog::record('user.'.$v['action'],'user',$user->id,$v['note']);
        });
        return back()->with('success','Account access updated. Blocked and banned providers are excluded from Explore.');
    }
    public function tickets(Request $request){
        $v=$request->validate(['q'=>'nullable|string|max:120','event_id'=>'nullable|integer','status'=>'nullable|in:confirmed,cancelled']);
        $query=DB::table('experience_tickets as t')->join('experiences as e','e.id','=','t.experience_id')->leftJoin('users as u','u.id','=','t.user_id')
            ->select('t.*','e.title','e.starts_at','e.venue','u.fullname');
        if(!empty($v['q']))$query->where(fn($q)=>$q->where('t.ticket_code','like','%'.$v['q'].'%')->orWhere('e.title','like','%'.$v['q'].'%')->orWhere('u.fullname','like','%'.$v['q'].'%'));
        if(!empty($v['event_id']))$query->where('t.experience_id',$v['event_id']);
        if(!empty($v['status']))$query->where('t.status',$v['status']);
        return view('explore-operations.tickets',['tickets'=>$query->orderByDesc('t.id')->paginate(30)->withQueryString()]);
    }
    public function ticketReview(Request $request){
        $v=$request->validate(['id'=>'required|integer|exists:experience_tickets,id','action'=>'required|in:check_in,cancel']);
        try{DB::transaction(function()use($v){
            $ticket=DB::table('experience_tickets')->find($v['id']);
            DB::table('users')->where('id',$ticket->user_id)->lockForUpdate()->first();
            $event=DB::table('experiences')->where('id',$ticket->experience_id)->lockForUpdate()->first();
            $ticket=DB::table('experience_tickets')->where('id',$ticket->id)->lockForUpdate()->first();
            if($v['action']==='check_in'){
                if($ticket->status!=='confirmed'||!$event||$event->ends_at<=now()||$event->is_demo)throw new \DomainException('Only a confirmed ticket for an active event can check in.');
                if(!$ticket->checked_in_at)DB::table('experience_tickets')->where('id',$ticket->id)->update(['checked_in_at'=>now(),'updated_at'=>now()]);
            }else{
                if($ticket->status==='cancelled')return;
                if($ticket->checked_in_at||!$event||$event->starts_at<=now())throw new \DomainException('Admission has started or this ticket was used. Contact payment support.');
                ExplorePayments::refund($ticket->payment_order_id);
                DB::table('experience_tickets')->where('id',$ticket->id)->update(['status'=>'cancelled','updated_at'=>now()]);
            }
            AdminActivityLog::record('ticket.'.$v['action'],'ticket',$ticket->id);
        });}catch(\DomainException $e){throw ValidationException::withMessages(['ticket'=>$e->getMessage()]);}
        return back()->with('success','Ticket updated. Eligible cancellation refunds return to the guest wallet.');
    }
    public function slotReview(Request $request){
        $v=$request->validate(['id'=>'required|integer|exists:place_slots,id','enabled'=>'required|boolean']);
        DB::transaction(function()use($v){
            $slot=DB::table('place_slots')->find($v['id']);
            DB::table('place_listings')->where('id',$slot->listing_id)->lockForUpdate()->first();
            $used=DB::table('place_reservation_slots as rs')->join('place_reservations as r','r.id','=','rs.reservation_id')->where('rs.slot_id',$slot->id)->where(fn($q)=>\App\Services\ReservationHolds::active($q))->exists();
            if($used)throw ValidationException::withMessages(['slot'=>'This slot has an active booking or hold. Resolve the reservation before changing availability.']);
            DB::table('place_slots')->where('id',$slot->id)->update(['enabled'=>$v['enabled'],'updated_at'=>now()]);
            AdminActivityLog::record('slot.availability','slot',$slot->id);
        });
        return back()->with('success','Availability updated.');
    }
    public function payments(Request $request){
        $v=$request->validate(['q'=>'nullable|string|max:120','kind'=>'nullable|in:topup,reservation,ticket,content,pack,plan','status'=>'nullable|in:pending,settled,failed,reversed,refunded']);
        $installed = \App\Services\PaymentRouter::installed();
        $query=DB::table('commerce_orders as o')->leftJoin('users as u','u.id','=','o.user_id')->select('o.id','o.user_id','o.kind','o.item_id','o.currency_code','o.amount_minor','o.status','o.created_at','o.tracking_id','u.fullname');
        if ($installed) {
            $query->addSelect('o.payment_provider', 'o.payment_review');
        } else {
            $query->selectRaw("CASE WHEN o.tracking_id IS NOT NULL THEN 'pesapal' END AS payment_provider, CASE WHEN o.kind='topup' AND o.status='pending' THEN CASE WHEN u.id IS NULL THEN 'deleted_account' WHEN o.tracking_id IS NULL THEN 'provider_unknown' WHEN o.created_at < ? THEN 'historic_pending' END END AS payment_review", [now()->subDays(30)]);
        }
        foreach(['kind','status'] as $field)if(!empty($v[$field]))$query->where('o.'.$field,$v[$field]);
        if(!empty($v['q']))$query->where(fn($q)=>$q->where('o.id','like','%'.$v['q'].'%')->orWhere('u.fullname','like','%'.$v['q'].'%'));
        if ($request->boolean('review')) {
            if ($installed) $query->whereNotNull('o.payment_review');
            else $query->where('o.kind','topup')->where('o.status','pending')->where(fn($q)=>$q
                ->whereNull('u.id')->orWhereNull('o.tracking_id')->orWhere('o.created_at','<',now()->subDays(30)));
        }
        $pending = $installed ? DB::table('commerce_orders')->where('kind','topup')->where('status','pending')
            ->selectRaw('payment_provider, count(*) as total, min(created_at) as oldest')
            ->groupBy('payment_provider')->get() : [];
        return view('explore-operations.payments',[
            'routing'=>\Illuminate\Support\Facades\Schema::hasTable('payment_routing') ? DB::table('payment_routing')->find(1) : null,
            'canRoute'=>PaymentRoutingController::permitted($request),
            'checks'=>app(\App\Services\ObPay::class)->checks(),
            'pending'=>$pending,
            'orders'=>$query->orderByDesc('o.created_at')->paginate(30)->withQueryString(),'currencies'=>DB::table('currencies')->pluck('decimals','code')]);
    }
    public function reconcile(Request $request){
        $v=$request->validate(['id'=>'required|uuid']);
        $order=DB::table('commerce_orders')->where('id',$v['id'])->where('kind','topup')->first();
        abort_unless($order && $order->tracking_id,404);
        try {$status=app(\App\Services\PaymentRouter::class)->verify($order);}
        catch(\Throwable $e){throw ValidationException::withMessages(['payment'=>'Provider verification is unavailable or the amount/reference requires reconciliation. No manual credit was issued.']);}
        AdminActivityLog::record('payment.verify','order',$order->id);
        return back()->with('success','Payment status is '.$status.'. Pending checks respect the provider retry interval.');
    }
    public function videos(){return view('explore-operations.videos',['videos'=>DB::table('short_videos as v')->leftJoin('users as u','u.id','=','v.user_id')->select('v.*','u.fullname')->orderByDesc('v.id')->paginate(24)]);}
    public function videoReview(Request $request){$v=$request->validate(['id'=>'required|integer|exists:short_videos,id','hidden'=>'required|boolean']);DB::table('short_videos')->where('id',$v['id'])->update(['admin_hidden'=>$v['hidden'],'updated_at'=>now()]);AdminActivityLog::record('video.moderation','short_video',$v['id']);return back()->with('success','Video visibility updated.');}
}
