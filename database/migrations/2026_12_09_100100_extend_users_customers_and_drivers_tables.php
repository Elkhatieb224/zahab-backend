<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('status_reason', 500)->nullable()->after('status');
            $table->timestamp('suspended_at', 3)->nullable()->after('status_reason');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('service_area_id')->nullable()->after('avatar_initials')->constrained('service_areas')->cascadeOnUpdate()->nullOnDelete();
            $table->text('notes')->nullable()->after('deletion_requested_at');
        });

        Schema::create('internal_notes', function (Blueprint $table) {
            $table->id();
            $table->string('notable_type', 64);
            $table->unsignedBigInteger('notable_id');
            $table->text('body');
            $table->foreignId('admin_user_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps(3);

            $table->index(['notable_type', 'notable_id', 'created_at'], 'internal_notes_target_idx');
        });

        Schema::table('captains', function (Blueprint $table) {
            $table->string('driver_type', 24)->default('independent')->after('full_name'); // company | independent
            $table->foreignId('service_area_id')->nullable()->after('driver_type')->constrained('service_areas')->cascadeOnUpdate()->nullOnDelete();
            $table->string('avatar_path', 255)->nullable()->after('service_area_id');
            $table->string('license_number', 64)->nullable()->after('national_id');
            $table->date('license_expiry')->nullable()->after('license_number');
            $table->string('commission_override_type', 16)->nullable()->after('license_expiry'); // percent | fixed
            $table->decimal('commission_override_value', 12, 2)->nullable()->after('commission_override_type');
            $table->string('earning_calc_mode', 32)->default('standard')->after('commission_override_value');
            $table->unsignedInteger('cancelled_orders_count')->default(0)->after('trips_count');
            $table->unsignedInteger('rejected_orders_count')->default(0)->after('cancelled_orders_count');

            $table->index(['driver_type', 'kyc_status']);
            $table->index('service_area_id');
        });

        Schema::create('driver_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('contract_number', 64)->unique();
            $table->string('driver_type', 24)->default('company');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 24)->default('active'); // draft | active | paused | expired | terminated
            $table->json('terms_json')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('approved_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamp('approved_at', 3)->nullable();
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->index(['captain_user_id', 'status']);
        });

        Schema::create('driver_compensation_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('driver_contracts')->cascadeOnUpdate()->nullOnDelete();
            $table->string('plan_type', 32); // monthly_salary | per_shift | per_hour | custom_contract | manual_settlement | independent_commission
            $table->decimal('base_amount_sar', 12, 2)->default(0);
            $table->decimal('shift_rate_sar', 12, 2)->nullable();
            $table->decimal('hourly_rate_sar', 12, 2)->nullable();
            $table->string('commission_type', 16)->nullable(); // percent | fixed
            $table->decimal('commission_value', 12, 2)->nullable();
            $table->string('currency', 8)->default('SAR');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('status', 24)->default('draft'); // draft | approved | archived
            $table->foreignId('approved_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamp('approved_at', 3)->nullable();
            $table->json('config_json')->nullable();
            $table->timestamps(3);

            $table->index(['captain_user_id', 'status']);
        });

        Schema::create('driver_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('service_area_id')->nullable()->constrained('service_areas')->cascadeOnUpdate()->nullOnDelete();
            $table->date('shift_date');
            $table->timestamp('started_at', 3)->nullable();
            $table->timestamp('ended_at', 3)->nullable();
            $table->decimal('hours_worked', 6, 2)->default(0);
            $table->string('status', 24)->default('scheduled'); // scheduled | active | completed | missed
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps(3);

            $table->index(['captain_user_id', 'shift_date']);
        });

        Schema::create('driver_violations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnUpdate()->nullOnDelete();
            $table->string('violation_type', 64);
            $table->string('severity', 16)->default('medium'); // low | medium | high | critical
            $table->text('description');
            $table->string('action_taken', 255)->nullable();
            $table->unsignedBigInteger('deduction_id')->nullable();
            $table->foreignId('recorded_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps(3);

            $table->index(['captain_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_violations');
        Schema::dropIfExists('driver_shifts');
        Schema::dropIfExists('driver_compensation_plans');
        Schema::dropIfExists('driver_contracts');
        Schema::dropIfExists('internal_notes');

        Schema::table('captains', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_area_id');
            $table->dropColumn([
                'driver_type',
                'avatar_path',
                'license_number',
                'license_expiry',
                'commission_override_type',
                'commission_override_value',
                'earning_calc_mode',
                'cancelled_orders_count',
                'rejected_orders_count',
            ]);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_area_id');
            $table->dropColumn('notes');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['status_reason', 'suspended_at']);
        });
    }
};
