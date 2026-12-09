<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Captain;
use App\Models\Policy;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Policies\PolicyService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class AdminDashboardModulesAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->super = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
    }

    public function test_scenario_18_unauthorized_staff_blocked_from_financial_actions(): void
    {
        $support = AdminUser::query()->create([
            'email' => 'support-fin@zahab.local',
            'password' => 'StrongPass123!',
            'display_name' => 'موظف دعم',
            'status' => 'active',
        ]);
        $supportRole = Role::query()->where('code', 'support_agent')->firstOrFail();
        $support->roles()->attach($supportRole->id);

        // Blocked from Finance Dashboard, Settlement creation, Refunds, Pricing, Settings, RBAC
        $this->actingAs($support, 'admin')->get(route('admin.finance.index'))->assertForbidden();
        $this->actingAs($support, 'admin')->post(route('admin.finance.expenses.store'), [
            'category' => 'ops', 'title' => 'test', 'amount_sar' => 50, 'expense_date' => now()->toDateString(),
        ])->assertForbidden();
        $this->actingAs($support, 'admin')->get(route('admin.pricing.index'))->assertForbidden();
        $this->actingAs($support, 'admin')->get(route('admin.rbac.index'))->assertForbidden();
    }

    public function test_scenario_19_audit_log_records_sensitive_actions_and_redacts_secrets(): void
    {
        app(AuditLogger::class)->log(
            action: 'settings.secret.test',
            entityType: 'setting',
            entityId: 'firebase.server_key',
            after: [
                'public_label' => 'Firebase',
                'api_key' => 'SUPER_SECRET_KEY_123',
                'password' => 'my_plain_password',
                'nested' => ['payment_secret' => 'sk_live_999'],
            ],
            actorAdminId: $this->super->id,
        );

        $log = AuditLog::query()->where('action', 'settings.secret.test')->firstOrFail();
        $this->assertSame('Firebase', $log->after_json['public_label']);
        $this->assertSame('[redacted]', $log->after_json['api_key']);
        $this->assertSame('[redacted]', $log->after_json['password']);
        $this->assertSame('[redacted]', $log->after_json['nested']['payment_secret']);
    }

    public function test_dynamic_rbac_role_creation_and_enforcement_without_code_changes(): void
    {
        $this->actingAs($this->super, 'admin')
            ->post(route('admin.rbac.roles.store'), [
                'code' => 'regional_auditor',
                'name_ar' => 'مدقق إقليمي',
                'permissions' => ['dashboard.overview.read', 'reports.commercial.read', 'audit.read'],
            ])->assertRedirect();

        $role = Role::query()->where('code', 'regional_auditor')->firstOrFail();
        $auditor = AdminUser::query()->create([
            'email' => 'auditor@zahab.local',
            'password' => 'StrongPass123!',
            'display_name' => 'المدقق',
            'status' => 'active',
        ]);
        $auditor->roles()->attach($role->id);

        $this->actingAs($auditor, 'admin')->get(route('admin.reports.index'))->assertOk();
        $this->actingAs($auditor, 'admin')->get(route('admin.audit.index'))->assertOk();
        $this->actingAs($auditor, 'admin')->get(route('admin.finance.index'))->assertForbidden();
    }

    public function test_policy_enforcement_blocks_subscription_for_company_drivers_by_default(): void
    {
        $this->assertSame(16, Policy::query()->count());

        $u = User::query()->create(['actor_type' => 'captain', 'phone' => '+966533330001', 'password_hash' => bcrypt('pass12345'), 'status' => 'active']);
        $companyDriver = Captain::query()->create([
            'user_id' => $u->id,
            'full_name' => 'سائق شركة للاشتراك',
            'driver_type' => Captain::TYPE_COMPANY,
            'vehicle_class' => 'bike',
            'kyc_status' => 'approved',
        ]);
        $plan = SubscriptionPlan::query()->create([
            'code' => 'COMP-PLAN',
            'name_ar' => 'باقة اختبار',
            'driver_type' => 'all',
            'price_sar' => 99.00,
            'duration_days' => 30,
            'is_active' => true,
        ]);

        // Default seeded subscriptions_policy has enabled_for_company = false
        try {
            app(SubscriptionService::class)->subscribe($companyDriver, $plan, $this->super->id);
            $this->fail('Company driver subscription should be blocked by policy.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('not enabled for Company Drivers', $e->getMessage());
        }

        // Publishing new policy version increments version number
        $policy = Policy::query()->where('code', 'subscriptions_policy')->firstOrFail();
        $version = app(PolicyService::class)->publishNewVersion($policy, 'نص محدث', 'Updated', ['enabled_for_independent' => true, 'enabled_for_company' => false, 'mandatory' => false], null, 'تحديث دوري', $this->super->id);
        $this->assertSame(2, $version->version_number);
    }

    public function test_bilingual_ar_and_en_locale_switch_and_all_admin_blade_pages_render_ok(): void
    {
        // Bilingual switch
        $this->actingAs($this->super, 'admin')
            ->get(route('admin.locale.switch', 'en'))
            ->assertRedirect();
        $this->actingAs($this->super, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('dir="ltr"', false);

        $this->actingAs($this->super, 'admin')
            ->get(route('admin.locale.switch', 'ar'))
            ->assertRedirect();
        $this->actingAs($this->super, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('dir="rtl"', false);

        // Smoke test EVERY single Admin module Blade route -> 200 OK
        $routes = [
            route('admin.dashboard'),
            route('admin.customers.index'),
            route('admin.captains.index'),
            route('admin.orders.index'),
            route('admin.finance.index'),
            route('admin.finance.index', ['tab' => 'company']),
            route('admin.finance.index', ['tab' => 'independent']),
            route('admin.finance.index', ['tab' => 'refunds']),
            route('admin.finance.index', ['tab' => 'expenses']),
            route('admin.rewards.index'),
            route('admin.rewards.index', ['tab' => 'deductions']),
            route('admin.rewards.index', ['tab' => 'rules']),
            route('admin.pricing.index'),
            route('admin.wallets.index'),
            route('admin.coupons.index'),
            route('admin.subscriptions.index'),
            route('admin.notifications.index'),
            route('admin.disputes.index'),
            route('admin.areas.index'),
            route('admin.quality.index'),
            route('admin.reports.index'),
            route('admin.reports.index', ['tab' => 'operational']),
            route('admin.reports.index', ['tab' => 'drivers']),
            route('admin.policies.index'),
            route('admin.settings.index'),
            route('admin.rbac.index'),
            route('admin.rbac.index', ['tab' => 'roles']),
            route('admin.rbac.index', ['tab' => 'logins']),
            route('admin.audit.index'),
        ];

        foreach ($routes as $url) {
            $this->actingAs($this->super, 'admin')
                ->get($url)
                ->assertOk();
        }

        // Report exports CSV & Excel work
        $this->actingAs($this->super, 'admin')
            ->get(route('admin.reports.export', ['type' => 'financial', 'format' => 'csv']))
            ->assertOk();
        $this->actingAs($this->super, 'admin')
            ->get(route('admin.reports.export', ['type' => 'drivers', 'format' => 'excel']))
            ->assertOk();
    }
}
