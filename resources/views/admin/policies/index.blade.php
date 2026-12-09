@extends('layouts.admin')

@section('title', __('admin.nav.policies'))
@section('heading', __('admin.nav.policies'))
@section('subtitle', 'إدارة سياسات التطبيقات وتحديد الفئة المستهدفة وسجل الإصدارات وموافقات المستخدمين')

@php
    $audienceMeta = [
        'all' => ['label' => 'جميع التطبيقات', 'group' => 'all', 'class' => 'chip-selected'],
        'customers' => ['label' => 'تطبيق المستخدمين (العملاء)', 'group' => 'customers', 'class' => 'chip-done'],
        'drivers' => ['label' => 'تطبيق السائقين', 'group' => 'drivers', 'class' => 'chip-company'],
        'company_drivers' => ['label' => 'تطبيق السائقين (شركة)', 'group' => 'drivers', 'class' => 'chip-company'],
        'independent_drivers' => ['label' => 'تطبيق السائقين (مستقلون)', 'group' => 'drivers', 'class' => 'chip-independent'],
    ];

    $customersCount = $policies->filter(fn ($p) => ($audienceMeta[$p->target_audience]['group'] ?? 'all') === 'customers')->count();
    $driversCount = $policies->filter(fn ($p) => ($audienceMeta[$p->target_audience]['group'] ?? 'all') === 'drivers')->count();
    $allAppsCount = $policies->filter(fn ($p) => ($audienceMeta[$p->target_audience]['group'] ?? 'all') === 'all')->count();
@endphp

@section('content')
<div class="tab-bar" data-client-filter-tabs>
    <a class="tab-link is-active" href="#all" data-filter-value="all">الكل ({{ $policies->count() }})</a>
    <a class="tab-link" href="#customers" data-filter-value="customers">تطبيق المستخدمين ({{ $customersCount }})</a>
    <a class="tab-link" href="#drivers" data-filter-value="drivers">تطبيق السائقين ({{ $driversCount }})</a>
    <a class="tab-link" href="#shared" data-filter-value="shared">جميع التطبيقات ({{ $allAppsCount }})</a>
</div>

<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">قائمة السياسات (<span data-client-filter-count>{{ $policies->count() }}</span>)</h2>
            <p class="panel__subtitle">اضغط على "تحرير وإصدار نسخة" لتعديل نص السياسة أو تغيير التطبيق المستهدف</p>
        </div>
    </div>

    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>السياسة</th>
                <th>التطبيق المستهدف</th>
                <th>الإصدار الفعال</th>
                <th>الموافقات المسجلة</th>
                <th>الإجراء</th>
            </tr>
            </thead>
            <tbody data-client-filter-list>
            @forelse ($policies as $p)
                @php
                    $aud = $audienceMeta[$p->target_audience] ?? ['label' => 'جميع التطبيقات', 'group' => 'all', 'class' => 'chip-selected'];
                    $filterGroup = $aud['group'] === 'all' ? 'shared' : $aud['group'];
                @endphp
                <tr data-filter-category="{{ $filterGroup }}">
                    <td><strong>{{ $p->title_ar }}</strong></td>
                    <td><span class="chip {{ $aud['class'] }}">{{ $aud['label'] }}</span></td>
                    <td>
                        <strong>الإصدار {{ $p->currentVersion?->version_number ?? 1 }}</strong>
                        <span style="font-size:12px;color:var(--zh-ink-3);">({{ $p->versions_count }} نسخ)</span>
                    </td>
                    <td>{{ number_format((int) $p->acceptances_count) }} موافقة</td>
                    <td>
                        <a class="btn btn-sm btn-primary" href="{{ route('admin.policies.show', $p) }}">تحرير وإصدار نسخة</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-state">لا توجد سياسات مسجلة بعد</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="empty-state" data-client-filter-empty hidden>لا توجد سياسات ضمن هذا التصنيف</div>
</div>
@endsection
