<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->foreignId('customer_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('purpose', 32);
            $table->string('method', 32);
            $table->decimal('amount_sar', 12, 2);
            $table->string('status', 32)->default('pending');
            $table->string('provider', 32)->nullable();
            $table->string('provider_ref', 64)->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->timestamps(3);

            $table->index(['customer_user_id', 'created_at']);
            $table->index(['order_id', 'status']);
        });

        Schema::create('wallet_accounts', function (Blueprint $table) {
            $table->foreignId('customer_user_id')->primary()->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->decimal('balance_sar', 12, 2)->default(0);
            $table->timestamps(3);
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('type', 16);
            $table->decimal('amount_sar', 12, 2);
            $table->string('title', 180);
            $table->string('subtitle', 180)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('created_at', 3);

            $table->index(['customer_user_id', 'created_at']);
        });

        Schema::create('earning_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('assignment_id')->nullable()->constrained('assignments')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('kind', 32);
            $table->decimal('gross_sar', 12, 2);
            $table->decimal('commission_sar', 12, 2)->default(0);
            $table->decimal('net_sar', 12, 2);
            $table->string('status', 32)->default('pending');
            $table->timestamp('available_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['captain_user_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->cascadeOnUpdate()->restrictOnDelete();
            $table->decimal('amount_sar', 12, 2);
            $table->string('status', 32)->default('requested');
            $table->string('bank_reference', 64)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('paid_by')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('decided_at', 3)->nullable();
            $table->timestamp('paid_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('withdrawals');
        Schema::dropIfExists('earning_entries');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallet_accounts');
        Schema::dropIfExists('payments');
    }
};
