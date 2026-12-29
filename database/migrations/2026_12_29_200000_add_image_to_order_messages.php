<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_messages', function (Blueprint $table) {
            $table->string('image_path', 255)->nullable()->after('body');
            $table->string('image_source', 32)->nullable()->after('image_path');
        });
    }

    public function down(): void
    {
        Schema::table('order_messages', function (Blueprint $table) {
            $table->dropColumn(['image_path', 'image_source']);
        });
    }
};
