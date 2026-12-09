<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('code', 80)->primary();
            $table->string('module', 64);
            $table->string('action', 64);
            $table->string('description', 255)->nullable();
            $table->timestamps(3);
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name_ar', 120);
            $table->string('status', 32)->default('active');
            $table->timestamps(3);
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('permission_code', 80);
            $table->primary(['role_id', 'permission_code']);
            $table->foreign('permission_code')->references('code')->on('permissions')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('admin_user_roles', function (Blueprint $table) {
            $table->foreignId('admin_user_id')->constrained('admin_users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnUpdate()->cascadeOnDelete();
            $table->primary(['admin_user_id', 'role_id']);
        });

        Schema::create('admin_permission_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('admin_users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('permission_code', 80);
            $table->string('effect', 16);
            $table->string('reason', 500);
            $table->timestamp('expires_at', 3)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamps(3);

            $table->unique(['admin_user_id', 'permission_code'], 'admin_perm_override_unique');
            $table->foreign('permission_code')->references('code')->on('permissions')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('admin_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('admin_users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('scope_type', 16)->default('global');
            $table->unsignedBigInteger('city_id')->nullable();
            $table->timestamps(3);

            $table->index(['admin_user_id', 'scope_type']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('action', 64);
            $table->string('entity_type', 32);
            $table->string('entity_id', 40);
            $table->json('before_json')->nullable();
            $table->json('after_json')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('result', 16)->default('ok');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at', 3);

            $table->index(['entity_type', 'entity_id', 'created_at']);
            $table->index(['actor_admin_id', 'created_at']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->json('value_json')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('updated_at', 3)->nullable();
        });

        Schema::create('otp_challenges', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20);
            $table->string('actor_type', 16);
            $table->string('purpose', 32);
            $table->string('code_hash', 255);
            $table->timestamp('expires_at', 3);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('consumed_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['phone', 'actor_type', 'purpose']);
        });

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->string('idempotency_key', 80)->primary();
            $table->string('scope', 64);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('response_hash', 64)->nullable();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->json('response_body')->nullable();
            $table->timestamp('created_at', 3);
            $table->timestamp('expires_at', 3);

            $table->index(['scope', 'actor_id']);
        });

        Schema::create('admin_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_password_reset_tokens');
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('otp_challenges');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('admin_scopes');
        Schema::dropIfExists('admin_permission_overrides');
        Schema::dropIfExists('admin_user_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
