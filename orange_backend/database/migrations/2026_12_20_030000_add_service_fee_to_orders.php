<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('commerce_orders', function(Blueprint $t){$t->unsignedBigInteger('subtotal_minor')->nullable()->after('amount_minor');$t->unsignedBigInteger('service_fee_minor')->nullable()->after('subtotal_minor');$t->unsignedSmallInteger('service_fee_bps')->nullable()->after('service_fee_minor');}); }
 public function down(): void { Schema::table('commerce_orders', fn(Blueprint $t)=>$t->dropColumn(['subtotal_minor','service_fee_minor','service_fee_bps'])); }
};
