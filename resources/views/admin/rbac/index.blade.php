@extends('layouts.admin')

@section('title', __('admin.nav.rbac'))
@section('heading', __('admin.nav.rbac'))
@section('subtitle', 'إدارة الموظفين الإداريين والأدوار ومصفوفة الصلاحيات وسجل الدخول')

@php
    $moduleLabels = [
        'addresses' => 'العناوين',
        'admin_users' => 'الموظفون الإداريون',
        'areas' => 'مناطق التغطية',
        'audit' => 'سجل المراجعة',
        'bank_accounts' => 'الحسابات البنكية',
        'captains' => 'السائقون',
        'chat' => 'المحادثات',
        'commissions' => 'العمولات',
        'content' => 'المحتوى والعروض',
        'coupons' => 'الكوبونات والعروض',
        'customers' => 'العملاء',
        'dashboard' => 'لوحة التحكم',
        'deductions' => 'الخصومات',
        'disputes' => 'الشكاوى والنزاعات',
        'drivers' => 'شؤون السائقين',
        'earnings' => 'أرباح السائقين',
        'expenses' => 'المصروفات التشغيلية',
        'finance' => 'الإدارة المالية',
        'invoices' => 'الفواتير',
        'kyc' => 'توثيق السائقين',
        'notifications' => 'الإشعارات',
        'offers' => 'العروض والمزايدات',
        'orders' => 'الطلبات',
        'payments' => 'المدفوعات',
        'payouts' => 'الصرف والتحويلات',
        'policies' => 'سياسات المنصة',
        'pricing' => 'إعدادات التسعير',
        'ratings' => 'التقييمات والجودة',
        'refunds' => 'الاستردادات',
        'reports' => 'التقارير',
        'rewards' => 'المكافآت والخصومات',
        'roles' => 'الأدوار والصلاحيات',
        'service_areas' => 'مناطق التغطية',
        'settings' => 'إعدادات النظام',
        'settlements' => 'التسويات المالية',
        'subscriptions' => 'الاشتراكات والباقات',
        'system' => 'النظام الأعلى',
        'tickets' => 'تذاكر الدعم',
        'vehicles' => 'المركبات',
        'wallets' => 'المحافظ',
        'withdrawals' => 'طلبات السحب',
    ];

    $actionLabels = [
        'read' => 'عرض',
        'view' => 'عرض',
        'list' => 'عرض',
        'create' => 'إنشاء',
        'store' => 'إضافة',
        'write' => 'تعديل وإضافة',
        'update' => 'تعديل',
        'edit' => 'تعديل',
        'delete' => 'حذف',
        'destroy' => 'حذف',
        'disable' => 'تعطيل',
        'enable' => 'تفعيل',
        'activate' => 'تفعيل',
        'suspend' => 'إيقاف',
        'invite' => 'دعوة وإضافة',
        'approve' => 'اعتماد',
        'reject' => 'رفض',
        'review' => 'مراجعة',
        'verify' => 'توثيق',
        'decide' => 'اتخاذ قرار',
        'assign' => 'تعيين',
        'reassign' => 'إعادة تعيين',
        'cancel' => 'إلغاء',
        'export' => 'تصدير',
        'manage' => 'إدارة كاملة',
        'publish' => 'نشر',
        'send' => 'إرسال',
        'broadcast' => 'إرسال جماعي',
        'reply' => 'الرد',
        'close' => 'إغلاق',
        'escalate' => 'تصعيد',
        'resolve' => 'حل وإغلاق',
        'process' => 'معالجة وتنفيذ',
        'execute' => 'تنفيذ',
        'refund' => 'استرداد',
        'mark_paid' => 'تعليم كمدفوع',
        'payout' => 'تنفيذ الصرف',
        'reverse' => 'قيد عكسي',
        'adjust' => 'تسوية رصيد',
        'override' => 'تجاوز الصلاحيات',
        'roles' => 'الأدوار',
        'commercial' => 'التجارية',
        'finance' => 'المالية',
        'drivers' => 'السائقين',
        'settlements' => 'التسويات',
        'ledger' => 'الدفتر المالي',
        'expenses' => 'المصروفات',
        'deductions' => 'الخصومات',
        'rules' => 'القواعد',
        'plans' => 'الباقات',
        'renew' => 'تجديد',
        'banners' => 'البنرات الإعلانية',
        'coupons' => 'الكوبونات',
        'legal' => 'النصوص القانونية',
        'deletion' => 'طلبات حذف الحساب',
        'phone' => 'رقم الجوال',
        'change' => 'تغيير',
        'overview' => 'ملخص عام',
        'contracts' => 'العقود',
        'shifts' => 'الورديات',
        'violations' => 'المخالفات',
        'templates' => 'القوالب',
        'void' => 'إبطال',
        'force_status' => 'تغيير الحالة قسرياً',
        'force_offline' => 'إخراج قسري من الاتصال',
        'notes' => 'الملاحظات',
        'reconcile' => 'مطابقة مالية',
        'hide' => 'إخفاء',
        'grant' => 'منح',
        'super' => 'صلاحيات كاملة للنظام',
    ];

    $translatePermission = function ($perm) use ($moduleLabels, $actionLabels): string {
        if (! empty($perm->name_ar) && preg_match('/\p{Arabic}/u', $perm->name_ar)) {
            return $perm->name_ar;
        }
        $parts = explode('.', (string) $perm->code);
        $modKey = $parts[0] ?? '';
        $modLabel = $moduleLabels[$modKey] ?? $modKey;
        $rest = array_slice($parts, 1);
        $translatedRest = array_map(fn ($p) => $actionLabels[$p] ?? $p, $rest);

        return trim(implode(' — ', array_filter($translatedRest)) . ' (' . $modLabel . ')');
    };

    $staffStatusLabels = [
        'active' => ['label' => 'نشط', 'class' => 'chip-done'],
        'disabled' => ['label' => 'معطل', 'class' => 'chip-cancel'],
        'suspended' => ['label' => 'موقوف', 'class' => 'chip-cancel'],
    ];

    $loginEventLabels = [
        'login_success' => ['label' => 'تسجيل دخول ناجح', 'class' => 'chip-done'],
        'login_failed' => ['label' => 'محاولة دخول فاشلة', 'class' => 'chip-cancel'],
        'logout' => ['label' => 'تسجيل خروج', 'class' => 'chip-selected'],
    ];
