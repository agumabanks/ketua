<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
 public function up():void {
  Schema::table('users',fn(Blueprint $t)=>$t->boolean('ghost_mode')->default(true));
  // Legacy public-map consent cannot authorise the new mutual sharing feature.
  DB::table('users')->update(['show_on_map'=>0]);
  Schema::table('conversations',function(Blueprint $t){
   $t->unsignedInteger('disappear_request_a')->default(0);
   $t->unsignedInteger('disappear_request_b')->default(0);
   $t->unsignedInteger('disappear_after_seconds')->default(0);
  });
  Schema::table('messages',function(Blueprint $t){
   $t->unsignedInteger('disappear_after_seconds')->nullable();
   $t->timestamp('expires_at')->nullable()->index();
   $t->boolean('view_once')->default(false);
   $t->timestamp('viewed_at')->nullable();
   $t->string('view_session_hash',64)->nullable();
   $t->timestamp('view_session_expires_at')->nullable();
   $t->timestamp('privacy_purged_at')->nullable();
   $t->string('privacy_event',30)->nullable();
  });
  Schema::create('location_shares',function(Blueprint $t){
   $t->unsignedBigInteger('owner_id');$t->unsignedBigInteger('viewer_id');
   $t->string('connection_token',64);$t->timestamps();
   $t->primary(['owner_id','viewer_id']);$t->index('viewer_id');
  });
  Schema::create('private_locations',function(Blueprint $t){
   $t->unsignedBigInteger('user_id')->primary();
   $t->decimal('latitude',5,2);$t->decimal('longitude',6,2);$t->timestamp('updated_at');
  });
 }
 public function down():void {
  Schema::dropIfExists('private_locations');Schema::dropIfExists('location_shares');
  Schema::table('messages',fn(Blueprint $t)=>$t->dropColumn(['disappear_after_seconds','expires_at','view_once','viewed_at','view_session_hash','view_session_expires_at','privacy_purged_at','privacy_event']));
  Schema::table('conversations',fn(Blueprint $t)=>$t->dropColumn(['disappear_request_a','disappear_request_b','disappear_after_seconds']));
  Schema::table('users',fn(Blueprint $t)=>$t->dropColumn('ghost_mode'));
 }
};
