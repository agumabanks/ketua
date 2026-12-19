<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  if(DB::table('super_like_packs')->where('reward_type','coins')->where('qa_only',false)->where('enabled',true)->exists())return;
  foreach([100,500,1000] as $coins)DB::table('super_like_packs')->insert(['name'=>$coins.' gift coins','quantity'=>$coins,'reward_type'=>'coins','currency_code'=>'UGX','amount_minor'=>$coins*10,'enabled'=>true,'qa_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
 }
 public function down():void { /* Catalog purchases may reference these rows. Preserve history. */ }
};
