<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin activity audit log: one row per administrative action performed from
 * the admin panel (block/unblock/delete user, settings update, password
 * change, deletion-request decisions, gift CRUD). Records the session admin
 * identity, the action key, an optional target, a human readable description
 * and the originating IP.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('admin_activity_logs')) {
            Schema::create('admin_activity_logs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('admin_user')->nullable();
                $table->string('action');
                $table->string('target_type')->nullable();
                $table->string('target_id')->nullable();
                $table->text('description')->nullable();
                $table->string('ip_address', 64)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index('created_at');
                $table->index('action');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_activity_logs');
    }
};
