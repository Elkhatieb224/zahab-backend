<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_login_and_logout(): void
    {
        $response = $this->post('/admin/login', [
            'email' => 'admin@zahab.local',
            'password' => 'ChangeMe_LocalOnly_123!',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated('admin');

        $this->post('/admin/logout')->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_invalid_credentials_fail(): void
    {
        $this->post('/admin/login', [
            'email' => 'admin@zahab.local',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('admin');
    }

    public function test_disabled_admin_cannot_login(): void
    {
        AdminUser::query()->where('email', 'admin@zahab.local')->update(['status' => 'disabled']);

        $this->post('/admin/login', [
            'email' => 'admin@zahab.local',
            'password' => 'ChangeMe_LocalOnly_123!',
        ])->assertSessionHasErrors('email');
    }

    public function test_admin_api_login_returns_token(): void
    {
        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@zahab.local',
            'password' => 'ChangeMe_LocalOnly_123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonStructure(['data' => ['access_token', 'admin']]);
    }

    public function test_api_login_errors_use_the_error_envelope(): void
    {
        $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@zahab.local',
            'password' => 'wrong-password',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_credentials')
            ->assertJsonStructure(['error' => ['code', 'message']]);
    }

    public function test_five_failed_logins_lock_the_account_and_write_audit(): void
    {
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/api/v1/admin/auth/login', [
                'email' => 'admin@zahab.local',
                'password' => 'wrong-password',
            ])->assertUnauthorized()
                ->assertJsonPath('error.code', 'invalid_credentials');
        }

        $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@zahab.local',
            'password' => 'wrong-password',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'account_locked');

        $admin = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        $this->assertTrue($admin->isLocked());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.lock',
            'entity_type' => 'admin_user',
            'entity_id' => (string) $admin->id,
        ]);
    }

    public function test_me_returns_permissions_and_old_token_fails_after_version_bump(): void
    {
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@zahab.local',
            'password' => 'ChangeMe_LocalOnly_123!',
        ])->assertOk()->json('data.access_token');

        $this->withToken($token)
            ->getJson('/api/v1/admin/me')
            ->assertOk()
            ->assertJsonPath('data.admin.email', 'admin@zahab.local')
            ->assertJsonPath('data.permissions.0', 'system.super');

        $admin = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        $admin->increment('token_version');

        $this->withToken($token)
            ->getJson('/api/v1/admin/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'token_revoked');
    }

    public function test_logout_revokes_the_access_token(): void
    {
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@zahab.local',
            'password' => 'ChangeMe_LocalOnly_123!',
        ])->json('data.access_token');

        $this->withToken($token)
            ->postJson('/api/v1/admin/auth/logout')
            ->assertOk();

        $this->withToken($token)
            ->getJson('/api/v1/admin/me')
            ->assertUnauthorized();
    }

    public function test_missing_permission_returns_required_permission(): void
    {
        $admin = AdminUser::query()->create([
            'email' => 'nobody@zahab.local',
            'password' => 'password12345',
            'display_name' => 'Nobody',
            'status' => 'active',
        ]);

        $token = $this->postJson('/api/v1/admin/auth/login', [
            'email' => $admin->email,
            'password' => 'password12345',
        ])->json('data.access_token');

        $this->withToken($token)
            ->getJson('/api/v1/admin/orders')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden')
            ->assertJsonPath('error.required_permission', 'orders.read');
    }
}
