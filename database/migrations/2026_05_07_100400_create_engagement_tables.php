<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('label', 80);
            $table->string('details', 255);
            $table->boolean('is_default')->default(false);
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('title', 180);
            $table->text('body');
            $table->boolean('is_read')->default(false);
            $table->string('channel', 16)->default('in_app');
            $table->string('category', 32)->nullable();
            $table->json('data_json')->nullable();
            $table->timestamp('created_at', 3);

            $table->index(['user_id', 'is_read', 'created_at']);
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('pref_key', 64);
            $table->boolean('enabled')->default(true);
            $table->timestamps(3);

            $table->unique(['user_id', 'pref_key']);
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->string('source', 32);
            $table->foreignId('opener_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('status', 32)->default('open');
            $table->foreignId('assignee_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('subject', 180);
            $table->timestamps(3);

            $table->index(['status', 'created_at']);
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('author_actor', 16);
            $table->unsignedBigInteger('author_id');
            $table->text('body');
            $table->timestamp('created_at', 3);

            $table->index(['ticket_id', 'created_at']);
        });

        Schema::create('promo_banners', function (Blueprint $table) {
            $table->id();
            $table->string('badge', 40)->nullable();
            $table->string('title', 120);
            $table->string('subtitle', 180)->nullable();
            $table->string('cta_label', 60)->nullable();
            $table->string('asset_path', 255)->nullable();
            $table->string('background_color_hex', 16)->nullable();
            $table->string('status', 32)->default('draft');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('starts_at', 3)->nullable();
            $table->timestamp('ends_at', 3)->nullable();
            $table->timestamps(3);
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('discount_type', 16);
            $table->decimal('discount_value', 12, 2);
            $table->string('service_type', 32)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);
        });

        Schema::create('car_rental_leads', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->foreignId('customer_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('phone', 20)->nullable();
            $table->json('payload')->nullable();
            $table->string('status', 32)->default('new');
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('car_rental_leads');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('promo_banners');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('addresses');
    }
};
