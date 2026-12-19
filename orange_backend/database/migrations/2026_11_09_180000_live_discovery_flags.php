<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void { if(!Schema::hasColumn('live_rooms','unlisted'))Schema::table('live_rooms',fn(Blueprint $t)=>$t->boolean('unlisted')->default(false)->index()); }
 public function down():void {if(Schema::hasColumn('live_rooms','unlisted'))Schema::table('live_rooms',fn(Blueprint $t)=>$t->dropColumn('unlisted'));}
};
