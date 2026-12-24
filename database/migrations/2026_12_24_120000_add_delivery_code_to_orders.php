<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('delivery_code_hash', 255)->nullable()->after('completed_at');
            $table->text('delivery_code_cipher')->nullable()->after('delivery_code_hash');
            $table->timestamp('delivery_code_expires_at', 3)->nullable()->after('delivery_code_cipher');
            $table->unsignedTinyInteger('delivery_code_attempts')->default(0)->after('delivery_code_expires_at');
            $table->timestamp('delivery_code_used_at', 3)->nullable()->after('delivery_code_attempts');
            $table->timestamp('delivery_code_verified_at', 3)->nullable()->after('delivery_code_used_at');
            $table->string('delivery_verification_result', 32)->nullable()->after('delivery_code_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'delivery_code_hash',
                'delivery_code_cipher',
                'delivery_code_expires_at',
                'delivery_code_attempts',
                'delivery_code_used_at',
                'delivery_code_verified_at',
                'delivery_verification_result',
            ]);
        });
    }
};
