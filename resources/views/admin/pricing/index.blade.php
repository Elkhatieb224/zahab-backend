@extends('layouts.admin')

@section('title', __('admin.nav.pricing'))
@section('heading', __('admin.nav.pricing'))
@section('subtitle', 'إدارة قواعد التسعير والعمولات حسب المنطقة ونوع الخدمة مع حفظ سجل تاريخي وعدم تغيير الطلبات السابقة')

@php
    $serviceTypes = \App\Enums\ServiceType::cases();
    $serviceLabels = collect($serviceTypes)->mapWithKeys(fn ($s) => [$s->value => $s->labelAr()])->all();
@endphp

@section('content')
<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">إضافة قاعدة تسعير جديدة</h2>
    <form method="POST" action="{{ route('admin.pricing.store') }}">
        @csrf
        <div class="form-grid">
            <div class="form-field"><label>اسم القاعدة (عربي) *</label><input class="form-control" name="name_ar" required></div>
            <div class="form-field">
                <label>المنطقة (فارغ = عام)</label>
                <select class="form-control" name="service_area_id">
                    <option value="">كل المناطق (قاعدة عامة)</option>
                    @foreach ($areas as $a)
                        <option value="{{ $a->id }}">{{ $a->name_ar }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-field">
                <label>نوع الخدمة</label>
                <select class="form-control" name="service_type">
                    <option value="">كل الخدمات</option>
                    @foreach ($serviceTypes as $st)
                        <option value="{{ $st->value }}">{{ $st->labelAr() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-field"><label>سعر الكيلومتر (ر.س) *</label><input class="form-control" type="number" step="0.01" min="0" name="price_per_km_sar" value="2.50" required></div>
            <div class="form-field"><label>رسوم الطلب الثابتة (ر.س) *</label><input class="form-control" type="number" step="0.01" min="0" name="min_delivery_fee_sar" value="15.00" required></div>
            <div class="form-field"><label>رسوم الخدمة (ر.س)</label><input class="form-control" type="number" step="0.01" name="service_fee_sar" value="0"></div>
            <div class="form-field">
                <label>نوع عمولة المنصة (للمستقلين)</label>
                <select class="form-control" name="platform_commission_type">
                    <option value="percent">نسبة مئوية %</option>
                    <option value="fixed">مبلغ ثابت (ر.س)</option>
                </select>
            </div>
            <div class="form-field"><label>قيمة العمولة *</label><input class="form-control" type="number" step="0.01" name="platform_commission_value" value="15" required></div>
            <div class="form-field"><label>رسوم الطلبات الخاصة</label><input class="form-control" type="number" step="0.01" name="special_order_fee_sar" value="0"></div>
            <div class="form-field"><label>رسوم أوقات الذروة</label><input class="form-control" type="number" step="0.01" name="peak_hour_fee_sar" value="0"></div>
            <div class="form-field"><label>الحد الأدنى للطلب</label><input class="form-control" type="number" step="0.01" name="min_order_value_sar" value="0"></div>
            <div class="form-field"><label>الحد الأقصى للطلب</label><input class="form-control" type="number" step="0.01" name="max_order_value_sar"></div>
            <div class="form-field"><label>تاريخ بدء التطبيق</label><input class="form-control" type="date" name="effective_from" value="{{ now()->toDateString() }}"></div>
            <div class="form-field"><label>تاريخ الانتهاء</label><input class="form-control" type="date" name="effective_to"></div>
        </div>
        <label style="font-size:13px;margin-inline-end:12px;"><input type="checkbox" name="suggested_pricing_enabled" value="1" checked> تفعيل السعر المقترح</label>
        <button class="btn btn-primary" type="submit">حفظ قاعدة التسعير</button>
    </form>
</div>

@foreach ($rules as $rule)
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">{{ $rule->name_ar }} <span class="chip {{ $rule->is_active ? 'chip-done' : 'chip-cancel' }}">v{{ $rule->version }} · {{ $rule->is_active ? 'فعال' : 'معطل' }}</span></h2>
            <p class="panel__subtitle">المنطقة: {{ $rule->serviceArea?->name_ar ?? 'الكل' }} · الخدمة: {{ $rule->service_type ? ($serviceLabels[$rule->service_type] ?? $rule->service_type) : 'كل الخدمات' }} · بدء التطبيق: {{ $rule->effective_from?->toDateString() }}</p>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.pricing.update', $rule) }}" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
        @csrf
        <div class="form-grid">
            <div class="form-field"><label>سعر الكيلومتر (ر.س)</label><input class="form-control" type="number" step="0.01" min="0" name="price_per_km_sar" value="{{ $rule->price_per_km_sar }}" required></div>
            <div class="form-field"><label>رسوم الطلب الثابتة (ر.س)</label><input class="form-control" type="number" step="0.01" min="0" name="min_delivery_fee_sar" value="{{ $rule->min_delivery_fee_sar }}" required></div>
            <div class="form-field"><label>رسوم الخدمة</label><input class="form-control" type="number" step="0.01" name="service_fee_sar" value="{{ $rule->service_fee_sar }}"></div>
            <div class="form-field">
                <label>نوع العمولة</label>
                <select class="form-control" name="platform_commission_type">
                    <option value="percent" @selected($rule->platform_commission_type === 'percent')>نسبة %</option>
                    <option value="fixed" @selected($rule->platform_commission_type === 'fixed')>ثابت</option>
                </select>
            </div>
            <div class="form-field"><label>قيمة العمولة</label><input class="form-control" type="number" step="0.01" name="platform_commission_value" value="{{ $rule->platform_commission_value }}" required></div>
            <div class="form-field"><label>سبب التعديل (إلزامي) *</label><input class="form-control" name="reason" placeholder="تعديل موسمي / تحديث السياسة..." required></div>
        </div>
        <label style="font-size:13px;margin-inline-end:12px;"><input type="checkbox" name="is_active" value="1" @checked($rule->is_active)> القاعدة فعالة</label>
        <label style="font-size:13px;margin-inline-end:12px;"><input type="checkbox" name="suggested_pricing_enabled" value="1" @checked($rule->suggested_pricing_enabled ?? true)> تفعيل السعر المقترح</label>
        <button class="btn btn-sm btn-primary" type="submit">تحديث القاعدة (إصدار نسخة جديدة)</button>
    </form>

    @if ($rule->histories->isNotEmpty())
        <details style="margin-top:12px;font-size:12.5px;">
            <summary style="cursor:pointer;color:var(--zh-primary-deep);font-weight:700;">سجل الإصدارات التاريخية ({{ $rule->histories->count() }})</summary>
            <table class="zh-table" style="margin-top:8px;">
                <thead><tr><th>الإصدار</th><th>المنفذ</th><th>السبب</th><th>التاريخ</th></tr></thead>
                <tbody>
                @foreach ($rule->histories as $h)
                    <tr>
                        <td>v{{ $h->version }}</td>
                        <td>{{ $h->changedBy?->display_name ?? '—' }}</td>
                        <td>{{ $h->reason ?? '—' }}</td>
                        <td>{{ $h->created_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </details>
    @endif
</div>
@endforeach
@endsection
