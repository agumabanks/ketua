<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
 public function up():void {
  if(!Schema::hasTable('live_rooms'))return;
  // Never invent a price or convert a formerly private room into a free public one.
  DB::table('live_rooms')->where('private',true)->where('status','open')
   ->where(function($q){$q->whereNull('experience_id')->orWhereNotIn('experience_id',fn($e)=>$e->select('id')->from('experiences')->where('amount_minor','>',0));})
   ->update(['status'=>'needs_price','host_seen_at'=>null,'updated_at'=>now()]);
 }
 public function down():void {}
};
