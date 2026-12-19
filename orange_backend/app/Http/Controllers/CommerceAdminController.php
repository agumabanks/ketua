<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;use Illuminate\Support\Facades\DB;use Illuminate\Support\Facades\Storage;use App\Services\PremiumAccess;
class CommerceAdminController extends Controller {
 public function index(){return view('premiumCommerce',['rules'=>DB::table('premium_rules')->get(),'packs'=>DB::table('super_like_packs')->get(),'ads'=>DB::table('admin_ads')->orderByDesc('id')->get(),'content'=>DB::table('premium_content')->orderByDesc('id')->get(),'currencies'=>DB::table('currencies')->where('enabled',true)->get()]);}
 public function rules(Request $r){$v=$r->validate(['plan_code'=>'required|in:free,gold,pro','session_likes'=>'nullable|integer|min:1|max:10000','daily_rewinds'=>'nullable|integer|min:0|max:10000','weekly_stars'=>'required|integer|min:0|max:1000','hide_ads'=>'required|boolean','passport'=>'required|boolean']);if($v['plan_code']==='free' && ($v['session_likes']===null||(int)$v['daily_rewinds']!==0||$v['hide_ads']||$v['passport']))throw \Illuminate\Validation\ValidationException::withMessages(['plan_code'=>'Free requires a like limit, zero rewinds and no premium privacy.']);$code=$v['plan_code'];unset($v['plan_code']);DB::table('premium_rules')->where('plan_code',$code)->update($v);return back()->with('success','Allowances saved.');}
 public function pack(Request $r){$v=$r->validate(['id'=>'nullable|integer|exists:super_like_packs,id','name'=>'required|string|max:80','quantity'=>'required|integer|min:1|max:10000','reward_type'=>'required|in:star,coins','currency_code'=>'required|exists:currencies,code','amount_minor'=>'required|integer|min:1|max:1000000000','enabled'=>'required|boolean']);$id=$v['id']??null;unset($v['id']);$v['updated_at']=now();if($id)DB::table('super_like_packs')->where('id',$id)->update($v);else DB::table('super_like_packs')->insert($v+['created_at'=>now()]);return back()->with('success','Super Like pack saved.');}
 public function ad(Request $r){$v=$r->validate(['id'=>'nullable|integer|exists:admin_ads,id','title'=>'required|string|max:120','description'=>'required|string|max:2000','image_url'=>'required|url:https|max:500','target_url'=>'required|url:https|max:500','placement'=>'required|in:swipe,feed,both','starts_at'=>'required|date','ends_at'=>'required|date|after:starts_at','enabled'=>'required|boolean']);$id=$v['id']??null;unset($v['id']);$v['starts_at']=\Carbon\Carbon::parse($v['starts_at'])->utc();$v['ends_at']=\Carbon\Carbon::parse($v['ends_at'])->utc();$v['updated_at']=now();if($id)DB::table('admin_ads')->where('id',$id)->update($v);else DB::table('admin_ads')->insert($v+['created_at'=>now()]);return back()->with('success','Sponsored card saved.');}
 public function contentSave(Request $r){$v=$r->validate(['id'=>'nullable|integer|exists:premium_content,id','creator_id'=>'required|integer|exists:users,id','title'=>'required|string|max:120','description'=>'required|string|max:5000','currency_code'=>'required|exists:currencies,code','amount_minor'=>'required|integer|min:1|max:1000000000','published'=>'required|boolean','media'=>'nullable|file|mimetypes:image/jpeg,image/png,image/webp,video/mp4|max:25600']);$id=$v['id']??null;if($v['published'])\App\Services\EarnerAccess::require($v['creator_id'],'creator');if($id && DB::table('content_unlocks')->where('content_id',$id)->exists() && DB::table('premium_content')->where('id',$id)->value('creator_id') != $v['creator_id'])throw \Illuminate\Validation\ValidationException::withMessages(['creator_id'=>'Purchased content must retain its creator.']);unset($v['id']);$file=$r->file('media');unset($v['media']);if(!$id&&!$file)throw \Illuminate\Validation\ValidationException::withMessages(['media'=>'Media required']);if($file){$v['media_path']=$file->store('premium-content','local');$v['mime']=$file->getMimeType();}$v['updated_at']=now();try{if($id)DB::table('premium_content')->where('id',$id)->update($v);else DB::table('premium_content')->insert($v+['created_at'=>now()]);}catch(\Throwable $e){if(isset($v['media_path']))Storage::disk('local')->delete($v['media_path']);throw $e;}return back()->with('success','Private paid content saved.');}
 public function previewContent(int $id) {
  $item=DB::table('premium_content')->find($id);abort_unless($item,404);
  $path=Storage::disk('local')->path($item->media_path);abort_unless(is_file($path),404);
  $response=response()->file($path,['Content-Type'=>$item->mime,'X-Content-Type-Options'=>'nosniff']);
  $response->setPrivate();$response->headers->addCacheControlDirective('no-store');$response->headers->set('Cross-Origin-Resource-Policy','same-origin');$response->headers->set('Referrer-Policy','no-referrer');return $response;
 }
 public function reviewContent(Request $r) {
  $v=$r->validate(['id'=>'required|integer|exists:premium_content,id','published'=>'required|boolean']);
  return DB::transaction(function()use($v){
   $item=DB::table('premium_content')->where('id',$v['id'])->lockForUpdate()->first();abort_unless($item,404);
   if($v['published'])\App\Services\EarnerAccess::require($item->creator_id,'creator');
   DB::table('premium_content')->where('id',$item->id)->update(['published'=>$v['published'],'updated_at'=>now()]);
   return back()->with('success',$v['published']?'Reviewed content published in Creator exclusives.':'Content removed from publication.');
  });
 }
 public function ads(Request $r){$v=$r->validate(['placement'=>'required|in:swipe,feed']);if(PremiumAccess::hidesAds(auth('app_users')->user()?->id))return response()->json(['status'=>true,'data'=>[]]);return response()->json(['status'=>true,'data'=>DB::table('admin_ads')->where('enabled',true)->whereIn('placement',[$v['placement'],'both'])->where('starts_at','<=',now())->where('ends_at','>',now())->orderByDesc('id')->limit(20)->get(['id','title','description','image_url','target_url'])]);}
 public function content(){
  $viewer=auth('app_users')->user();
  $rows=DB::table('premium_content')->where('published',true)
   ->whereIn('creator_id',\App\Services\ProfileVisibility::query($viewer)->select('users.id'))
   ->orderByDesc('id')->limit(100)->get(['id','creator_id','title','description','currency_code','amount_minor','mime']);
  foreach($rows as $p)$p->unlocked=\App\Services\PaidContentAccess::allows($p,$viewer);
  return response()->json(['status'=>true,'data'=>$rows])->header('Cache-Control','private, no-store');
 }
 public function contentAccess(int $id){
  $p=DB::table('premium_content')->where('id',$id)->where('published',true)->first();abort_unless($p,404);
  $viewer=auth('app_users')->user();abort_unless(\App\Services\PaidContentAccess::allows($p,$viewer),403);
  return response()->json(['status'=>true,'access_mark'=>\App\Services\PaidContentAccess::mark($p,$viewer)])->header('Cache-Control','private, no-store')->header('X-Content-Type-Options','nosniff');
 }
 public function media(int $id){
  $p=DB::table('premium_content')->where('id',$id)->where('published',true)->first();if(!$p)abort(404);
  abort_unless(\App\Services\PaidContentAccess::allows($p,auth('app_users')->user()),403);
  $path=Storage::disk('local')->path($p->media_path);if(!is_file($path))abort(404);
  $response=response()->file($path,['Content-Type'=>$p->mime,'X-Content-Type-Options'=>'nosniff']);
  $response->setPrivate();$response->headers->addCacheControlDirective('no-store');$response->headers->set('Cross-Origin-Resource-Policy','same-origin');$response->headers->set('Referrer-Policy','no-referrer');return $response;
 }
}
