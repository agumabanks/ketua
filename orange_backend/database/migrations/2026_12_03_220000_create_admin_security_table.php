<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('admin_security', function (Blueprint $table) {
            $table->unsignedBigInteger('admin_id')->primary();
            $table->text('secret');
            $table->text('recovery_hashes');
            $table->timestamp('confirmed_at');
            $table->unsignedBigInteger('last_counter')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_security');
    }
};
