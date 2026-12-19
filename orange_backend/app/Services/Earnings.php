<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
class Earnings {
 public static function pending(int $id,string $currency):int {
  if(DB::table('users')->where('id',$id)->where(fn($q)=>$q->where('qa_coin_mode',true)->orWhere('is_block',1))->exists())return 0;
  $total=0;
  foreach(['creator_sales'=>'order_id','gift_cash_earnings'=>'source_order'] as $table=>$source){
   $kinds=$table==='creator_sales'?['content','reservation','ticket']:['pack'];
   $total+=(int)DB::table($table)->where('creator_id',$id)->where('currency_code',$currency)->where('status','pending_payout')
    ->whereIn($source,function($q)use($kinds){
     $q->select('id')->from('commerce_orders')->where('status','settled')->whereIn('kind',$kinds)
      ->where(fn($s)=>$s->whereNull('snapshot->cash_eligible')->orWhere('snapshot->cash_eligible',true))
      ->whereIn('user_id',fn($u)=>$u->select('id')->from('users')->where('is_block',0)->where('qa_coin_mode',false))
      ->whereNotIn('user_id',fn($w)=>$w->select('user_id')->from('cash_wallets')->where('frozen',true));
    })->sum('gross_minor');
  }
  return $total;
 }
 // Cash sales must be settled, seven days old, and explicitly released by admin.
 // Only settled content and once-consumed funded gifts qualify; reservation quotes never do.
 public static function eligible(int $id,string $currency) {
  return DB::table('creator_sales')->when(Schema::hasTable('earner_services') && Schema::hasColumn('creator_sales','service_category'),fn($q)=>$q->whereExists(fn($s)=>$s->selectRaw('1')->from('earner_services')->whereColumn('earner_services.user_id','creator_sales.creator_id')->whereColumn('earner_services.category','creator_sales.service_category')->where('earner_services.status','approved')))->where('creator_id',$id)->where('currency_code',$currency)->where('status','available')->whereNull('withdrawal_id')->where('created_at','<=',now()->subDays(7))->whereIn('order_id',function($q){$q->select('id')->from('commerce_orders')->where('status','settled')->whereIn('user_id',function($q){$q->select('id')->from('users')->where('is_block',0)->where('qa_coin_mode',false);})->whereIn('kind',['content','reservation','ticket'])->whereNotIn('user_id',function($q){$q->select('user_id')->from('cash_wallets')->where('frozen',true);})->whereNotIn('user_id',function($q){$q->select('id')->from('users')->where('qa_coin_mode',true)->orWhere('is_block',1);});});
 }
 public static function gifts(int $id,string $currency){return DB::table('gift_cash_earnings')->when(Schema::hasTable('earner_services'),fn($q)=>$q->whereIn('creator_id',fn($s)=>$s->select('user_id')->from('earner_services')->whereIn('category',['creator','live_host'])->where('status','approved')))->where('creator_id',$id)->where('currency_code',$currency)->where('status','available')->whereNull('withdrawal_id')->where('created_at','<=',now()->subDays(7))->whereIn('source_order',function($q){$q->select('id')->from('commerce_orders')->where('status','settled')->whereIn('user_id',function($q){$q->select('id')->from('users')->where('is_block',0)->where('qa_coin_mode',false);})->where('kind','pack')->whereNotIn('user_id',function($q){$q->select('user_id')->from('cash_wallets')->where('frozen',true);})->whereNotIn('user_id',function($q){$q->select('id')->from('users')->where('qa_coin_mode',true)->orWhere('is_block',1);});});}
 public static function notify(int $userId,string $message):void {UserAlerts::send($userId,'KETUA earnings',$message);}
 public static function event(string $id,string $action,string $actor,?string $note=null):void {DB::table('withdrawal_events')->insert(['withdrawal_id'=>$id,'action'=>$action,'actor'=>$actor,'note'=>$note,'created_at'=>now()]);}
}
