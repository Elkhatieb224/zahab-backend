@extends('layouts.admin')

@section('title', __('admin.nav.subscriptions'))
@section('heading', __('admin.nav.subscriptions'))
@section('subtitle', 'إدارة باقات واشتراكات السائقين المرتبطة بسياسة الاشتراكات المعتمدة')

@php
    $subStatusLabels = [
        'active' => ['label' => 'فعّال', 'class' => 'chip-done'],
        'paused' => ['label' => 'متوقف مؤقتاً', 'class' => 'chip-waiting'],
        'expired' => ['label' => 'منتهي', 'class' => 'chip-cancel'],
        'cancelled' => ['label' => 'ملغي', 'class' => 'chip-cancel'],
    ];
@endphp

@section('content')
<div class="alert {{ $policyRules['enabled_for_company'] ? 'alert-warn' : 'alert-ok' }}">
    <strong>سياسة الاشتراكات المفعلة:</strong>
    للسائقين المستقلين: <strong>{{ $policyRules['enabled_for_independent'] ? 'مسموح' : 'معطل' }}</strong> ·
    لسائقي الشركة: <strong>{{ $policyRules['enabled_for_company'] ? 'مسموح' : 'غير مفروض/معطل' }}</strong> ·
    إلزامي: <strong>{{ $policyRules['mandatory'] ? 'نعم' : 'لا (اختياري)' }}</strong>.
    <span style="margin-inline-start:8px;">· <strong>قاعدة العمولة:</strong> في حال وجود باقة فعّالة لا يتم احتساب نسبة للتطبيق مقابل التوصيل ويُخصم مبلغ الضريبة فقط.</span>
    <a href="{{ route('admin.policies.index') }}" style="margin-inline-start:10px;text-decoration:underline;">تعديل السياسة</a>
</div>

@if ($expiringSoon->isNotEmpty())
<div class="alert alert-warn">تنبيه تجديد: يوجد <strong>{{ $expiringSoon->count() }}</strong> اشتراكات تنتهي خلال 7 أيام.</div>
@endif

<div class="grid-2">
    <div class="panel">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">إنشاء باقة اشتراك</h2>
                <p class="panel__subtitle">باقات شهرية أو مرنة تعفي السائق المشترك من عمولة التطبيق على التوصيل</p>
            </div>
        </div>
        <form method="POST" action="{{ route('admin.subscriptions.plans.store') }}">
            @csrf
            <div class="form-grid">
                <div class="form-field"><label>الرمز *</label><input class="form-control" name="code" placeholder="PRO-MONTHLY" required></div>
                <div class="form-field"><label>اسم الباقة *</label><input class="form-control" name="name_ar" placeholder="الباقة الشهرية للسائقين" required></div>
                <div class="form-field">
                    <label>الفئة المستهدفة</label>
                    <select class="form-control" name="driver_type">
                        <option value="independent">السائقون المستقلون</option>
                        <option value="company">سائقو الشركة</option>
                        <option value="all">الجميع</option>
                    </select>
                </div>
                <div class="form-field"><label>السعر (ر.س) *</label><input class="form-control" type="number" step="0.01" min="0" name="price_sar" required></div>
                <div class="form-field"><label>المدة (أيام) *</label><input class="form-control" type="number" min="1" name="duration_days" value="30" required></div>
                <div class="form-field"><label>الحد الأقصى للطلبات</label><input class="form-control" type="number" min="1" name="max_orders" placeholder="غير محدود"></div>
            </div>
            <div class="form-field"><label>المزايا (سطر لكل ميزة)</label><textarea class="form-control" name="features" rows="2" placeholder="إعفاء كامل من عمولة التطبيق على التوصيل (ضريبة فقط)"></textarea></div>
            <button class="btn btn-primary" type="submit">حفظ الباقة</button>
        </form>
    </div>

    <div class="panel">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">تفعيل اشتراك لسائق</h2>
                <p class="panel__subtitle">ابحث باسم السائق أو رقم الجوال واختر الباقة لتفعيلها فوراً</p>
            </div>
        </div>
        <form method="POST" action="{{ route('admin.subscriptions.subscribe') }}">
            @csrf
            <div class="form-field" style="margin-bottom:12px;">
                <label>اختيار السائق المعتمد *</label>
                <div class="driver-picker" data-driver-picker style="margin-top:4px;">
                    <div class="driver-picker__toolbar" style="margin-bottom:8px;">
                        <input type="search" class="form-control driver-picker__search" data-picker-search placeholder="ابحث باسم السائق أو رقم الجوال...">
                        <div class="driver-picker__pills">
                            <button type="button" class="driver-picker__pill is-active" data-picker-type="all">الكل</button>
                            <button type="button" class="driver-picker__pill" data-picker-type="independent">مستقل</button>
                            <button type="button" class="driver-picker__pill" data-picker-type="company">شركة</button>
                        </div>
                    </div>
                    <div class="driver-picker__list" style="max-height:175px;">
                        @forelse ($drivers as $d)
                            <label class="driver-picker__item" data-picker-row data-type="{{ $d->isCompanyDriver() ? 'company' : 'independent' }}" data-search="{{ $d->full_name }} {{ $d->user?->phone ?? '' }}">
                                <span class="driver-picker__item-main">
                                    <input type="radio" name="captain_user_id" value="{{ $d->user_id }}" required>
                                    <span>
                                        <strong style="display:block;font-size:13px;">{{ $d->full_name }}</strong>
                                        @if ($d->user?->phone)
                                            <span style="font-size:11.5px;color:var(--zh-ink-3);" dir="ltr">{{ $d->user->phone }}</span>
                                        @endif
                                    </span>
                                </span>
                                <span class="driver-picker__item-meta">
                                    <span class="chip {{ $d->isCompanyDriver() ? 'chip-company' : 'chip-independent' }}">{{ $d->isCompanyDriver() ? 'شركة' : 'مستقل' }}</span>
                                </span>
                            </label>
                        @empty
                            <div class="empty-state">لا يوجد سائقون معتمدون</div>
                        @endforelse
                        <div class="empty-state" data-picker-empty hidden>لا توجد نتائج مطابقة للبحث</div>
                    </div>
                </div>
            </div>

            <div class="form-grid">
                <div class="form-field">
                    <label>الباقة *</label>
                    <select class="form-control" name="plan_id" required>
                        @foreach ($plans as $p)
                            <option value="{{ $p->id }}">{{ $p->name_ar }} — {{ number_format((float)$p->price_sar, 2) }} ر.س / {{ $p->duration_days }} يوم</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label>مرجع الدفع (اختياري)</label>
                    <input class="form-control" name="payment_ref" placeholder="رقم الحوالة أو الفاتورة">
                </div>
            </div>
            <button class="btn btn-primary" type="submit">تفعيل الاشتراك</button>
        </form>
    </div>
