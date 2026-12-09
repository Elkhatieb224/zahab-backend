<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_users', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190)->unique();
            $table->string('password_hash');
            $table->string('display_name', 120);
            $table->string('status', 32)->default('invited');
            $table->binary('mfa_secret')->nullable();
            $table->unsignedInteger('token_version')->default(0);
            $table->unsignedTinyInteger('failed_login_count')->default(0);
            $table->timestamp('locked_until', 3)->nullable();
            $table->timestamp('last_login_at', 3)->nullable();
            $table->rememberToken();
            $table->timestamps(3);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('full_name', 120);
            $table->string('avatar_initials', 8)->nullable();
            $table->timestamp('deletion_requested_at', 3)->nullable();
            $table->timestamps(3);
        });

        Schema::create('captains', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('full_name', 120);
            $table->string('vehicle_class', 16);
            $table->string('kyc_status', 32)->default('draft');
            $table->string('kyc_reject_reason', 500)->nullable();
            $table->string('national_id', 32)->nullable();
            $table->string('presence', 16)->default('offline');
            $table->decimal('rating_avg', 3, 2)->nullable();
            $table->unsignedInteger('trips_count')->default(0);
            $table->timestamp('approved_at', 3)->nullable();
            $table->timestamp('suspended_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['kyc_status', 'presence']);
            $table->index('vehicle_class');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('captains');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('admin_users');
    }
};
