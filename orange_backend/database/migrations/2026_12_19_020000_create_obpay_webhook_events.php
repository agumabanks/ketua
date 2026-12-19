<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('obpay_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->char('digest', 64)->unique();
            $table->string('event', 32);
            $table->string('reference', 64)->nullable()->index();
            $table->string('state', 16);
            $table->string('reason', 48)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamps();
            $table->index(['state', 'next_attempt_at'], 'obpay_due');
        });
    }

    public function down(): void
    {
        if (DB::table('obpay_webhook_events')->exists()) {
            throw new RuntimeException('Preserve the ObPay delivery history. Pause new orders instead.');
        }
        Schema::drop('obpay_webhook_events');
    }
};
