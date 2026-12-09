@extends('layouts.admin')

@section('title', __('admin.nav.coupons'))
@section('heading', __('admin.nav.coupons'))
@section('subtitle', 'إدارة كوبونات الخصم والحملات الترويجية وتحليلات الاستخدام والتكلفة')

@section('content')
<div class="grid-3">
    <div class="kpi-card"><span class="kpi-card__label">الكوبونات الفعالة</span><div class="kpi-card__value">{{ $analytics['active_coupons'] }}</div></div>
    <div class="kpi-card"><span class="kpi-card__label">إجمالي مرات الاستخدام</span><div class="kpi-card__value">{{ $analytics['total_usages'] }}</div></div>
    <div class="kpi-card"><span class="kpi-card__label">تكلفة الخصومات الممنوحة</span><div class="kpi-card__value">{{ $analytics['total_discount_cost'] }} <span class="unit">ر.س</span></div></div>
</div>

<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">إنشاء كوبون خصم / حملة ترويجية</h2>
    <form method="POST" action="{{ route('admin.coupons.store') }}">
        @csrf
        <div class="form-grid">
            <div class="form-field"><label>رمز الكوبون *</label><input class="form-control" name="code" placeholder="ZAHAB20" required></div>
            <div class="form-field"><label>اسم العرض</label><input class="form-control" name="name_ar"></div>
            <div class="form-field"><label>الحملة الترويجية</label><input class="form-control" name="campaign_name"></div>
            <div class="form-field">
                <label>نوع الخصم *</label>
                <select class="form-control" name="discount_type"><option value="fixed">مبلغ ثابت (ر.س)</option><option value="percent">نسبة مئوية %</option></select>
            </div>
            <div class="form-field"><label>قيمة الخصم *</label><input class="form-control" type="number" step="0.01" name="discount_value" required></div>
            <div class="form-field"><label>الحد الأقصى للخصم (ر.س)</label><input class="form-control" type="number" step="0.01" name="max_discount_sar"></div>
            <div class="form-field"><label>الحد الأدنى للطلب (ر.س)</label><input class="form-control" type="number" step="0.01" name="min_order_sar" value="0"></div>
            <div class="form-field">
                <label>نوع الخدمة المستهدفة</label>
                <select class="form-control" name="service_type">
                    <option value="">الكل</option>
                    @foreach (\App\Enums\ServiceType::cases() as $st)
                        <option value="{{ $st->value }}">{{ $st->labelAr() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-field">
                <label>المنطقة المستهدفة</label>
                <select class="form-control" name="service_area_id"><option value="">كل المناطق</option>@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name_ar }}</option>@endforeach</select>
            </div>
            <div class="form-field"><label>تاريخ البداية</label><input class="form-control" type="date" name="starts_at"></div>
            <div class="form-field"><label>تاريخ النهاية</label><input class="form-control" type="date" name="ends_at"></div>
            <div class="form-field"><label>الحد الأقصى للاستخدام</label><input class="form-control" type="number" name="max_uses"></div>
            <div class="form-field"><label>لكل عميل</label><input class="form-control" type="number" name="max_uses_per_customer" value="1"></div>
        </div>
        <button class="btn btn-primary" type="submit">إنشاء الكوبون</button>
    </form>
</div>

<div class="panel">
    <div class="table-wrap">
        <table class="zh-table">
            <thead><tr><th>الرمز</th><th>الحملة</th><th>الخصم</th><th>الاستخدامات</th><th>التكلفة</th><th>الصلاحية</th><th>الحالة</th><th>الإجراءات</th></tr></thead>
            <tbody>
            @forelse ($coupons as $cp)
                <tr>
                    <td><code>{{ $cp->code }}</code></td>
                    <td>{{ $cp->campaign_name ?? $cp->name_ar ?? '—' }}</td>
                    <td>{{ $cp->discount_value }} {{ $cp->discount_type === 'percent' ? '%' : 'ر.س' }}</td>
                    <td>{{ $cp->usages_count }} {{ $cp->max_uses ? '/ '.$cp->max_uses : '' }}</td>
                    <td class="money">{{ number_format((float)($cp->usages_sum_discount_sar ?? 0), 2) }} ر.س</td>
                    <td>{{ $cp->starts_at?->toDateString() ?? '—' }} ← {{ $cp->ends_at?->toDateString() ?? '∞' }}</td>
                    <td><span class="chip {{ $cp->active ? 'chip-done' : 'chip-cancel' }}">{{ $cp->active ? 'فعال' : 'معطل' }}</span></td>
                    <td style="display:flex;gap:6px;">
                        <form method="POST" action="{{ route('admin.coupons.toggle', $cp) }}">@csrf<button class="btn btn-sm btn-ghost" type="submit">{{ $cp->active ? 'تعطيل' : 'تفعيل' }}</button></form>
                        <form method="POST" action="{{ route('admin.coupons.destroy', $cp) }}" data-confirm="{{ __('admin.common.confirm_sensitive') }}">@csrf @method('DELETE')<button class="btn btn-sm btn-danger" type="submit">أرشفة</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-state">لا توجد كوبونات</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">{{ $coupons->links() }}</div>
</div>
@endsection