</div>

<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">سجل اشتراكات السائقين</h2>
            <p class="panel__subtitle">متابعة الاشتراكات الفعّالة والمنتهية وتجديدها أو إيقافها</p>
        </div>
        <span class="chip chip-selected">الإجمالي: {{ $subscriptions->total() }} اشتراك</span>
    </div>
    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>السائق</th>
                <th>الباقة</th>
                <th>المبلغ المدفوع</th>
                <th>فترة الاشتراك</th>
                <th>الحالة</th>
                <th>الإجراءات</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($subscriptions as $sub)
                @php
                    $st = $subStatusLabels[$sub->status] ?? ['label' => $sub->status, 'class' => 'chip-waiting'];
                    $daysLeft = $sub->ends_at ? (int) now()->startOfDay()->diffInDays($sub->ends_at->startOfDay(), false) : null;
                @endphp
                <tr>
                    <td>
                        @if ($sub->captain)
                            <a href="{{ route('admin.captains.show', $sub->captain->user_id) }}" style="color:var(--zh-primary-deep);font-weight:700;text-decoration:none;">
                                {{ $sub->captain->full_name }}
                            </a>
                            <div style="font-size:11.5px;color:var(--zh-ink-3);">
                                {{ $sub->captain->isCompanyDriver() ? 'سائق شركة' : 'سائق مستقل' }}
                            </div>
                        @else
                            —
                        @endif
                    </td>
                    <td>
                        <strong>{{ $sub->plan?->name_ar ?? '—' }}</strong>
                        @if ($sub->status === 'active')
                            <div style="font-size:11.5px;color:#059669;font-weight:600;">عمولة التطبيق: 0% (ضريبة فقط)</div>
                        @endif
                    </td>
                    <td class="money">{{ number_format((float)$sub->paid_amount_sar, 2) }} ر.س</td>
                    <td>
                        <div>{{ $sub->starts_at?->toDateString() }} ← {{ $sub->ends_at?->toDateString() }}</div>
                        @if ($sub->status === 'active' && $daysLeft !== null)
                            <div style="font-size:11.5px;color:{{ $daysLeft <= 7 ? '#b45309' : 'var(--zh-ink-3)' }};">
                                {{ $daysLeft >= 0 ? "متبقي {$daysLeft} يوم" : 'منتهي الصلاحية' }}
                            </div>
                        @endif
                    </td>
                    <td><span class="chip {{ $st['class'] }}">{{ $st['label'] }}</span></td>
                    <td>
                        <div class="table-actions">
                            <form method="POST" action="{{ route('admin.subscriptions.renew', $sub) }}">
                                @csrf
                                <button class="btn btn-sm btn-primary" type="submit">تجديد</button>
                            </form>
                            <form method="POST" action="{{ route('admin.subscriptions.status', $sub) }}">
                                @csrf
                                <input type="hidden" name="status" value="{{ $sub->status === 'active' ? 'paused' : 'active' }}">
                                <button class="btn btn-sm {{ $sub->status === 'active' ? 'btn-danger' : 'btn-success' }}" type="submit">
                                    {{ $sub->status === 'active' ? 'إيقاف' : 'تفعيل' }}
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-state">لا توجد اشتراكات مسجلة</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">{{ $subscriptions->links() }}</div>
</div>
@endsection
