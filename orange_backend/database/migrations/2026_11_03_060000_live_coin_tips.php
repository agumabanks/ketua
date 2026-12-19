<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
 public function up():void {
  if(!Schema::hasTable('gifts'))return;
  if(!Schema::hasColumn('gifts','is_tip'))Schema::table('gifts',fn(Blueprint $t)=>$t->boolean('is_tip')->default(false));
  if(!DB::table('gifts')->where('is_tip',true)->exists())DB::table('gifts')->insert(['title'=>'Coin tip','name'=>'Coin tip','price'=>1,'is_tip'=>true]);
 }
 public function down():void {}
};
