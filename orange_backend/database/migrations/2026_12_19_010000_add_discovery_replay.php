<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('swipe_actions', function (Blueprint $t) {
            $t->index(['user_id', 'target_id', 'rewound', 'id'], 'discovery_history');
        });
        Schema::create('discovery_suppressions', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('target_id')->index();
            $t->timestamp('created_at');
            $t->primary(['user_id', 'target_id']);
        });
        // Each batch is the immutable receipt for a single authorized reset.
        Schema::create('discovery_batches', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('admin_id');
            $t->uuid('request_id');
            $t->unsignedBigInteger('revision');
            $t->string('reason', 48);
            $t->unsignedBigInteger('last_swipe_id');
            $t->unsignedInteger('eligible_count');
            $t->timestamp('created_at');
            $t->timestamp('expires_at');
            $t->unique(['user_id','request_id']);
            $t->unique(['user_id','revision']);
        });
        Schema::create('discovery_grants', function (Blueprint $t) {
            $t->unsignedBigInteger('batch_id');
            $t->unsignedBigInteger('target_id')->index();
            $t->unsignedBigInteger('pass_id');
            $t->primary(['batch_id','target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_grants');
        Schema::dropIfExists('discovery_batches');
        Schema::dropIfExists('discovery_suppressions');
        Schema::table('swipe_actions', fn(Blueprint $t) => $t->dropIndex('discovery_history'));
    }
};
