<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Crypt};
use Illuminate\Support\Str;
use App\Services\Earnings;
use App\Services\EarnerAccess;
use App\Services\EarnerApprovals;
use Illuminate\Support\Facades\Schema;
class EarningsController extends Controller {
 public function summary(){
  $id=auth('app_users')->user()->id;$account=DB::table('earner_accounts')->where('user_id',$id)->first();$policy=DB::table('earning_policy')->where('id',1)->first();
  $balances=[];foreach(DB::table('currencies')->where('enabled',true)->get() as $c)$balances[]=['currency_code'=>$c->code,'decimals'=>$c->decimals,'available_minor'=>(int)Earnings::eligible($id,$c->code)->sum('net_minor')+(int)Earnings::gifts($id,$c->code)->sum('net_minor'),'pending_minor'=>Earnings::pending($id,$c->code)];
  return response()->json(['status'=>true,'data'=>array_merge(\App\Services\FundedStars::summary($id), ['withdrawals_enabled'=>(bool)$policy?->withdrawals_enabled,'creator_shares_bps'=>['gifts_and_paid_stars'=>$policy?->gift_creator_bps,'content'=>$policy?->content_creator_bps,'hosted_services'=>$policy?->host_creator_bps],'earner_status'=>$account?->status??'not_requested','service_categories'=>EarnerAccess::CATEGORIES,'category_guide'=>EarnerAccess::GUIDE,'currencies'=>DB::table('currencies')->where('enabled',true)->get(['code','decimals']),'applications'=>Schema::hasTable('earner_services')?EarnerApprovals::applications($id):[], 'server_now'=>now()->toIso8601String(),'application_note'=>$account?->note,'review_note'=>$account?->review_note,'balances'=>$balances,'withdrawals'=>DB::table('earning_withdrawals')->where('user_id',$id)->orderByDesc('created_at')->limit(100)->get(['id','currency_code','amount_minor','method','status','review_note','payment_reference','created_at','paid_at']),'message'=>($policy?->gift_creator_bps===null?'Gift and paid-Star revenue share is awaiting setup. ':'Gift and paid-Star earnings: '.($policy->gift_creator_bps/100).'% creator, '.((10000-$policy->gift_creator_bps)/100).'% platform. ').'Available earnings already include the platform share; withdrawal does not deduct it again. Earnings require settled funding, a seven-day hold and admin release. Request a withdrawal for admin review and external settlement. Free Stars, test/free/rewarded coins and unpaid quotes create no cash earnings.'])]);
 }
 public function apply(Request $r){
  $v=$r->validate(['note'=>'required|string|min:10|max:500','reason'=>'nullable|string|min:10|max:1500','categories'=>'nullable|array|min:1|max:8','categories.*'=>'required|distinct|in:'.implode(',',array_keys(EarnerAccess::CATEGORIES))]);
  $id=auth('app_users')->user()->id;
  return DB::transaction(function()use($id,$v){
   DB::table('users')->where('id',$id)->lockForUpdate()->first();
   $old=DB::table('earner_accounts')->where('user_id',$id)->first();
   if(!$old)DB::table('earner_accounts')->insert(['user_id'=>$id,'status'=>'pending','note'=>$v['note'],'created_at'=>now(),'updated_at'=>now()]);
   $submitted=0;
   foreach($v['categories']??['creator'] as $category){
    $existing=DB::table('earner_services')->where('user_id',$id)->where('category',$category)->first();
    if($existing && in_array($existing->status,['pending','approved','suspended']))continue;
    $submitted++;
    $schedule=EarnerApprovals::installed()?EarnerApprovals::schedule($category)+['application_version'=>(int)($existing?->application_version??0)+1]:[];
    DB::table('earner_services')->updateOrInsert(['user_id'=>$id,'category'=>$category],$schedule+['status'=>'pending','plan'=>$v['note'],'reason'=>$v['reason']??$v['note'],'review_note'=>null,'reviewed_at'=>null,'created_at'=>$existing?->created_at??now(),'updated_at'=>now()]);
   }
   if(!$submitted)throw \Illuminate\Validation\ValidationException::withMessages(['categories'=>'These categories are already under review, approved or suspended. Choose another category or contact support.']);
   $global=DB::table('earner_services')->where('user_id',$id)->where('status','approved')->exists()?'approved':'pending';
   DB::table('earner_accounts')->where('user_id',$id)->update(['status'=>$global,'note'=>$v['note'],'updated_at'=>now()]);
   return $this->summary();
  });
 }
 public function request(Request $r){$v=$r->validate(['expected_amount_minor'=>'required|integer|min:1','request_key'=>'required|uuid','currency_code'=>'required|exists:currencies,code','method'=>'required|in:mobile_money,bank','destination'=>'required|string|min:5|max:500']);$me=auth('app_users')->user();
  return DB::transaction(function()use($v,$me){$user=DB::table('users')->where('id',$me->id)->lockForUpdate()->first();$old=DB::table('earning_withdrawals')->where('user_id',$me->id)->where('request_key',$v['request_key'])->first();if($old){if($old->currency_code!==$v['currency_code']||$old->method!==$v['method']||Crypt::decryptString($old->destination)!==$v['destination'])return response()->json(['status'=>false,'message'=>'Request key already used.'],409);return response()->json(['status'=>true,'id'=>$old->id,'message'=>'Request already received.']);}
   if(!DB::table('earning_policy')->where('id',1)->value('withdrawals_enabled'))return response()->json(['status'=>false,'message'=>'Withdrawals are awaiting administrator payout setup.'],409);if($user->is_block||$user->qa_coin_mode||DB::table('earner_accounts')->where('user_id',$me->id)->value('status')!=='approved')return response()->json(['status'=>false,'message'=>'An approved earning account is required. Test coin accounts cannot withdraw.'],403);
   if(!DB::table('currencies')->where('code',$v['currency_code'])->where('enabled',true)->exists())return response()->json(['status'=>false,'message'=>'Currency unavailable.'],409);
   $sales=Earnings::eligible($me->id,$v['currency_code'])->orderBy('id')->lockForUpdate()->get();$gifts=Earnings::gifts($me->id,$v['currency_code'])->orderBy('id')->lockForUpdate()->get();$amount=(int)$sales->sum('net_minor')+(int)$gifts->sum('net_minor');if($amount!== (int)$v['expected_amount_minor'])return response()->json(['status'=>false,'message'=>'Available earnings changed. Refresh and review the amount.'],409);if($amount<=0)return response()->json(['status'=>false,'message'=>'No released cash earnings are available.'],409);
   $id=(string)Str::uuid();DB::table('earning_withdrawals')->insert(['id'=>$id,'user_id'=>$me->id,'request_key'=>$v['request_key'],'currency_code'=>$v['currency_code'],'amount_minor'=>$amount,'method'=>$v['method'],'destination'=>Crypt::encryptString($v['destination']),'created_at'=>now(),'updated_at'=>now()]);DB::table('creator_sales')->whereIn('id',$sales->pluck('id'))->update(['status'=>'reserved','withdrawal_id'=>$id,'updated_at'=>now()]);DB::table('gift_cash_earnings')->whereIn('id',$gifts->pluck('id'))->update(['status'=>'reserved','withdrawal_id'=>$id,'updated_at'=>now()]);Earnings::event($id,'requested','user:'.$me->id);return response()->json(['status'=>true,'id'=>$id,'message'=>'Withdrawal requested. No payment has been sent.']);
  });
 }
 public function admin(Request $request){
  $v=$request->validate(['account_status'=>'nullable|in:pending,approved,rejected,suspended,all','category'=>'nullable|in:'.implode(',',array_keys(EarnerAccess::CATEGORIES)),'q'=>'nullable|string|max:100','user_id'=>'nullable|integer|min:1']);
  $filter=$v['account_status']??'pending';$category=$v['category']??null;$search=trim($v['q']??'');$hasServices=Schema::hasTable('earner_services');
  // Match category and status on the SAME application. An approved service must
  // not hide a person's other pending or declined service applications.
  $base=DB::table('earner_accounts as a')->leftJoin('users as u','u.id','=','a.user_id');
  if(!empty($v['user_id']))$base->where('a.user_id',$v['user_id']);
  if($search!=='')$base->where(function($q)use($search){$q->where('u.fullname','like','%'.$search.'%')->orWhere('u.username','like','%'.$search.'%');if(ctype_digit($search))$q->orWhere('a.user_id',(int)$search);});
  $match=function($query,string $status)use($category,$hasServices){
   if(!$hasServices){if($category)$query->whereRaw('1=0');elseif($status!=='all')$query->where('a.status',$status);return;}
   $query->where(function($q)use($status,$category){
    $q->whereExists(function($s)use($status,$category){$s->selectRaw('1')->from('earner_services as es')->whereColumn('es.user_id','a.user_id');if($status!=='all')$s->where('es.status',$status);if($category)$s->where('es.category',$category);});
    if(!$category)$q->orWhere(function($legacy)use($status){$legacy->whereNotExists(fn($s)=>$s->selectRaw('1')->from('earner_services as es')->whereColumn('es.user_id','a.user_id'));if($status!=='all')$legacy->where('a.status',$status);});
   });
  };
  $counts=collect();foreach(['pending','approved','rejected','suspended','all'] as $status){$q=clone $base;$match($q,$status);$counts[$status]=$q->count();}
  $accounts=clone $base;$match($accounts,$filter);
  $page=$accounts->select('a.*','u.fullname','u.username','u.is_block','u.is_verified','u.qa_coin_mode')->orderByDesc('a.updated_at')->orderByDesc('a.user_id')->paginate(20,['*'],'accounts_page')->withQueryString();
  $services=collect();if($hasServices){$q=DB::table('earner_services')->whereIn('user_id',$page->pluck('user_id'));if($filter!=='all')$q->where('status',$filter);if($category)$q->where('category',$category);$services=$q->orderByDesc('updated_at')->get()->groupBy('user_id');}
  return view('earnings',[
   'accountFilter'=>$filter,'accountCounts'=>$counts,'accountTotal'=>$counts['all'],'applicationSearch'=>$search,
   'legacyLiveCount'=>Schema::hasTable('live_application')?DB::table('live_application')->count():0,
   'approvalRules'=>EarnerApprovals::installed()?DB::table('earner_approval_rules')->get()->keyBy('category'):collect(),'serviceCategories'=>EarnerAccess::CATEGORIES,'categoryFilter'=>$category,'services'=>$services,
   'policy'=>DB::table('earning_policy')->where('id',1)->first(),
   'giftSales'=>DB::table('gift_cash_earnings')->orderByDesc('id')->limit(200)->get(),'accounts'=>$page,
   'sales'=>DB::table('creator_sales')->orderByDesc('id')->limit(200)->get(),
   'withdrawals'=>DB::table('earning_withdrawals')->orderByDesc('created_at')->limit(200)->get()
  ]);
 }
 public function account(Request $r){
  $v=$r->validate(['user_id'=>'required|integer|exists:users,id','service_id'=>'nullable|integer|exists:earner_services,id','status'=>'required|in:approved,suspended,rejected','note'=>'required|string|max:500']);
  if(EarnerApprovals::installed()){
   $changed=EarnerApprovals::manual($v);
   return back()->with('success',$changed?'Service decision saved. The user has an Earn update.':'This service already has that decision. No duplicate notification was sent.');
  }
  DB::transaction(function()use($v){
   $user=DB::table('users')->where('id',$v['user_id'])->lockForUpdate()->first();
   $account=DB::table('earner_accounts')->where('user_id',$v['user_id'])->lockForUpdate()->first();
   if(!$account)abort(409,'This user has not submitted an earning application.');
   if($v['status']==='approved'&&($user->is_block||$user->qa_coin_mode))
    throw \Illuminate\Validation\ValidationException::withMessages(['status'=>'Blocked and test-coin accounts cannot be approved for cash earnings.']);
   if(Schema::hasTable('earner_services')){
    $service=DB::table('earner_services')->where('user_id',$v['user_id']);
    if(!empty($v['service_id']))$service->where('id',$v['service_id']);
    elseif((clone $service)->count()>1)throw \Illuminate\Validation\ValidationException::withMessages(['service_id'=>'Review each requested service category separately.']);
    $selected=$service->lockForUpdate()->first();
    if(!empty($v['service_id'])&&!$selected)abort(404);
    if($selected){
     DB::table('earner_services')->where('id',$selected->id)->update(['status'=>$v['status'],'review_note'=>$v['note'],'reviewed_at'=>now(),'updated_at'=>now()]);
     if($selected->category==='live_host')DB::table('users')->where('id',$v['user_id'])->update(['can_go_live'=>$v['status']==='approved'?2:0]);
     if($v['status']!=='approved'){
      $placeCategory=['airstay'=>'stay','date_venues'=>'date','spa'=>'spa'][$selected->category]??null;
      if($placeCategory)DB::table('place_listings')->where('owner_id',$v['user_id'])->where('category',$placeCategory)->update(['published'=>false,'updated_at'=>now()]);
      if($selected->category==='creator' && Schema::hasTable('premium_content'))DB::table('premium_content')->where('creator_id',$v['user_id'])->update(['published'=>false,'updated_at'=>now()]);
      $eventCategory=['events'=>'event','parties'=>'party','live_host'=>'live'][$selected->category]??null;
      if($eventCategory)DB::table('experiences')->where('owner_id',$v['user_id'])->where('category',$eventCategory)->update(['published'=>false,'updated_at'=>now()]);
     }
    }
    $global=DB::table('earner_services')->where('user_id',$v['user_id'])->where('status','approved')->exists()?'approved':(DB::table('earner_services')->where('user_id',$v['user_id'])->where('status','pending')->exists()?'pending':'suspended');
   }else $global=$v['status']==='rejected'?'suspended':$v['status'];
   DB::table('earner_accounts')->where('user_id',$v['user_id'])->update(['status'=>$global,'review_note'=>$v['note'],'updated_at'=>now()]);
   if(!empty($selected))Earnings::notify($v['user_id'],EarnerAccess::CATEGORIES[$selected->category].': '.$v['status'].'. '.$v['note']);
   if($account->status!==$v['status'])Earnings::notify($v['user_id'],'Your earning account is '.$v['status'].'. '.$v['note']);
  });
  return back()->with('success','Earning application reviewed. Approval does not release earnings or send money.');
 }
 public function approvalRules(Request $r){
  $v=$r->validate(['rules'=>'required|array|size:8','rules.*.enabled'=>'required|boolean','rules.*.delay_minutes'=>'required|integer|min:0|max:43200']);
  EarnerApprovals::saveRules($v['rules']);
  return back()->with('success','Approval settings saved. New applications use the selected waiting times.');
 }
 public function policy(Request $r){$v=$r->validate(['gift_creator_bps'=>'required|integer|min:0|max:10000','content_creator_bps'=>'required|integer|min:0|max:10000','host_creator_bps'=>'nullable|integer|min:0|max:10000','withdrawals_enabled'=>'required|boolean']);DB::table('earning_policy')->where('id',1)->update($v+['updated_at'=>now()]);return back()->with('success','Payout policy saved. Shares use basis points: 10000 = 100%.');}
 public function release(Request $r){$v=$r->validate(['sale_id'=>'required|integer','kind'=>'required|in:gift,content']);return DB::transaction(function()use($v){$table=$v['kind']==='gift'?'gift_cash_earnings':'creator_sales';$s=DB::table($table)->where('id',$v['sale_id'])->lockForUpdate()->first();if(!$s||$s->status!=='pending_payout'||\Carbon\Carbon::parse($s->created_at,'UTC')->gt(now()->subDays(7)))abort(409,'Sale requires a seven-day hold.');$policy=DB::table('earning_policy')->where('id',1)->first();if(Schema::hasTable('earner_services') && !($v['kind']==='gift'?EarnerAccess::giftApproved($s->creator_id):EarnerAccess::approved($s->creator_id,$s->service_category??'creator')))abort(409,'This earning category is not approved.');$host=$v['kind']==='content' && in_array($s->source_kind??'content',['ticket','reservation']);if($host && (!$s->service_ends_at || \Carbon\Carbon::parse($s->service_ends_at,'UTC')->isFuture()))abort(409,'Release host earnings only after the service or event has ended.');$bps=$v['kind']==='gift'?($s->creator_bps??$policy->gift_creator_bps):($host?($s->creator_bps??$policy->host_creator_bps):$policy->content_creator_bps);if($bps===null)abort(409,'Configure creator revenue share first.');$source=$v['kind']==='gift'?$s->source_order:$s->order_id;if(!\App\Services\FundedCoins::sourceSafe($source)||DB::table('users')->where('id',$s->creator_id)->where(function($q){$q->where('qa_coin_mode',true)->orWhere('is_block',1);})->exists())abort(409,'Source funding or creator requires reconciliation.');DB::table($table)->where('id',$s->id)->update(['status'=>'available','net_minor'=>intdiv($s->gross_minor*$bps,10000),'creator_bps'=>$bps,'updated_at'=>now()]);return back()->with('success','Earnings released with the saved revenue share.');});}
 public function review(Request $r){$v=$r->validate(['id'=>'required|uuid','action'=>'required|in:approve,reject,paid','note'=>'required|string|max:500','payment_reference'=>'nullable|string|min:5|max:120']);return DB::transaction(function()use($v){$w=DB::table('earning_withdrawals')->where('id',$v['id'])->lockForUpdate()->first();if(!$w)abort(404);$next=['approve'=>'approved','reject'=>'rejected','paid'=>'paid'][$v['action']];if($w->status===$next)return back()->with('success','Already processed.');if(!in_array($w->status,['requested','approved'],true)||($next==='paid'&&$w->status!=='approved'))abort(409,'Invalid withdrawal transition.');if($next!=='rejected'&&(DB::table('users')->where('id',$w->user_id)->where(function($q){$q->where('is_block',1)->orWhere('qa_coin_mode',true);})->exists()||DB::table('earner_accounts')->where('user_id',$w->user_id)->value('status')!=='approved'))abort(409,'Earner is suspended or blocked.');if($next!=='rejected' && Schema::hasTable('earner_services')){foreach(DB::table('creator_sales')->where('withdrawal_id',$w->id)->get() as $sale)if(!EarnerAccess::approved($w->user_id,$sale->service_category??'creator'))abort(409,'An earning category in this withdrawal is suspended or unapproved.');if(DB::table('gift_cash_earnings')->where('withdrawal_id',$w->id)->exists()&&!EarnerAccess::giftApproved($w->user_id))abort(409,'Creator earning approval is required.');}$update=['status'=>$next,'review_note'=>$v['note'],'updated_at'=>now()];if($next==='paid'){if(!DB::table('earning_policy')->where('id',1)->value('withdrawals_enabled'))abort(409,'Payouts are paused.');foreach(DB::table('creator_sales')->where('withdrawal_id',$w->id)->get() as $sale)if(!\App\Services\FundedCoins::sourceSafe($sale->order_id))abort(409,'Sale funding requires reconciliation.');foreach(DB::table('gift_cash_earnings')->where('withdrawal_id',$w->id)->get() as $gift)if(!\App\Services\FundedCoins::sourceSafe($gift->source_order))abort(409,'Gift funding requires reconciliation.');if(DB::table('creator_sales')->where('withdrawal_id',$w->id)->whereIn('order_id',function($q){$q->select('id')->from('commerce_orders')->where('status','!=','settled')->orWhereIn('user_id',function($q){$q->select('user_id')->from('cash_wallets')->where('frozen',true);});})->exists())abort(409,'Funding requires reconciliation before payment.');if(empty($v['payment_reference']))abort(422,'External payment reference required.');$update['payment_reference']=$v['payment_reference'];$update['paid_at']=now();DB::table('creator_sales')->where('withdrawal_id',$w->id)->update(['status'=>'paid','updated_at'=>now()]);}if($next==='paid')DB::table('gift_cash_earnings')->where('withdrawal_id',$w->id)->update(['status'=>'paid','updated_at'=>now()]);if($next==='rejected')DB::table('gift_cash_earnings')->where('withdrawal_id',$w->id)->update(['status'=>'available','withdrawal_id'=>null,'updated_at'=>now()]);if($next==='rejected')DB::table('creator_sales')->where('withdrawal_id',$w->id)->update(['status'=>'available','withdrawal_id'=>null,'updated_at'=>now()]);DB::table('earning_withdrawals')->where('id',$w->id)->update($update);Earnings::event($w->id,$next,'admin:'.session('user_name'),$v['note']);Earnings::notify($w->user_id,'Your withdrawal is '.$next.'. '.$v['note']);return back()->with('success','Withdrawal '.$next.'. Approval does not send money.');});}
 public function destination(string $id){$w=DB::table('earning_withdrawals')->find($id);if(!$w)abort(404);return response(Crypt::decryptString($w->destination))->header('Content-Type','text/plain')->header('Cache-Control','no-store');}
}
