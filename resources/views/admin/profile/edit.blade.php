@extends('layouts.admin')

@section('title', 'إدارة الحساب')
@section('heading', 'إدارة الحساب')
@section('subtitle', 'تعديل الاسم والبريد الإلكتروني وكلمة المرور')

@section('content')
<div class="grid-2">
    <div class="panel">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">البيانات الأساسية</h2>
                <p class="panel__subtitle">تحديث اسم العرض والبريد الإلكتروني لتسجيل الدخول</p>
            </div>
            <span class="chip chip-done">{{ $admin->status === 'active' ? 'حساب نشط' : $admin->status }}</span>
        </div>

        <form method="POST" action="{{ route('admin.profile.update') }}">
            @csrf
            <div class="form-field">
                <label for="display_name">الاسم</label>
                <input
                    id="display_name"
                    type="text"
                    name="display_name"
                    class="form-control"
                    value="{{ old('display_name', $admin->display_name) }}"
                    required
                    minlength="2"
                    maxlength="120"
                >
            </div>

            <div class="form-field">
                <label for="email">البريد الإلكتروني</label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    class="form-control"
                    value="{{ old('email', $admin->email) }}"
                    required
                    maxlength="190"
                    dir="ltr"
                >
            </div>

            <div class="form-field">
                <label>الأدوار المسندة</label>
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                    @forelse ($admin->roles as $role)
                        <span class="chip chip-selected">{{ $role->name ?? $role->code }}</span>
                    @empty
                        <span class="chip chip-waiting">لا توجد أدوار مسندة</span>
                    @endforelse
                </div>
            </div>

            @if ($admin->last_login_at)
                <p style="font-size:12px;color:var(--zh-ink-3);margin:0 0 14px;">
                    آخر تسجيل دخول: {{ $admin->last_login_at->format('Y-m-d H:i') }}
                </p>
            @endif

            <button type="submit" class="btn btn-primary">حفظ التعديلات</button>
        </form>
    </div>

    <div class="panel">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">تغيير كلمة المرور</h2>
                <p class="panel__subtitle">يجب إدخال كلمة المرور الحالية للتحقق قبل تعيين كلمة مرور جديدة</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.profile.password') }}">
            @csrf
            <div class="form-field">
                <label for="current_password">كلمة المرور الحالية</label>
                <input
                    id="current_password"
                    type="password"
                    name="current_password"
                    class="form-control"
                    required
                    autocomplete="current-password"
                >
            </div>

            <div class="form-field">
                <label for="password">كلمة المرور الجديدة</label>
                <input
                    id="password"
                    type="password"
                    name="password"
                    class="form-control"
                    required
                    minlength="8"
                    autocomplete="new-password"
                >
            </div>

            <div class="form-field">
                <label for="password_confirmation">تأكيد كلمة المرور الجديدة</label>
                <input
                    id="password_confirmation"
                    type="password"
                    name="password_confirmation"
                    class="form-control"
                    required
                    minlength="8"
                    autocomplete="new-password"
                >
            </div>

            <button type="submit" class="btn btn-primary">تحديث كلمة المرور</button>
        </form>
    </div>
</div>
@endsection