@endphp

@section('content')
<div class="tab-bar" data-client-tabs>
    <a class="tab-link {{ $tab === 'staff' ? 'is-active' : '' }}" data-tab-target="staff" href="{{ route('admin.rbac.index', ['tab' => 'staff']) }}">الموظفون الإداريون ({{ $admins->count() }})</a>
    <a class="tab-link {{ $tab === 'roles' ? 'is-active' : '' }}" data-tab-target="roles" href="{{ route('admin.rbac.index', ['tab' => 'roles']) }}">الأدوار ومصفوفة الصلاحيات ({{ $roles->count() }})</a>
    <a class="tab-link {{ $tab === 'logins' ? 'is-active' : '' }}" data-tab-target="logins" href="{{ route('admin.rbac.index', ['tab' => 'logins']) }}">سجل دخول الموظفين</a>
</div>

<div data-tab-panel="staff" @if ($tab !== 'staff') hidden @endif>
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">إضافة موظف إداري جديد</h2>
            <p class="panel__subtitle">أنشئ حساباً جديداً واختر دوراً أو أكثر للموظف من البطاقات أدناه</p>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.rbac.staff.store') }}">
        @csrf
        <div class="form-grid">
            <div class="form-field"><label>الاسم الكامل *</label><input class="form-control" name="display_name" placeholder="مثلاً: محمد العتيبي" required></div>
            <div class="form-field"><label>البريد الإلكتروني *</label><input class="form-control" type="email" name="email" placeholder="name@zahab.sa" required></div>
            <div class="form-field"><label>كلمة المرور (10 أحرف على الأقل) *</label><input class="form-control" type="password" name="password" minlength="10" required></div>
        </div>

        <div class="form-field" style="margin-top:12px;">
            <label style="margin-bottom:8px;display:block;">تحديد الأدوار *</label>
            <div style="display:flex;flex-wrap:wrap;gap:8px;">
                @foreach ($roles as $r)
                    <label style="display:inline-flex;align-items:center;gap:8px;padding:8px 14px;border:1px solid var(--zh-line);border-radius:10px;background:var(--zh-bg);cursor:pointer;font-size:13px;font-weight:700;">
                        <input type="checkbox" name="role_ids[]" value="{{ $r->id }}">
                        <span>{{ $r->name_ar }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div style="margin-top:14px;">
            <button class="btn btn-primary" type="submit">إنشاء حساب الموظف</button>
        </div>
    </form>
</div>

<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">قائمة الموظفين الإداريين وتخصيص الأدوار</h2>
    <div class="table-wrap">
        <table class="zh-table">
            <thead><tr><th>الموظف</th><th>البريد الإلكتروني</th><th>الأدوار</th><th>الحالة</th><th>آخر دخول</th><th>تحديث الأدوار / الحالة</th></tr></thead>
            <tbody>
            @foreach ($admins as $ad)
                @php $st = $staffStatusLabels[$ad->status] ?? ['label' => $ad->status, 'class' => 'chip-waiting']; @endphp
                <tr>
                    <td><strong>{{ $ad->display_name }}</strong></td>
                    <td dir="ltr">{{ $ad->email }}</td>
                    <td>
                        @foreach ($ad->roles as $r)
                            <span class="chip chip-selected">{{ $r->name_ar }}</span>
                        @endforeach
                    </td>
                    <td><span class="chip {{ $st['class'] }}">{{ $st['label'] }}</span></td>
                    <td>{{ $ad->last_login_at?->diffForHumans() ?? '—' }}</td>
                    <td>
                        <div class="table-actions">
                            <form method="POST" action="{{ route('admin.rbac.staff.roles', $ad) }}" class="table-actions__inline">
                                @csrf
                                <select class="form-control form-control--sm" name="role_ids[]" style="width:160px;">
                                    @foreach ($roles as $r)
                                        <option value="{{ $r->id }}" @selected($ad->roles->contains('id', $r->id))>{{ $r->name_ar }}</option>
                                    @endforeach
                                </select>
                                <button class="btn btn-sm btn-ghost" type="submit">تعيين</button>
                            </form>
                            <form method="POST" action="{{ route('admin.rbac.staff.toggle', $ad) }}" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
                                @csrf
                                <button class="btn btn-sm {{ $ad->status === 'active' ? 'btn-danger' : 'btn-success' }}" type="submit">{{ $ad->status === 'active' ? 'تعطيل' : 'تفعيل' }}</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
</div>

<div data-tab-panel="roles" @if ($tab !== 'roles') hidden @endif>
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">إنشاء دور جديد</h2>
            <p class="panel__subtitle">أدخل اسم الدور بالعربية وحدد الصلاحيات المطلوبة لكل قسم</p>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.rbac.roles.store') }}">
        @csrf
        <div class="form-grid">
            <div class="form-field">
                <label>اسم الدور *</label>
                <input class="form-control" name="name_ar" placeholder="مثلاً: مدير عمليات منطقة" required>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:12px;margin:14px 0;">
            @foreach ($permissionsByModule as $module => $perms)
                @php $modAr = $moduleLabels[$module] ?? $module; @endphp
                <div style="border:1px solid var(--zh-line);border-radius:12px;padding:12px;background:var(--zh-bg);">
                    <strong style="display:block;margin-bottom:8px;font-size:13px;color:var(--zh-primary-deep);">{{ $modAr }}</strong>
                    @foreach ($perms as $perm)
                        <label style="display:flex;align-items:center;gap:6px;font-size:12.5px;margin-bottom:5px;cursor:pointer;">
                            <input type="checkbox" name="permissions[]" value="{{ $perm->code }}">
                            <span>{{ $translatePermission($perm) }}</span>
                        </label>
                    @endforeach
                </div>
            @endforeach
        </div>
        <button class="btn btn-primary" type="submit">إنشاء الدور وتفعيل صلاحياته</button>
    </form>
</div>

@foreach ($roles as $role)
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">{{ $role->name_ar }}</h2>
            <p class="panel__subtitle">{{ $role->admins_count }} موظف · {{ $role->permissions->count() }} صلاحية</p>
        </div>
    </div>
    @if ($role->code !== 'super_admin')
        <form method="POST" action="{{ route('admin.rbac.roles.permissions', $role) }}">
            @csrf
            <input type="hidden" name="name_ar" value="{{ $role->name_ar }}">
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px;">
                @foreach ($permissionsByModule->flatten() as $perm)
                    <label style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;background:var(--zh-bg);padding:6px 10px;border-radius:8px;border:1px solid var(--zh-line);cursor:pointer;">
                        <input type="checkbox" name="permissions[]" value="{{ $perm->code }}" @checked($role->permissions->contains('code', $perm->code))>
                        <span>{{ $translatePermission($perm) }}</span>
                    </label>
                @endforeach
            </div>
            <button class="btn btn-sm btn-primary" type="submit">حفظ صلاحيات الدور</button>
        </form>
    @else
        <p style="font-size:13px;color:var(--zh-ink-2);">مدير النظام الأعلى يملك جميع الصلاحيات بشكل محمي ولا يمكن تقليصه.</p>
    @endif
</div>
@endforeach
</div>

<div data-tab-panel="logins" @if ($tab !== 'logins') hidden @endif>
<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">سجل دخول وخروج الموظفين الإداريين</h2>
    <div class="table-wrap">
        <table class="zh-table">
            <thead><tr><th>الموظف</th><th>البريد الإلكتروني</th><th>الحدث</th><th>عنوان IP</th><th>الوقت</th></tr></thead>
            <tbody>
            @forelse ($loginLogs as $lg)
                @php $ev = $loginEventLabels[$lg->event] ?? ['label' => $lg->event, 'class' => 'chip-waiting']; @endphp
                <tr>
                    <td>{{ $lg->admin?->display_name ?? '—' }}</td>
                    <td dir="ltr">{{ $lg->email }}</td>
                    <td><span class="chip {{ $ev['class'] }}">{{ $ev['label'] }}</span></td>
                    <td dir="ltr">{{ $lg->ip_address }}</td>
                    <td dir="ltr">{{ $lg->created_at?->format('Y-m-d H:i:s') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-state">لا توجد سجلات دخول بعد</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
</div>
@endsection
