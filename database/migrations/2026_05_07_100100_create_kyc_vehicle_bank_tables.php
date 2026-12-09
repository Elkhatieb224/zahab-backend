<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('vehicle_class', 16);
            $table->string('plate', 32);
            $table->string('details', 255)->nullable();
            $table->string('status', 32)->default('pending');
            $table->boolean('is_current')->default(true);
            $table->timestamps(3);

            $table->index(['captain_user_id', 'is_current']);
        });

        Schema::create('kyc_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('doc_type', 32);
            $table->string('storage_key', 255);
            $table->string('original_name', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('status', 32)->default('pending');
            $table->string('review_note', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('reviewed_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['captain_user_id', 'doc_type', 'status']);
        });

        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('iban', 34);
            $table->string('bank_name', 80)->nullable();
            $table->string('status', 32)->default('pending_review');
            $table->foreignId('verified_by')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('verified_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['captain_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_accounts');
        Schema::dropIfExists('kyc_documents');
        Schema::dropIfExists('vehicles');
    }
};
