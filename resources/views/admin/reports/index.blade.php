@extends('layouts.admin')

@section('title', __('admin.nav.reports'))
@section('heading', __('admin.nav.reports'))
@section('subtitle', 'مركز التقارير المالية والتشغيلية وتقارير أداء السائقين مع التصدير إلى CSV / Excel والطباعة وحفظ الفلاتر')

@section('content')
<div class="panel">
    <form class="filters" method="GET" action="{{ route('admin.reports.index') }}">
        <input type="hidden" name="tab" value="{{ $tab }}" data-sync-tab-input>
        <input class="form-control" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
        <input class="form-control" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
        <select class="form-control" name="driver_type">
            <option value="">كل أنواع السائقين</option>
            <option value="company" @selected(($filters['driver_type'] ?? '') === 'company')>سائقو الشركة</option>
            <option value="independent" @selected(($filters['driver_type'] ?? '') === 'independent')>السائقون المستقلون</option>
        </select>
        <select class="form-control" name="service_area_id">
            <option value="">كل المناطق</option>
            @foreach ($areas as $a)<option value="{{ $a->id }}" @selected((string)($filters['service_area_id'] ?? '') === (string)$a->id)>{{ $a->name_ar }}</option>@endforeach
        </select>
        <button class="btn btn-primary" type="submit">تطبيق الفلاتر</button>
        <a class="btn btn-ghost" data-sync-tab-export href="{{ route('admin.reports.export', array_merge($filters, ['type' => $tab, 'format' => 'csv'])) }}">تصدير CSV</a>
        <a class="btn btn-ghost" data-sync-tab-export href="{{ route('admin.reports.export', array_merge($filters, ['type' => $tab, 'format' => 'excel'])) }}">تصدير Excel</a>
        <button class="btn btn-ghost" type="button" onclick="window.print()">طباعة / PDF</button>
    </form>

    <form method="POST" action="{{ route('admin.reports.filters.save') }}" style="display:flex;gap:8px;align-items:center;">
        @csrf
        <input type="hidden" name="report_type" value="{{ $tab }}" data-sync-tab-input>
        @foreach ($filters as $k => $v)
            @if ($v !== null && $v !== '')
                <input type="hidden" name="filters_json[{{ $k }}]" value="{{ $v }}">
            @endif
        @endforeach
        <input class="form-control" name="name" placeholder="حفظ الفلاتر الحالية كمفضلة..." style="max-width:260px;" required>
        <button class="btn btn-sm btn-ghost" type="submit">حفظ الفلتر</button>
        @foreach ($savedFilters as $sf)
            <a class="chip chip-selected" href="{{ route('admin.reports.index', array_merge(['tab' => $sf->report_type], $sf->filters_json ?? [])) }}">{{ $sf->name }}</a>
        @endforeach
    </form>
</div>

<div class="tab-bar" data-client-tabs>
    <a class="tab-link {{ $tab === 'financial' ? 'is-active' : '' }}" data-tab-target="financial" href="{{ route('admin.reports.index', array_merge($filters, ['tab' => 'financial'])) }}">التقارير المالية</a>
    <a class="tab-link {{ $tab === 'operational' ? 'is-active' : '' }}" data-tab-target="operational" href="{{ route('admin.reports.index', array_merge($filters, ['tab' => 'operational'])) }}">التقارير التشغيلية</a>
    <a class="tab-link {{ $tab === 'drivers' ? 'is-active' : '' }}" data-tab-target="drivers" href="{{ route('admin.reports.index', array_merge($filters, ['tab' => 'drivers'])) }}">تقارير السائقين والمقارنة</a>
</div>

<div data-tab-panel="financial" @if ($tab !== 'financial') hidden @endif>
<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">الملخص المحاسبي (مع فصل المشتريات عن الإيرادات)</h2>
    <table class="zh-table">
        <thead><tr><th>البند المحاسبي</th><th>القيمة (ر.س)</th></tr></thead>
        <tbody>
            <tr><td>إجمالي المدفوعات الإلكترونية المحصلة من العملاء</td><td class="money">{{ $financial['ledger']['electronic_payments'] }} ر.س</td></tr>
            <tr><td>إيرادات رسوم التوصيل</td><td class="money">{{ $financial['ledger']['delivery_fees'] }} ر.س</td></tr>
            <tr><td>عمولات المنصة</td><td class="money">{{ $financial['ledger']['platform_commissions'] }} ر.س</td></tr>
            <tr><td>قيمة المشتريات (عهدة — لا تُحسب كإيراد للمنصة)</td><td class="money">{{ $financial['ledger']['purchases_pass_through'] }} ر.س</td></tr>
            <tr><td>مستحقات السائقين المستقلين</td><td class="money">{{ $financial['ledger']['independent_driver_dues'] }} ر.س</td></tr>
            <tr><td>تعويضات سائقي زهاب (الشركة)</td><td class="money">{{ $financial['ledger']['company_driver_compensation'] }} ر.س</td></tr>
            <tr><td>المدفوعات المصروفة للسائقين</td><td class="money">{{ $financial['ledger']['driver_payouts'] }} ر.س</td></tr>
            <tr><td>المكافآت المرحلة</td><td class="money">{{ $financial['ledger']['rewards'] }} ر.س</td></tr>
            <tr><td>الخصومات المرحلة</td><td class="money">{{ $financial['ledger']['deductions'] }} ر.س</td></tr>
            <tr><td>الاستردادات للعملاء</td><td class="money">{{ $financial['ledger']['refunds'] }} ر.س</td></tr>
            <tr><td>المصروفات التشغيلية</td><td class="money">{{ $financial['ledger']['operational_expenses'] }} ر.س</td></tr>
            <tr><td><strong>صافي النتائج المالية للمنصة</strong></td><td class="money"><strong>{{ $financial['ledger']['net_platform_result'] }} ر.س</strong></td></tr>
        </tbody>
    </table>
