<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('service_area_id')->nullable()->after('service_type')->constrained('service_areas')->cascadeOnUpdate()->nullOnDelete();
            $table->decimal('purchases_amount_sar', 12, 2)->default(0)->after('price_sar');
            $table->decimal('delivery_fee_sar', 12, 2)->default(0)->after('purchases_amount_sar');
            $table->decimal('discount_sar', 12, 2)->default(0)->after('delivery_fee_sar');
            $table->decimal('tax_sar', 12, 2)->default(0)->after('discount_sar');
            $table->decimal('platform_commission_sar', 12, 2)->default(0)->after('tax_sar');
            $table->decimal('total_paid_sar', 12, 2)->default(0)->after('platform_commission_sar');
            $table->string('payment_status', 32)->default('unpaid')->after('total_paid_sar'); // unpaid | pending | captured | partially_refunded | refunded
            $table->string('payment_method', 32)->nullable()->after('payment_status');
            $table->boolean('is_disputed')->default(false)->after('payment_method');
            $table->string('reconciliation_status', 32)->default('not_required')->after('is_disputed'); // not_required | pending | matched | discrepancy | resolved
            $table->decimal('reconciliation_diff_sar', 12, 2)->default(0)->after('reconciliation_status');
            $table->string('pickup_address', 255)->nullable()->after('payload');
            $table->decimal('pickup_lat', 10, 7)->nullable()->after('pickup_address');
            $table->decimal('pickup_lng', 10, 7)->nullable()->after('pickup_lat');
            $table->string('delivery_address', 255)->nullable()->after('pickup_lng');
            $table->decimal('delivery_lat', 10, 7)->nullable()->after('delivery_address');
            $table->decimal('delivery_lng', 10, 7)->nullable()->after('delivery_lat');
            $table->json('pricing_snapshot_json')->nullable()->after('delivery_lng');
            $table->timestamp('accepted_at', 3)->nullable()->after('status_changed_at');
            $table->timestamp('picked_up_at', 3)->nullable()->after('accepted_at');
            $table->timestamp('on_the_way_at', 3)->nullable()->after('picked_up_at');

            $table->index(['service_area_id', 'created_at']);
            $table->index(['payment_status', 'created_at']);
            $table->index('is_disputed');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('name', 180);
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('unit_price_sar', 12, 2)->default(0);
            $table->decimal('total_price_sar', 12, 2)->default(0);
            $table->string('notes', 500)->nullable();
            $table->timestamps(3);

            $table->index('order_id');
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->string('reason', 500)->nullable();
            $table->string('actor_type', 16)->default('system'); // customer | captain | admin | system
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at', 3);

            $table->index(['order_id', 'created_at']);
        });

        Schema::create('order_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('captain_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->decimal('heading', 6, 2)->nullable();
            $table->decimal('speed_kmh', 6, 2)->nullable();
            $table->timestamp('recorded_at', 3);
            $table->timestamp('created_at', 3);

            $table->index(['order_id', 'recorded_at']);
            $table->index(['captain_user_id', 'recorded_at']);
        });

        Schema::create('order_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('receipt_type', 24); // purchase | payment | delivery_proof
            $table->decimal('amount_sar', 12, 2)->default(0);
            $table->string('storage_key', 255)->nullable();
            $table->string('reference_number', 80)->nullable();
            $table->string('verified_status', 24)->default('pending'); // pending | verified | discrepancy
            $table->foreignId('verified_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamp('verified_at', 3)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps(3);

            $table->index(['order_id', 'receipt_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_receipts');
        Schema::dropIfExists('order_locations');
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_items');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_area_id');
            $table->dropColumn([
                'purchases_amount_sar',
                'delivery_fee_sar',
                'discount_sar',
                'tax_sar',
                'platform_commission_sar',
                'total_paid_sar',
                'payment_status',
                'payment_method',
                'is_disputed',
                'reconciliation_status',
                'reconciliation_diff_sar',
                'pickup_address',
                'pickup_lat',
                'pickup_lng',
                'delivery_address',
                'delivery_lat',
                'delivery_lng',
                'pricing_snapshot_json',
                'accepted_at',
                'picked_up_at',
                'on_the_way_at',
            ]);
        });
    }
};
