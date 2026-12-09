<?php

namespace Tests\Feature;

use App\Models\AdminPermissionOverride;
use App\Models\AdminUser;
use App\Models\Role;
use App\Services\Rbac\PermissionResolver;
use App\Services\Rbac\RbacLockException;
use App\Services\Rbac\RbacLockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_user_with_zero_roles_is_forbidden_on_orders(): void
    {
        $admin = AdminUser::query()->create([
            'email' => 'empty@zahab.local',
            'password' => 'password12345',
            'display_name' => 'Empty',
            'status' => 'active',
        ]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/orders')
            ->assertForbidden();
    }

    public function test_analyst_can_open_dashboard_but_not_orders(): void
    {
        $admin = AdminUser::query()->create([
            'email' => 'analyst@zahab.local',
            'password' => 'password12345',
            'display_name' => 'Analyst',
            'status' => 'active',
        ]);
        $role = Role::query()->where('code', 'analyst')->firstOrFail();
        $admin->roles()->attach($role->id);

        $this->actingAs($admin, 'admin')
            ->get('/admin')
            ->assertOk();

        $this->actingAs($admin, 'admin')
            ->get('/admin/orders')
            ->assertForbidden();
    }

    public function test_deny_override_blocks_permission(): void
    {
        $admin = AdminUser::query()->create([
            'email' => 'kyc@zahab.local',
            'password' => 'password12345',
            'display_name' => 'KYC',
            'status' => 'active',
        ]);
        $role = Role::query()->where('code', 'kyc_reviewer')->firstOrFail();
        $admin->roles()->attach($role->id);

        AdminPermissionOverride::query()->create([
            'admin_user_id' => $admin->id,
            'permission_code' => 'captains.approve',
            'effect' => 'deny',
            'reason' => 'temporary',
            'created_by' => $admin->id,
        ]);

        $resolver = app(PermissionResolver::class);
        $this->assertFalse($resolver->has($admin->fresh(), 'captains.approve'));
        $this->assertTrue($resolver->has($admin->fresh(), 'captains.read'));
    }

    public function test_system_super_grants_all(): void
    {
        $admin = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        $resolver = app(PermissionResolver::class);

        $this->assertTrue($resolver->has($admin, 'orders.cancel'));
        $this->assertTrue($resolver->has($admin, 'withdrawals.mark_paid'));
        $this->assertTrue(Gate::forUser($admin)->allows('orders.cancel'));
    }

    public function test_support_agent_can_read_orders_but_not_refunds_or_settings(): void
    {
        $admin = $this->makeAdmin('support@zahab.local', 'support_agent');

        $this->actingAs($admin, 'admin')->get('/admin/orders')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/settings')->assertForbidden();

        $resolver = app(PermissionResolver::class);
        $this->assertTrue($resolver->has($admin->fresh(), 'tickets.reply'));
        $this->assertFalse($resolver->has($admin->fresh(), 'payments.refund'));
    }

    public function test_allow_override_grants_a_permission_without_the_role(): void
    {
        $admin = $this->makeAdmin('allow@zahab.local', 'analyst');

        AdminPermissionOverride::query()->create([
            'admin_user_id' => $admin->id,
            'permission_code' => 'payments.refund',
            'effect' => 'allow',
            'reason' => 'senior agent',
            'created_by' => $admin->id,
        ]);

        $resolver = app(PermissionResolver::class);
        $resolver->bust($admin);

        $this->assertTrue($resolver->has($admin->fresh(), 'payments.refund'));
        $this->assertFalse($resolver->has($admin->fresh(), 'withdrawals.mark_paid'));
    }

    public function test_expired_override_is_ignored_and_inactive_role_grants_nothing(): void
    {
        $admin = $this->makeAdmin('expired@zahab.local', 'analyst');

        AdminPermissionOverride::query()->create([
            'admin_user_id' => $admin->id,
            'permission_code' => 'payments.refund',
            'effect' => 'allow',
            'reason' => 'expired',
            'expires_at' => now()->subMinute(),
            'created_by' => $admin->id,
        ]);

        $resolver = app(PermissionResolver::class);
        $this->assertFalse($resolver->has($admin->fresh(), 'payments.refund'));

        Role::query()->where('code', 'analyst')->update(['status' => 'inactive']);
        $resolver->bust($admin);

        $this->assertFalse($resolver->has($admin->fresh(), 'dashboard.overview.read'));
    }

    public function test_permission_cache_lasts_until_bust(): void
    {
        $admin = $this->makeAdmin('cache@zahab.local', 'kyc_reviewer');
        $resolver = app(PermissionResolver::class);

        $this->assertTrue($resolver->has($admin, 'captains.read'));

        $admin->roles()->detach();

        $this->assertTrue($resolver->has($admin->fresh(), 'captains.read'));

        $resolver->bust($admin);

        $this->assertFalse($resolver->has($admin->fresh(), 'captains.read'));
    }

    public function test_super_short_circuits_a_deny_override(): void
    {
        $admin = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();

        AdminPermissionOverride::query()->create([
            'admin_user_id' => $admin->id,
            'permission_code' => 'orders.cancel',
            'effect' => 'deny',
            'reason' => 'should not apply to super',
            'created_by' => $admin->id,
        ]);

        $resolver = app(PermissionResolver::class);
        $resolver->bust($admin);

        $this->assertTrue($resolver->has($admin->fresh(), 'orders.cancel'));
    }

    public function test_user_cannot_change_own_roles_or_disable_self(): void
    {
        $super = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        $token = $this->tokenFor($super, 'ChangeMe_LocalOnly_123!');

        $this->withToken($token)
            ->putJson("/api/v1/admin/staff/{$super->id}/roles", ['role_ids' => []])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'self_role_assignment');

        $this->withToken($token)
            ->postJson("/api/v1/admin/staff/{$super->id}/disable")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'self_disable');
    }

    public function test_last_super_admin_cannot_be_stripped_or_disabled(): void
    {
        $super = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        $manager = $this->makeAdmin('manager@zahab.local');
        $role = Role::query()->create([
            'code' => 'staff_admin_test',
            'name_ar' => 'إدارة الموظفين',
            'status' => 'active',
        ]);
        $role->permissions()->sync(['admin_users.roles.assign', 'admin_users.disable']);
        $manager->roles()->attach($role->id);

        $token = $this->tokenFor($manager);
        $analystId = Role::query()->where('code', 'analyst')->value('id');

        $this->withToken($token)
            ->putJson("/api/v1/admin/staff/{$super->id}/roles", ['role_ids' => [$analystId]])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'last_super_admin');

        $this->withToken($token)
            ->postJson("/api/v1/admin/staff/{$super->id}/disable")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'last_super_admin');
    }

    public function test_role_change_is_audited_when_another_super_exists(): void
    {
        $super = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        $other = $this->makeAdmin('other-super@zahab.local');
        $superRoleId = Role::query()->where('code', 'super_admin')->value('id');

        $this->withToken($this->tokenFor($super, 'ChangeMe_LocalOnly_123!'))
            ->putJson("/api/v1/admin/staff/{$other->id}/roles", ['role_ids' => [$superRoleId]])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.roles.assign',
            'entity_type' => 'admin_user',
            'entity_id' => (string) $other->id,
            'actor_admin_id' => $super->id,
        ]);

        $analystId = Role::query()->where('code', 'analyst')->value('id');

        $this->withToken($this->tokenFor($other))
            ->putJson("/api/v1/admin/staff/{$super->id}/roles", ['role_ids' => [$analystId]])
            ->assertOk();
    }

    public function test_non_super_cannot_attach_system_super(): void
    {
        $manager = $this->makeAdmin('grantor@zahab.local');
        $role = Role::query()->create([
            'code' => 'assign_only',
            'name_ar' => 'تعيين',
            'status' => 'active',
        ]);
        $role->permissions()->sync(['admin_users.roles.assign']);
        $manager->roles()->attach($role->id);

        $target = $this->makeAdmin('target@zahab.local', 'analyst');
        $superRoleId = Role::query()->where('code', 'super_admin')->value('id');

        $this->withToken($this->tokenFor($manager))
            ->putJson("/api/v1/admin/staff/{$target->id}/roles", ['role_ids' => [$superRoleId]])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'super_grant_forbidden');
    }

    public function test_removing_super_from_the_only_super_role_is_blocked(): void
    {
        $super = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        $role = Role::query()->where('code', 'super_admin')->firstOrFail();

        $this->expectException(RbacLockException::class);
        $this->expectExceptionMessage('آخر حامل');

        app(RbacLockService::class)->syncRolePermissions($super, $role, ['dashboard.overview.read']);
    }

    private function makeAdmin(string $email, ?string $roleCode = null): AdminUser
    {
        $admin = AdminUser::query()->create([
            'email' => $email,
            'password' => 'password12345',
            'display_name' => $email,
            'status' => 'active',
        ]);

        if ($roleCode) {
            $admin->roles()->attach(Role::query()->where('code', $roleCode)->firstOrFail()->id);
        }

        return $admin;
    }

    private function tokenFor(AdminUser $admin, string $password = 'password12345'): string
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'email' => $admin->email,
            'password' => $password,
        ])->assertOk()->json('data.access_token');
    }
}