</div>
</div>

<div data-tab-panel="operational" @if ($tab !== 'operational') hidden @endif>
<div class="grid-4">
    <div class="kpi-card"><span class="kpi-card__label">إجمالي الطلبات</span><div class="kpi-card__value">{{ $operational['total_orders'] }}</div></div>
    <div class="kpi-card"><span class="kpi-card__label">المكتملة ({{ $operational['completion_rate'] }}%)</span><div class="kpi-card__value">{{ $operational['completed_orders'] }}</div></div>
    <div class="kpi-card"><span class="kpi-card__label">متوسط وقت التنفيذ</span><div class="kpi-card__value">{{ $operational['avg_fulfillment_minutes'] }} <span class="unit">دقيقة</span></div></div>
    <div class="kpi-card"><span class="kpi-card__label">المتأخرة (&gt; 60 د)</span><div class="kpi-card__value">{{ $operational['delayed_orders'] }}</div></div>
</div>
@php
    $serviceLabels = [
        'storeOrder' => 'اطلب من محل',
        'deliverItem' => 'وصّل غرض',
        'gasWater' => 'الغاز والمياه',
        'carPeople' => 'نقل أفراد',
        'carGoods' => 'نقل أغراض',
        'carRental' => 'تأجير سيارة',
        'grocery' => 'بقالة ومقاضي',
        'restaurant' => 'مطاعم',
        'pharmacy' => 'صيدلية',
        'parcel' => 'توصيل طرد',
        'errand' => 'مشوار خاص',
        'shopping' => 'مقاضي',
        'ride' => 'مشوار',
    ];
@endphp
<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">توزيع الطلبات حسب الخدمة</h2>
    <table class="zh-table">
        <thead><tr><th>الخدمة</th><th>عدد الطلبات</th><th>إجمالي التوصيل</th></tr></thead>
        <tbody>
        @forelse ($operational['by_service'] as $row)
            <tr><td>{{ $serviceLabels[$row->service_type] ?? $row->service_type }}</td><td>{{ $row->total }}</td><td class="money">{{ number_format((float)($row->delivery_sar ?? 0), 2) }} ر.س</td></tr>
        @empty
            <tr><td colspan="3" class="empty-state">لا توجد طلبات في الفترة</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
</div>

<div data-tab-panel="drivers" @if ($tab !== 'drivers') hidden @endif>
<div class="grid-2">
    @foreach ($drivers['comparison'] as $type => $cmp)
        <div class="kpi-card">
            <span class="kpi-card__label">{{ $type === 'company' ? 'سائقو زهاب (الشركة)' : 'السائقون المستقلون' }}</span>
            <div class="kpi-card__value">{{ $cmp['count'] }} <span class="unit">سائق</span></div>
            <span class="kpi-card__hint">إجمالي الرحلات: {{ $cmp['trips'] }} · متوسط التقييم: {{ $cmp['avg_rating'] }}</span>
        </div>
    @endforeach
</div>
<div class="panel">
    <table class="zh-table">
        <thead><tr><th>السائق</th><th>النوع</th><th>المنطقة</th><th>المكتملة</th><th>نسبة الإتمام</th><th>التقييم</th><th>المكافآت</th><th>الخصومات</th><th>الرصيد</th></tr></thead>
        <tbody>
        @forelse ($drivers['rows'] as $row)
            <tr>
                <td><strong>{{ $row['full_name'] }}</strong></td>
                <td><span class="chip {{ $row['driver_type'] === 'company' ? 'chip-company' : 'chip-independent' }}">{{ $row['driver_type'] === 'company' ? 'شركة' : 'مستقل' }}</span></td>
                <td>{{ $row['area'] }}</td>
                <td>{{ $row['trips_count'] }}</td>
                <td>{{ $row['completion_rate'] }}%</td>
                <td>{{ $row['rating_avg'] }}</td>
                <td class="money">{{ $row['rewards_sar'] }}</td>
                <td class="money">{{ $row['deductions_sar'] }}</td>
                <td class="money">{{ $row['balance_sar'] }} ر.س</td>
            </tr>
        @empty
            <tr><td colspan="9" class="empty-state">لا توجد بيانات سائقين</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
</div>
@endsection
