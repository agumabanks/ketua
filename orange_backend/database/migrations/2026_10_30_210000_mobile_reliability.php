<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema, DB};

return new class extends Migration {
    public function up(): void {
        Schema::table('place_reservations', function (Blueprint $table) {
            $table->timestamp('payment_due_at')->nullable()->index();
        });
        // Existing unpaid confirmations receive a full grace period. Never
        // backdate a deadline or modify already paid reservations.
        DB::table('place_reservations')->where('status','confirmed')->where('payment_status','unpaid')
            ->update(['payment_due_at'=>now()->addDay()]);
        Schema::create('provider_submissions', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id');
            $table->uuid('request_key'); $table->string('payload_hash',64);
            $table->text('response'); $table->timestamps();
            $table->unique(['user_id','request_key']);
        });
    }
    public function down(): void {
        // Preserve submission receipts and payment deadlines for reconciliation.
    }
};
