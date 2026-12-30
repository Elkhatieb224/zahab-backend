<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('driver_deductions', function (Blueprint $table) {
            $table->foreignId('order_id')
                ->nullable()
                ->after('captain_user_id')
                ->constrained('orders')
                ->cascadeOnUpdate()
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('driver_deductions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
        });
    }
};
