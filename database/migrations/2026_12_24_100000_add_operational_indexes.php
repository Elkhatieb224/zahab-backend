<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['status', 'service_type', 'id'], 'orders_status_service_id_idx');
        });

        Schema::table('assignments', function (Blueprint $table) {
            $table->index(['captain_user_id', 'status'], 'assignments_captain_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_status_service_id_idx');
        });

        Schema::table('assignments', function (Blueprint $table) {
            $table->dropIndex('assignments_captain_status_idx');
        });
    }
};
