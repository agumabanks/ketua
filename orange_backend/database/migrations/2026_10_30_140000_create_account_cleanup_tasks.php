<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('account_cleanup_tasks', function (Blueprint $t) {
            $t->uuid('id')->primary(); $t->unsignedBigInteger('user_id')->unique();
            $t->json('files'); $t->unsignedInteger('attempts')->default(0);
            $t->timestamp('completed_at')->nullable(); $t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('account_cleanup_tasks'); }
};
