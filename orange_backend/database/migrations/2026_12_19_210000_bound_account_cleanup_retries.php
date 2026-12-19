<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('account_cleanup_tasks', function (Blueprint $table) {
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('review_at')->nullable();
            $table->string('failure_code', 48)->nullable();
            $table->index(['completed_at', 'review_at', 'next_attempt_at'], 'cleanup_due');
        });

        // Prior runaway tasks require case review before any further provider call.
        DB::table('account_cleanup_tasks')->whereNull('completed_at')->where('attempts', '>=', 8)
            ->update(['review_at' => now(), 'failure_code' => 'legacy_attempt_limit']);
    }

    public function down(): void
    {
        Schema::table('account_cleanup_tasks', function (Blueprint $table) {
            $table->dropIndex('cleanup_due');
            $table->dropColumn(['next_attempt_at', 'review_at', 'failure_code']);
        });
    }
};
