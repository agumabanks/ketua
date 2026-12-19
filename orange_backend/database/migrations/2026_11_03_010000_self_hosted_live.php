<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('live_rooms',function(Blueprint $t){$t->uuid('id')->primary();$t->unsignedBigInteger('host_id')->index();$t->string('title',120);$t->boolean('private')->default(false);$t->unsignedBigInteger('experience_id')->nullable()->unique();$t->string('status',16)->default('open')->index();$t->timestamp('ends_at')->index();$t->timestamp('host_seen_at')->nullable();$t->timestamps();});
  Schema::create('live_room_members',function(Blueprint $t){$t->uuid('room_id');$t->unsignedBigInteger('user_id');$t->boolean('invited')->default(true);$t->timestamps();$t->primary(['room_id','user_id']);});
 }
 public function down():void {Schema::dropIfExists('live_room_members');Schema::dropIfExists('live_rooms');}
};
