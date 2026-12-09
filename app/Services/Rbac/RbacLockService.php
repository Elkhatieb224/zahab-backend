<?php

namespace App\Services\Rbac;

use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class RbacLockService
{
    public function __construct(
        private readonly PermissionResolver $permissions,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<int>  $roleIds
     */
    public function assignRoles(AdminUser $actor, AdminUser $target, array $roleIds): void
    {
        if ($actor->is($target)) {
            throw new RbacLockException('self_role_assignment', 'لا يمكنك تعديل أدوارك بنفسك.');
        }

        $this->assertCan($actor, 'admin_users.roles.assign');

        $roleIds = array_values(array_unique(array_map('intval', $roleIds)));
        $roles = Role::query()->with('permissions')->whereIn('id', $roleIds)->get();

        if ($roles->count() !== count($roleIds)) {
            throw new RbacLockException('unknown_role', 'دور غير موجود.');
        }

        $grantsSuper = $this->collectionGrantsSuper($roles);
        $targetHasSuper = $this->holdsActiveSuper($target);

        if ($grantsSuper && ! $targetHasSuper && ! $this->permissions->has($actor, PermissionResolver::SUPER)) {
            throw new RbacLockException(
                'super_grant_forbidden',
                'منح system.super يتطلب أن تملكها.',
                403,
            );
        }

        if ($targetHasSuper && ! $grantsSuper && $this->isLastActiveSuper($target)) {
            throw new RbacLockException(
                'last_super_admin',
                'لا يمكن سحب صلاحية مدير النظام من آخر حامل نشط.',
            );
        }

        DB::transaction(function () use ($actor, $target, $roleIds): void {
            $before = $target->roles()->pluck('roles.id')->map(fn ($id) => (int) $id)->all();
            $target->roles()->sync($roleIds);
            $this->permissions->bust($target);

            $this->audit->log(
                action: 'admin.roles.assign',
                entityType: 'admin_user',
                entityId: (string) $target->id,
                before: ['role_ids' => $before],
                after: ['role_ids' => $roleIds],
                actorAdminId: $actor->id,
            );
        });
    }

    public function disable(AdminUser $actor, AdminUser $target, ?string $reason = null): void
    {
        if ($actor->is($target)) {
            throw new RbacLockException('self_disable', 'لا يمكنك تعطيل حسابك.');
        }

        $this->assertCan($actor, 'admin_users.disable');

        if ($this->isLastActiveSuper($target)) {
            throw new RbacLockException(
                'last_super_admin',
                'لا يمكن تعطيل آخر حامل نشط لصلاحية مدير النظام.',
            );
        }

        DB::transaction(function () use ($actor, $target, $reason): void {
            $before = ['status' => $target->status, 'token_version' => $target->token_version];

            $target->forceFill([
                'status' => 'disabled',
                'token_version' => (int) $target->token_version + 1,
            ])->save();

            $target->tokens()->delete();
            $this->permissions->bust($target);

            $this->audit->log(
                action: 'admin.disable',
                entityType: 'admin_user',
                entityId: (string) $target->id,
                before: $before,
                after: ['status' => 'disabled', 'token_version' => $target->token_version],
                reason: $reason,
                actorAdminId: $actor->id,
            );
        });
    }

    /**
     * @param  list<string>  $permissionCodes
     */
    public function syncRolePermissions(AdminUser $actor, Role $role, array $permissionCodes): void
    {
        $this->assertCan($actor, 'roles.write');

        $permissionCodes = array_values(array_unique($permissionCodes));
        $known = Permission::query()->whereIn('code', $permissionCodes)->pluck('code')->all();

        if (count($known) !== count($permissionCodes)) {
            throw new RbacLockException('unknown_permission', 'صلاحية غير معرّفة.');
        }

        $role->loadMissing('permissions');
        $roleHasSuper = $role->permissions->contains(fn ($permission) => $permission->code === PermissionResolver::SUPER);
        $grantsSuper = in_array(PermissionResolver::SUPER, $permissionCodes, true);

        if ($grantsSuper && ! $roleHasSuper && ! $this->permissions->has($actor, PermissionResolver::SUPER)) {
            throw new RbacLockException(
                'super_grant_forbidden',
                'منح system.super يتطلب أن تملكها.',
                403,
            );
        }

        if ($roleHasSuper && ! $grantsSuper && $this->strippingRoleWouldLeaveNoSuper($role)) {
            throw new RbacLockException(
                'last_super_admin',
                'لا يمكن سحب صلاحية مدير النظام من آخر حامل نشط.',
            );
        }

        DB::transaction(function () use ($actor, $role, $permissionCodes): void {
            $before = $role->permissions()->pluck('code')->all();
            $role->permissions()->sync($permissionCodes);

            $memberIds = $role->admins()->pluck('admin_users.id');
            foreach ($memberIds as $adminId) {
                $this->permissions->bust((int) $adminId);
            }

            $this->audit->log(
                action: 'role.permissions.sync',
                entityType: 'role',
                entityId: (string) $role->id,
                before: ['permissions' => $before],
                after: ['permissions' => $permissionCodes],
                actorAdminId: $actor->id,
            );
        });
    }

    private function assertCan(AdminUser $actor, string $permission): void
    {
        if (! $this->permissions->has($actor, $permission)) {
            throw new RbacLockException('forbidden', 'ليست لديك صلاحية هذا الإجراء.', 403);
        }
    }

    private function holdsActiveSuper(AdminUser $admin): bool
    {
        if ($admin->status !== 'active') {
            return false;
        }

        return $admin->roles()
            ->where('roles.status', 'active')
            ->whereHas('permissions', fn ($query) => $query->where('permissions.code', PermissionResolver::SUPER))
            ->exists();
    }

    private function isLastActiveSuper(AdminUser $admin): bool
    {
        if (! $this->holdsActiveSuper($admin)) {
            return false;
        }

        $ids = $this->activeSuperIds();

        return count($ids) === 1 && $ids[0] === (int) $admin->id;
    }

    /**
     * @return list<int>
     */
    private function activeSuperIds(): array
    {
        return AdminUser::query()
            ->where('status', 'active')
            ->whereHas('roles', function ($query): void {
                $query->where('roles.status', 'active')
                    ->whereHas('permissions', fn ($permissions) => $permissions->where('permissions.code', PermissionResolver::SUPER));
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Role>  $roles
     */
    private function collectionGrantsSuper($roles): bool
    {
        return $roles->contains(function (Role $role): bool {
            return $role->status === 'active'
                && $role->permissions->contains(fn ($permission) => $permission->code === PermissionResolver::SUPER);
        });
    }

    private function strippingRoleWouldLeaveNoSuper(Role $role): bool
    {
        $holderIds = $this->activeSuperIds();

        if ($holderIds === []) {
            return false;
        }

        $stillCovered = AdminUser::query()
            ->where('status', 'active')
            ->whereIn('id', $holderIds)
            ->whereHas('roles', function ($query) use ($role): void {
                $query->where('roles.id', '!=', $role->id)
                    ->where('roles.status', 'active')
                    ->whereHas('permissions', fn ($permissions) => $permissions->where('permissions.code', PermissionResolver::SUPER));
            })
            ->exists();

        return ! $stillCovered;
    }
}
