<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->string('name_ar', 120)->nullable()->after('code');
            $table->decimal('max_discount_sar', 12, 2)->nullable()->after('discount_value');
            $table->decimal('min_order_sar', 12, 2)->default(0)->after('max_discount_sar');
            $table->timestamp('starts_at', 3)->nullable()->after('service_type');
            $table->timestamp('ends_at', 3)->nullable()->after('starts_at');
            $table->unsignedInteger('max_uses')->nullable()->after('ends_at');
            $table->unsignedInteger('max_uses_per_customer')->nullable()->after('max_uses');
            $table->unsignedInteger('used_count')->default(0)->after('max_uses_per_customer');
            $table->foreignId('service_area_id')->nullable()->after('used_count')->constrained('service_areas')->cascadeOnUpdate()->nullOnDelete();
            $table->json('target_user_ids_json')->nullable()->after('service_area_id');
            $table->string('campaign_name', 120)->nullable()->after('target_user_ids_json');
        });

        Schema::create('coupon_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('customer_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->decimal('discount_sar', 12, 2);
            $table->timestamp('used_at', 3);

            $table->index(['coupon_id', 'customer_user_id']);
        });

        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 48)->unique();
            $table->string('name_ar', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('driver_type', 24)->default('independent'); // independent | company | all
            $table->decimal('price_sar', 12, 2);
            $table->unsignedInteger('duration_days')->default(30);
            $table->json('features_json')->nullable();
            $table->json('usage_limits_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);
        });

        Schema::create('driver_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('status', 24)->default('active'); // active | paused | expired | cancelled
            $table->decimal('price_paid_sar', 12, 2)->default(0);
            $table->timestamp('starts_at', 3);
            $table->timestamp('ends_at', 3);
            $table->boolean('auto_renew')->default(false);
            $table->string('payment_ref', 80)->nullable();
            $table->timestamp('renewal_notified_at', 3)->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps(3);

            $table->index(['captain_user_id', 'status']);
            $table->index('ends_at');
        });

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name_ar', 120);
            $table->string('event_trigger', 64)->nullable();
            $table->string('title_ar', 180);
            $table->string('title_en', 180)->nullable();
            $table->text('body_ar');
            $table->text('body_en')->nullable();
            $table->string('channel', 16)->default('in_app'); // in_app | push | both
            $table->boolean('is_active')->default(true);
            $table->timestamps(3);
        });

        Schema::create('notification_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('title_ar', 180);
            $table->string('title_en', 180)->nullable();
            $table->text('body_ar');
            $table->text('body_en')->nullable();
            $table->foreignId('template_id')->nullable()->constrained('notification_templates')->cascadeOnUpdate()->nullOnDelete();
            $table->string('audience_type', 48); // all_users | specific_customers | all_drivers | company_drivers | independent_drivers | custom_segment
            $table->json('filters_json')->nullable();
            $table->string('status', 24)->default('draft'); // draft | scheduled | sending | sent | failed
            $table->timestamp('scheduled_at', 3)->nullable();
            $table->timestamp('sent_at', 3)->nullable();
            $table->unsignedInteger('total_recipients')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedInteger('read_count')->default(0);
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps(3);

            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->nullable()->constrained('notification_campaigns')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('notification_id')->nullable()->constrained('notifications')->cascadeOnUpdate()->nullOnDelete();
            $table->string('dedup_key', 100)->nullable()->unique();
            $table->string('channel', 16)->default('in_app');
            $table->string('status', 24)->default('queued'); // queued | sent | delivered | read | failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error_message', 500)->nullable();
            $table->timestamp('sent_at', 3)->nullable();
            $table->timestamp('read_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['campaign_id', 'status']);
        });

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->string('issue_type', 48)->default('general')->after('source');
            $table->string('priority', 16)->default('medium')->after('status');
            $table->decimal('disputed_amount_sar', 12, 2)->nullable()->after('subject');
            $table->text('decision')->nullable()->after('disputed_amount_sar');
            $table->text('decision_reason')->nullable()->after('decision');
            $table->timestamp('escalated_at', 3)->nullable()->after('decision_reason');
            $table->timestamp('resolved_at', 3)->nullable()->after('escalated_at');
            $table->foreignId('resolved_by_admin_id')->nullable()->after('resolved_at')->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
        });

        Schema::create('disputes', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number', 36)->unique();
            $table->foreignId('ticket_id')->nullable()->constrained('support_tickets')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('complainant_type', 16); // customer | captain
            $table->foreignId('complainant_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('issue_type', 48);
            $table->string('priority', 16)->default('medium'); // low | medium | high | urgent
            $table->string('status', 24)->default('open'); // open | in_progress | escalated | resolved | closed
            $table->decimal('disputed_amount_sar', 12, 2)->nullable();
            $table->foreignId('assignee_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->text('description');
            $table->json('attachments_json')->nullable();
            $table->text('final_decision')->nullable();
            $table->text('decision_reason')->nullable();
            $table->json('action_log_json')->nullable();
            $table->timestamp('escalated_at', 3)->nullable();
            $table->timestamp('closed_at', 3)->nullable();
            $table->foreignId('closed_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps(3);

            $table->index(['status', 'priority', 'created_at']);
            $table->index('order_id');
        });

        Schema::table('ratings', function (Blueprint $table) {
            $table->string('reason', 255)->nullable()->after('comment');
            $table->boolean('is_flagged')->default(false)->after('hidden_at');
            $table->string('appeal_status', 32)->nullable()->after('is_flagged'); // pending | accepted | rejected
            $table->text('appeal_note')->nullable()->after('appeal_status');
            $table->foreignId('moderated_by_admin_id')->nullable()->after('appeal_note')->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
        });

        Schema::create('policies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('title_ar', 160);
            $table->string('title_en', 160)->nullable();
            $table->string('audience', 32)->default('all'); // customer | independent_driver | company_driver | all | admin
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('requires_acceptance')->default(false);
            $table->json('rules_json')->nullable();
            $table->timestamps(3);
        });

        Schema::create('policy_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('policy_id')->constrained('policies')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->longText('content_ar');
            $table->longText('content_en')->nullable();
            $table->json('rules_json')->nullable();
            $table->timestamp('effective_from', 3);
            $table->string('changelog', 500)->nullable();
            $table->string('status', 24)->default('draft'); // draft | published | archived
            $table->foreignId('published_by_admin_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamp('published_at', 3)->nullable();
            $table->timestamps(3);

            $table->unique(['policy_id', 'version_number']);
        });

        Schema::create('policy_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('policy_id')->constrained('policies')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('policy_version_id')->constrained('policy_versions')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('accepted_at', 3);
            $table->string('ip', 45)->nullable();

            $table->unique(['policy_version_id', 'user_id']);
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->string('group', 48)->default('general')->after('key');
            $table->string('label_ar', 120)->nullable()->after('group');
            $table->string('label_en', 120)->nullable()->after('label_ar');
            $table->boolean('is_secret')->default(false)->after('value_json');
            $table->text('encrypted_value')->nullable()->after('is_secret');
        });

        Schema::create('saved_report_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('admin_users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('report_type', 48);
            $table->string('name', 120);
            $table->json('filters_json');
            $table->timestamps(3);
        });

        Schema::create('admin_login_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->nullable()->constrained('admin_users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('email', 190);
            $table->string('event', 32); // login_ok | login_failed | logout | locked
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at', 3);

            $table->index(['admin_user_id', 'created_at']);
            $table->index(['event', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_login_logs');
        Schema::dropIfExists('saved_report_filters');

        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['group', 'label_ar', 'label_en', 'is_secret', 'encrypted_value']);
        });

        Schema::dropIfExists('policy_acceptances');
        Schema::dropIfExists('policy_versions');
        Schema::dropIfExists('policies');

        Schema::table('ratings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('moderated_by_admin_id');
            $table->dropColumn(['reason', 'is_flagged', 'appeal_status', 'appeal_note']);
        });

        Schema::dropIfExists('disputes');

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resolved_by_admin_id');
            $table->dropColumn(['issue_type', 'priority', 'disputed_amount_sar', 'decision', 'decision_reason', 'escalated_at', 'resolved_at']);
        });

        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('notification_campaigns');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('driver_subscriptions');
        Schema::dropIfExists('subscription_plans');
        Schema::dropIfExists('coupon_usages');

        Schema::table('coupons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_area_id');
            $table->dropColumn([
                'name_ar',
                'max_discount_sar',
                'min_order_sar',
                'starts_at',
                'ends_at',
                'max_uses',
                'max_uses_per_customer',
                'used_count',
                'target_user_ids_json',
                'campaign_name',
            ]);
        });
    }
};
