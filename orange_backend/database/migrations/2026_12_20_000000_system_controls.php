<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if (!Schema::hasTable('system_controls')) Schema::create('system_controls', function(Blueprint $table) {
   $table->string('control_key',80)->primary(); $table->text('control_value')->nullable(); $table->string('value_type',16)->default('string');
   $table->string('description',255)->nullable(); $table->unsignedBigInteger('updated_by')->nullable(); $table->timestamps(); $table->index('updated_at');
  });
  foreach ([
   ['maintenance_mode','false','boolean','Show a maintenance response to new API activity.'],
   ['read_only_mode','false','boolean','Prevent new writes that create user or payment activity.'],
   ['new_registrations_enabled','true','boolean','Allow new accounts to be created.'],
   ['new_topups_enabled','true','boolean','Allow new wallet top-ups to be initiated.'],
   ['discovery_replay_enabled','false','boolean','Allow approved administrators to grant discovery replays.'],
   ['support_banner','','string','Optional support message shown to clients.'],
  ] as [$key,$value,$type,$description]) DB::table('system_controls')->insertOrIgnore(['control_key'=>$key,'control_value'=>$value,'value_type'=>$type,'description'=>$description,'created_at'=>now(),'updated_at'=>now()]);
 }
 public function down(): void { Schema::dropIfExists('system_controls'); }
};
