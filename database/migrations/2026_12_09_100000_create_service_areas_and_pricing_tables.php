<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_areas', function (Blueprint $table) {
            $table->id();
            $table->string('code', 48)->unique();
            $table->string('name_ar', 120);
            $table->string('name_en', 120)->nullable();
            $table->json('polygon_json')->nullable();
            $table->decimal('center_lat', 10, 7)->nullable();
            $table->decimal('center_lng', 10, 7)->nullable();
            $table->json('enabled_services_json')->nullable();
            $table->json('operational_rules_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->index('is_active');
        });

        Schema::create('pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar', 140);
            $table->string('name_en', 140)->nullable();
            $table->foreignId('service_area_id')->nullable()->constrained('service_areas')->cascadeOnUpdate()->nullOnDelete();
            $table->string('service_type', 32)->nullable();
            $table->decimal('price_per_km_sar', 12, 2)->default(0);
            $table->decimal('min_delivery_fee_sar', 12, 2)->default(0);
            $table->decimal('service_fee_sar', 12, 2)->default(0);
            $table->string('platform_commission_type', 16)->default('percent'); // percent | fixed
            $table->decimal('platform_commission_value', 12, 2)->default(0);
            $table->decimal('special_order_fee_sar', 12, 2)->default(0);
            $table->decimal('peak_hour_fee_sar', 12, 2)->default(0);
            $table->json('peak_hours_json')->nullable();
            $table->decimal('min_order_value_sar', 12, 2)->default(0);
            $table->decimal('max_order_value_sar', 12, 2)->nullable();
            $table->json('discount_rules_json')->nullable();
            $table->timestamp('effective_from', 3)->nullable();
            $table->timestamp('effective_to', 3)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->index(['service_area_id', 'service_type', 'is_active'], 'pricing_scope_active_idx');
            $table->index(['effective_from', 'effective_to'], 'pricing_effective_idx');
        });

        Schema::create('pricing_rule_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pricing_rule_id')->constrained('pricing_rules')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot_json');
            $table->foreignId('changed_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('change_reason', 500)->nullable();
            $table->timestamp('created_at', 3);

            $table->index(['pricing_rule_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pricing_rule_histories');
        Schema::dropIfExists('pricing_rules');
        Schema::dropIfExists('service_areas');
    }
};
