<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function edit(Request $request): View
    {
        /** @var AdminUser $admin */
        $admin = auth('admin')->user();
        $admin->load('roles');

        return view('admin.profile.edit', [
            'admin' => $admin,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => [
                'required',
                'email',
                'max:190',
                Rule::unique('admin_users', 'email')->ignore($admin->id),
            ],
        ]);

        $before = [
            'display_name' => $admin->display_name,
            'email' => $admin->email,
        ];

        $admin->display_name = trim($validated['display_name']);
        $admin->email = strtolower(trim($validated['email']));
        $admin->save();

        $this->audit->log(
            action: 'admin.profile.updated',
            entityType: 'admin_user',
            entityId: (string) $admin->id,
            before: $before,
            after: [
                'display_name' => $admin->display_name,
                'email' => $admin->email,
            ],
            actorAdminId: $admin->id,
        );

        return back()->with('status', 'تم تحديث بيانات الحساب بنجاح.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:128', 'confirmed'],
        ]);

        if (! Hash::check($validated['current_password'], (string) $admin->password_hash)) {
            return back()->withErrors([
                'current_password' => 'كلمة المرور الحالية غير صحيحة.',
            ]);
        }

        $admin->password = $validated['password'];
        $admin->save();

        $this->audit->log(
            action: 'admin.password.updated',
            entityType: 'admin_user',
            entityId: (string) $admin->id,
            actorAdminId: $admin->id,
        );

        return back()->with('status', 'تم تغيير كلمة المرور بنجاح.');
    }
}
