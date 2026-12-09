<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code', 48)->unique();
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->string('category', 48);
            $table->string('account_scope', 32); // platform | purchases_escrow | customer_wallet | driver_independent | driver_company
            $table->string('direction', 12); // credit | debit
            $table->decimal('amount_sar', 12, 2);
            $table->string('currency', 8)->default('SAR');
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('captain_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('reference_type', 48)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('reversed_transaction_id')->nullable()->constrained('financial_transactions')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('description', 255);
            $table->json('meta_json')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('posted_at', 3);
            $table->timestamp('created_at', 3);

            $table->index(['category', 'posted_at']);
            $table->index(['account_scope', 'posted_at']);
            $table->index(['captain_user_id', 'posted_at']);
            $table->index(['order_id', 'category']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('customer_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->decimal('amount_sar', 12, 2);
            $table->string('reason', 500);
            $table->string('destination', 24)->default('original_method'); // original_method | wallet
            $table->string('status', 24)->default('pending'); // pending | approved | processed | rejected
            $table->string('provider_ref', 80)->nullable();
            $table->foreignId('requested_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('approved_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('processed_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['status', 'created_at']);
            $table->index(['order_id', 'status']);
        });

        Schema::create('reward_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar', 140);
            $table->string('name_en', 140)->nullable();
            $table->string('target_driver_type', 24)->default('all'); // all | company | independent
            $table->string('trigger_type', 32); // orders_count | rating_threshold | commitment | seasonal
            $table->json('conditions_json');
            $table->decimal('reward_amount_sar', 12, 2);
            $table->boolean('requires_approval')->default(true);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps(3);
        });

        Schema::create('driver_rewards', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code', 48)->unique();
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('driver_type_snapshot', 24); // company | independent
            $table->string('category', 48); // performance | order_count | commitment | high_rating | seasonal | manual
            $table->string('calc_type', 16)->default('fixed'); // fixed | percent
            $table->decimal('amount_sar', 12, 2);
            $table->decimal('percentage', 6, 2)->nullable();
            $table->string('reason', 500);
            $table->date('due_date')->nullable();
            $table->string('attachment_path', 255)->nullable();
            $table->string('approval_status', 24)->default('pending'); // pending | approved | rejected | reversed
            $table->string('posting_status', 24)->default('unposted'); // unposted | posted | reversed
            $table->foreignId('reward_rule_id')->nullable()->constrained('reward_rules')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('financial_transaction_id')->nullable()->constrained('financial_transactions')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('approved_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('approved_at', 3)->nullable();
            $table->foreignId('reversed_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamp('reversed_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['captain_user_id', 'approval_status']);
            $table->index(['driver_type_snapshot', 'posting_status']);
        });

        Schema::create('driver_deductions', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code', 48)->unique();
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('driver_type_snapshot', 24); // company | independent
            $table->string('category', 48); // ops_violation | policy_breach | proven_damage | admin_deduction
            $table->string('calc_type', 16)->default('fixed'); // fixed | percent
            $table->decimal('amount_sar', 12, 2);
            $table->decimal('percentage', 6, 2)->nullable();
            $table->string('reason', 500);
            $table->date('due_date')->nullable();
            $table->string('attachment_path', 255)->nullable();
            $table->string('approval_status', 24)->default('pending'); // pending | approved | rejected | reversed
            $table->string('posting_status', 24)->default('unposted'); // unposted | posted | reversed
            $table->foreignId('financial_transaction_id')->nullable()->constrained('financial_transactions')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('approved_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('approved_at', 3)->nullable();
            $table->foreignId('reversed_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamp('reversed_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['captain_user_id', 'approval_status']);
            $table->index(['driver_type_snapshot', 'posting_status']);
        });

        Schema::create('driver_settlements', function (Blueprint $table) {
            $table->id();
            $table->string('settlement_number', 48)->unique();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('driver_type', 24); // company | independent
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('gross_earnings_sar', 12, 2)->default(0);
            $table->decimal('commission_sar', 12, 2)->default(0);
            $table->decimal('rewards_sar', 12, 2)->default(0);
            $table->decimal('deductions_sar', 12, 2)->default(0);
            $table->decimal('net_payable_sar', 12, 2)->default(0);
            $table->string('status', 24)->default('draft'); // draft | pending_approval | approved | paid | cancelled
            $table->text('notes')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('approved_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('approved_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['captain_user_id', 'driver_type', 'status'], 'settlement_driver_status_idx');
        });

        Schema::create('driver_settlement_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('settlement_id')->constrained('driver_settlements')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->decimal('driver_net_sar', 12, 2)->default(0);
            $table->timestamp('created_at', 3);
        });

        Schema::create('driver_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('payout_number', 48)->unique();
            $table->foreignId('settlement_id')->nullable()->constrained('driver_settlements')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('withdrawal_id')->nullable()->constrained('withdrawals')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('driver_type', 24); // company | independent
            $table->decimal('amount_sar', 12, 2);
            $table->string('status', 24)->default('pending'); // pending | approved | paid | failed
            $table->string('transfer_reference', 80)->nullable();
            $table->timestamp('paid_at', 3)->nullable();
            $table->string('proof_path', 255)->nullable();
            $table->foreignId('approved_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('paid_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps(3);

            $table->index(['captain_user_id', 'status']);
            $table->index(['driver_type', 'status']);
        });

        Schema::create('operational_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('category', 64);
            $table->string('title', 180);
            $table->decimal('amount_sar', 12, 2);
            $table->date('expense_date');
            $table->string('reference_number', 80)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps(3);

            $table->index(['category', 'expense_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_expenses');
        Schema::dropIfExists('driver_payouts');
        Schema::dropIfExists('driver_settlement_orders');
        Schema::dropIfExists('driver_settlements');
        Schema::dropIfExists('driver_deductions');
        Schema::dropIfExists('driver_rewards');
        Schema::dropIfExists('reward_rules');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('financial_transactions');
    }
};
