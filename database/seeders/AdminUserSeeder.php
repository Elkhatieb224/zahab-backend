<?php

namespace Database\Seeders;

use App\Models\AdminScope;
use App\Models\AdminUser;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_BOOTSTRAP_EMAIL', 'admin@zahab.local');
        $password = env('ADMIN_BOOTSTRAP_PASSWORD');

        $generated = false;
        if (! is_string($password) || $password === '') {
            $password = Str::password(20);
            $generated = true;
        }

        $admin = AdminUser::query()->updateOrCreate(
            ['email' => $email],
            [
                'display_name' => 'Super Admin',
                'password_hash' => $password,
                'status' => 'active',
                'token_version' => 0,
                'failed_login_count' => 0,
                'locked_until' => null,
            ]
        );

        $role = Role::query()->where('code', 'super_admin')->firstOrFail();
        $admin->roles()->syncWithoutDetaching([$role->id]);

        AdminScope::query()->firstOrCreate(
            ['admin_user_id' => $admin->id, 'scope_type' => 'global'],
            ['city_id' => null]
        );

        if ($generated) {
            $this->command?->warn("Bootstrap admin password for {$email}: {$password}");
            $this->command?->warn('Store it securely. It will not be shown again.');
        } else {
            $this->command?->info("Bootstrap admin ready: {$email}");
        }
    }
}
