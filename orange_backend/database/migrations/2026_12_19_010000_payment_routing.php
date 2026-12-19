<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('commerce_orders', function (Blueprint $t) {
            $t->string('payment_provider', 16)->nullable();
            $t->string('provider_reference', 64)->nullable();
            $t->string('provider_merchant', 128)->nullable();
            $t->string('phone_last4', 4)->nullable();
            $t->string('submission_state', 24)->nullable();
            $t->timestamp('next_check_at')->nullable();
            $t->unsignedInteger('check_attempts')->default(0);
            $t->unsignedBigInteger('provider_fee_minor')->nullable();
            $t->string('payment_review', 32)->nullable();
            $t->unique(['payment_provider', 'provider_reference'], 'orders_provider_ref');
            $t->index(['kind', 'status', 'next_check_at'], 'orders_due');
        });

        // Never initiate from a legacy row. Only a trusted checkout link + tracking ID
        // identifies a historical provider. Hold ambiguous or stale cases for finance.
        DB::table('commerce_orders')->where('kind', 'topup')->chunkById(100, function ($rows) {
            foreach ($rows as $order) {
                $known = $order->tracking_id && \App\Services\KetuaPesapal::trustedUrl($order->checkout_url ?? '');
                $stale = !$order->created_at || $order->created_at < now()->subDays(30)->toDateTimeString();
                DB::table('commerce_orders')->where('id', $order->id)->update([
                    'payment_provider' => $known ? 'pesapal' : null,
                    'provider_reference' => $known ? $order->id : null,
                    'submission_state' => 'legacy',
                    'payment_review' => !$known ? 'provider_unknown' : ($stale && $order->status === 'pending' ? 'historic_pending' : null),
                ]);
            }
        });

        if (Schema::hasTable('users')) {
            DB::table('commerce_orders')->where('kind','topup')->where('status','pending')
                ->whereNotExists(fn($q) => $q->selectRaw('1')->from('users')->whereColumn('users.id', 'commerce_orders.user_id'))
                ->update(['payment_review'=>'deleted_account']);
        }

        Schema::create('payment_routing', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->string('provider', 16);
            $t->unsignedInteger('version');
            $t->timestamp('updated_at')->nullable();
        });
        DB::table('payment_routing')->insert(['id'=>1, 'provider'=>'pesapal', 'version'=>1, 'updated_at'=>now()]);
        Schema::create('payment_route_changes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin_id');
            $t->string('previous_provider', 16);
            $t->string('provider', 16);
            $t->unsignedInteger('version')->unique();
            $t->string('reason', 255);
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('commerce_orders')->where('payment_provider', 'obpay')->exists()
            || DB::table('payment_route_changes')->exists()) {
            throw new RuntimeException('Preserve provider and audit records. Pause new orders instead.');
        }
        Schema::drop('payment_route_changes');
        Schema::drop('payment_routing');
        Schema::table('commerce_orders', function (Blueprint $t) {
            $t->dropUnique('orders_provider_ref');
            $t->dropIndex('orders_due');
            $t->dropColumn(['payment_provider','provider_reference','provider_merchant','phone_last4','submission_state','next_check_at','check_attempts','provider_fee_minor','payment_review']);
        });
    }
};
