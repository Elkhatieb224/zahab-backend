<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_messages', function (Blueprint $table) {
            $table->string('audio_path', 255)->nullable()->after('image_source');
            $table->unsignedInteger('audio_duration_ms')->nullable()->after('audio_path');
        });
    }

    public function down(): void
    {
        Schema::table('order_messages', function (Blueprint $table) {
            $table->dropColumn(['audio_path', 'audio_duration_ms']);
        });
    }
};
