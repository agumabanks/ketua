<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  if(!Schema::hasColumn('live_rooms','comments_enabled'))Schema::table('live_rooms',fn(Blueprint $t)=>$t->boolean('comments_enabled')->default(true));
  foreach(['admitted_at','chat_muted','removed'] as $field)if(!Schema::hasColumn('live_room_members',$field))Schema::table('live_room_members',function(Blueprint $t)use($field){if($field==='admitted_at')$t->timestamp($field)->nullable();else $t->boolean($field)->default(false);});
  if(Schema::hasTable('gift_transactions')){
   if(!Schema::hasColumn('gift_transactions','quantity'))Schema::table('gift_transactions',fn(Blueprint $t)=>$t->unsignedInteger('quantity')->default(1));
   if(!Schema::hasColumn('gift_transactions','request_text'))Schema::table('gift_transactions',fn(Blueprint $t)=>$t->string('request_text',240)->nullable());
  }
  if(!Schema::hasTable('live_room_events'))Schema::create('live_room_events',function(Blueprint $t){
   $t->bigIncrements('id');$t->uuid('room_id')->index();$t->unsignedBigInteger('user_id');$t->string('type',24);$t->string('body',240)->nullable();$t->unsignedBigInteger('gift_transaction_id')->nullable()->unique();$t->string('request_state',16)->nullable();$t->json('payload')->nullable();$t->timestamp('deleted_at')->nullable();$t->timestamps();$t->index(['room_id','id']);
  });
 }
 public function down():void {Schema::dropIfExists('live_room_events');}
};
