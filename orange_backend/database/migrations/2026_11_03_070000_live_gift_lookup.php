<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('gift_transactions',fn(Blueprint $t)=>$t->index('context','gift_live_context_index'));}
 public function down():void {Schema::table('gift_transactions',fn(Blueprint $t)=>$t->dropIndex('gift_live_context_index'));}
};
