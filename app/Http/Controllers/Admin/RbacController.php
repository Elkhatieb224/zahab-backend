<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLoginLog;
use App\Models\AdminPermissionOverride;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Audit\AuditLogger;
use App\Services\Rbac\PermissionResolver;
use App\Services\Rbac\RbacLockException;
use App\Services\Rbac\RbacLockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RbacController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->string('tab')->toString() ?: 'staff';

        $admins = AdminUser::query()->with(['roles', 'permissionOverrides'])->orderBy('id')->get();
        $roles = Role::query()->with('permissions')->withCount('admins')->orderBy('id')->get();
        $permissionsByModule = Permission::query()->orderBy('module')->orderBy('code')->get()->groupBy('module');
        $loginLogs = AdminLoginLog::query()->with('admin')->latest('id')->limit(50)->get();

        return view('admin.rbac.index', compact('tab', 'admins', 'roles', 'permissionsByModule', 'loginLogs'));
    }

    public function storeStaff(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:admin_users,email'],
            'password' => ['required', 'string', 'min:10'],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
        ]);

        $admin = AdminUser::query()->create([
            'display_name' => $data['display_name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'status' => 'active',
        ]);

        $admin->roles()->sync($data['role_ids']);

        $audit->log(
            action: 'admin_user.create',
            entityType: 'admin_user',
            entityId: (string) $admin->id,
            after: ['email' => $admin->email, 'display_name' => $admin->display_name, 'role_ids' => $data['role_ids']],
            actorAdminId: (int) auth('admin')->id(),
        );

        return back()->with('status', 'تم إنشاء حساب الموظف الإداري وتعيين الأدوار بنجاح.');
    }

    public function updateStaffRoles(Request $request, AdminUser $staff, RbacLockService $locks): RedirectResponse
    {
        $data = $request->validate([
            'role_ids' => ['required', 'array'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
        ]);

        $actor = auth('admin')->user();

        try {
            $locks->assignRoles($actor, $staff, $data['role_ids']);
        } catch (RbacLockException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تحديث أدوار الموظف الإداري.');
    }

    public function toggleStaffStatus(AdminUser $staff, RbacLockService $locks, AuditLogger $audit): RedirectResponse
    {
        $actor = auth('admin')->user();

        if ($staff->status === 'active') {
            try {
                $locks->disable($actor, $staff);
            } catch (RbacLockException $e) {
                return back()->withErrors($e->getMessage());
            }

            return back()->with('status', 'تم تعطيل حساب الموظف وإبطال جلساته.');
        }

        $staff->update(['status' => 'active', 'locked_until' => null, 'failed_login_count' => 0]);
        $audit->log('admin_user.activate', 'admin_user', (string) $staff->id, actorAdminId: (int) $actor->id);

        return back()->with('status', 'تم تفعيل حساب الموظف.');
    }

    public function storeOverride(Request $request, AdminUser $staff, PermissionResolver $resolver, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'permission_code' => ['required', 'exists:permissions,code'],
            'effect' => ['required', 'in:allow,deny'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        AdminPermissionOverride::query()->updateOrCreate(
            ['admin_user_id' => $staff->id, 'permission_code' => $data['permission_code']],
            [
                'effect' => $data['effect'],
                'reason' => $data['reason'],
                'created_by' => (int) auth('admin')->id(),
            ]
        );

        $resolver->bust($staff);
        $audit->log('admin_user.override', 'admin_user', (string) $staff->id, after: $data, reason: $data['reason'], actorAdminId: (int) auth('admin')->id());

        return back()->with('status', 'تم تطبيق استثناء الصلاحية (قاعدة المنع مقدّمة على السماح).');
    }

    public function storeRole(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:64', 'alpha_dash', 'unique:roles,code'],
            'name_ar' => ['required', 'string', 'max:120'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'exists:permissions,code'],
        ]);

        $code = ! empty($data['code'])
            ? strtolower($data['code'])
            : 'role_' . strtolower(\Illuminate\Support\Str::random(8));

        $role = Role::query()->create([
            'code' => $code,
            'name_ar' => $data['name_ar'],
            'status' => 'active',
        ]);

        $role->permissions()->sync($data['permissions'] ?? []);

        $audit->log('role.create', 'role', (string) $role->id, after: ['code' => $role->code, 'permissions' => $data['permissions'] ?? []], actorAdminId: (int) auth('admin')->id());

        return back()->with('status', 'تم إنشاء الدور الديناميكي الجديد وتخصيص صلاحياته.');
    }

    public function updateRolePermissions(Request $request, Role $role, RbacLockService $locks): RedirectResponse
    {
        $data = $request->validate([
            'name_ar' => ['required', 'string', 'max:120'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'exists:permissions,code'],
        ]);

        $role->update(['name_ar' => $data['name_ar']]);

        try {
            $locks->syncRolePermissions(auth('admin')->user(), $role, $data['permissions'] ?? []);
        } catch (RbacLockException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تحديث صلاحيات الدور بنجاح.');
    }
}
