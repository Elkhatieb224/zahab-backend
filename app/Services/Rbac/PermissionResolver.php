<?php

namespace App\Services\Rbac;

use App\Models\AdminUser;
use Illuminate\Support\Facades\Cache;

class PermissionResolver
{
    public const SUPER = 'system.super';

    public const CACHE_TTL = 60;

    /**
     * Active-role grants, then overrides. Deny wins. system.super from a role
     * skips overrides and satisfies every permission check.
     *
     * @return list<string>
     */
    public function codesFor(AdminUser $admin): array
    {
        return Cache::remember($this->cacheKey((int) $admin->id), self::CACHE_TTL, function () use ($admin) {
            return $this->resolve((int) $admin->id);
        });
    }

    public function has(AdminUser $admin, string $code): bool
    {
        $codes = $this->codesFor($admin);

        if (in_array(self::SUPER, $codes, true)) {
            return true;
        }

        return in_array($code, $codes, true);
    }

    public function bust(AdminUser|int $admin): void
    {
        $id = $admin instanceof AdminUser ? (int) $admin->getKey() : $admin;
        Cache::forget($this->cacheKey($id));
    }

    /**
     * @return list<string>
     */
    private function resolve(int $adminId): array
    {
        $admin = AdminUser::query()->find($adminId);

        if (! $admin) {
            return [];
        }

        $admin->load(['roles.permissions', 'permissionOverrides']);

        $codes = [];
        foreach ($admin->roles as $role) {
            if ($role->status !== 'active') {
                continue;
            }
            foreach ($role->permissions as $permission) {
                $codes[$permission->code] = true;
            }
        }

        if (isset($codes[self::SUPER])) {
            return [self::SUPER];
        }

        $allows = [];
        $denies = [];
        foreach ($admin->permissionOverrides as $override) {
            if ($override->expires_at !== null && $override->expires_at->isPast()) {
                continue;
            }
            if ($override->effect === 'deny') {
                $denies[$override->permission_code] = true;
            } elseif ($override->effect === 'allow') {
                $allows[$override->permission_code] = true;
            }
        }

        foreach ($allows as $code => $_) {
            if (! isset($denies[$code])) {
                $codes[$code] = true;
            }
        }

        foreach ($denies as $code => $_) {
            unset($codes[$code]);
        }

        $resolved = array_keys($codes);
        sort($resolved);

        return $resolved;
    }

    private function cacheKey(int $adminId): string
    {
        return "admin_perms:{$adminId}";
    }
}
