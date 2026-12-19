<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  if(!Schema::hasColumn('users','discovery_banned'))Schema::table('users',fn(Blueprint $t)=>$t->boolean('discovery_banned')->default(false)->index());
  foreach(['live_rooms','experiences'] as $table)if(Schema::hasTable($table)){
   if(!Schema::hasColumn($table,'cover_path'))Schema::table($table,function(Blueprint $t){$t->string('cover_path',255)->nullable();$t->string('cover_status',16)->default('none');});
  }
  if(Schema::hasTable('experiences')&&!Schema::hasColumn('experiences','private'))Schema::table('experiences',fn(Blueprint $t)=>$t->boolean('private')->default(false));
  if(Schema::hasTable('live_rooms')&&!Schema::hasColumn('live_rooms','show_viewer_count'))Schema::table('live_rooms',function(Blueprint $t){$t->boolean('show_viewer_count')->default(true);$t->text('moderation_note')->nullable();});
  if(Schema::hasTable('live_room_members')&&!Schema::hasColumn('live_room_members','arrival_notified_at'))Schema::table('live_room_members',fn(Blueprint $t)=>$t->timestamp('arrival_notified_at')->nullable());
  if(!Schema::hasTable('experience_invites'))Schema::create('experience_invites',function(Blueprint $t){$t->unsignedBigInteger('experience_id');$t->unsignedBigInteger('user_id');$t->boolean('invited')->default(true);$t->timestamps();$t->primary(['experience_id','user_id']);});
  if(!Schema::hasTable('live_event_requests'))Schema::create('live_event_requests',function(Blueprint $t){$t->uuid('id')->primary();$t->unsignedBigInteger('sender_id')->index();$t->unsignedBigInteger('recipient_id')->index();$t->uuid('client_key');$t->string('topic',120);$t->string('note',240)->nullable();$t->string('status',20)->default('pending');$t->unsignedBigInteger('experience_id')->nullable();$t->timestamps();$t->unique(['sender_id','client_key']);});
  if(Schema::hasTable('messages')&&!Schema::hasColumn('messages','live_request_id'))Schema::table('messages',fn(Blueprint $t)=>$t->uuid('live_request_id')->nullable());
 }
 public function down():void {}
};
