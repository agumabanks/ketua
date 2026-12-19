<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('users', function(Blueprint $t) { $t->string('firebase_uid',128)->nullable(); $t->timestamp('phone_verified_at')->nullable(); });
        Schema::table('account_cleanup_tasks', fn(Blueprint $t)=>$t->string('firebase_uid',128)->nullable());
    }
    public function down(): void {
        Schema::table('account_cleanup_tasks', fn(Blueprint $t)=>$t->dropColumn('firebase_uid'));
        Schema::table('users', fn(Blueprint $t)=>$t->dropColumn(['firebase_uid','phone_verified_at']));
    }
};
