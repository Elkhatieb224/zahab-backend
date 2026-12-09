<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->foreignId('customer_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('service_type', 32);
            $table->string('status', 32)->default('waitingOffers');
            $table->string('title', 180);
            $table->decimal('price_sar', 12, 2)->nullable();
            $table->unsignedInteger('offers_count')->default(0);
            $table->json('payload')->nullable();
            $table->string('coupon_code', 32)->nullable();
            $table->string('cancel_reason', 64)->nullable();
            $table->string('cancelled_by_actor', 16)->nullable();
            $table->timestamp('status_changed_at', 3);
            $table->timestamp('completed_at', 3)->nullable();
            $table->timestamp('cancelled_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['status', 'created_at']);
            $table->index(['service_type', 'created_at']);
            $table->index(['customer_user_id', 'created_at']);
        });

        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->decimal('price_sar', 12, 2);
            $table->unsignedInteger('eta_minutes');
            $table->decimal('distance_km', 8, 2)->nullable();
            $table->decimal('rating_snapshot', 3, 2)->nullable();
            $table->unsignedInteger('trips_count_snapshot')->default(0);
            $table->string('courier_name_snapshot', 120);
            $table->boolean('is_lowest_price')->default(false);
            $table->string('status', 32)->default('pending');
            $table->timestamps(3);

            $table->index(['order_id', 'status']);
            $table->index(['captain_user_id', 'status']);
            // One pending offer per captain per order is application-enforced (DB-INV-01).
            // Partial unique indexes are not portable to MySQL.
        });

        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('offer_id')->constrained('offers')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('status', 32)->default('active');
            $table->timestamp('assigned_at', 3);
            $table->timestamp('completed_at', 3)->nullable();
            $table->timestamps(3);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('status', 32)->default('draft');
            $table->decimal('subtotal_sar', 12, 2)->default(0);
            $table->timestamp('submitted_at', 3)->nullable();
            $table->timestamp('decided_at', 3)->nullable();
            $table->timestamps(3);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('title', 180);
            $table->decimal('amount_sar', 12, 2);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps(3);
        });

        Schema::create('order_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('sender_actor', 16);
            $table->unsignedBigInteger('sender_id');
            $table->text('body');
            $table->timestamp('created_at', 3);

            $table->index(['order_id', 'created_at']);
        });

        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('direction', 32);
            $table->unsignedTinyInteger('stars');
            $table->string('comment', 500)->nullable();
            $table->timestamp('hidden_at', 3)->nullable();
            $table->timestamps(3);

            $table->unique(['order_id', 'direction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ratings');
        Schema::dropIfExists('order_messages');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('assignments');
        Schema::dropIfExists('offers');
        Schema::dropIfExists('orders');
    }
};
