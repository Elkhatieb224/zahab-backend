@extends('layouts.admin')

@section('title', 'إشعارات لوحة التحكم')
@section('heading', 'إشعارات لوحة التحكم')
@section('subtitle', 'مركز تنبيهات الإدارة لمتابعة العمليات المعلقة والوصول المباشر لكل إشعار')

@php
    $categories = [
        null => ['label' => 'الكل', 'count' => $total],
        'dispute' => ['label' => 'النزاعات', 'count' => $counts['dispute'] ?? 0],
        'kyc' => ['label' => 'توثيق السائقين', 'count' => $counts['kyc'] ?? 0],
        'withdrawal' => ['label' => 'طلبات السحب', 'count' => $counts['withdrawal'] ?? 0],
        'ticket' => ['label' => 'تذاكر الدعم', 'count' => $counts['ticket'] ?? 0],
        'refund' => ['label' => 'الاستردادات', 'count' => $counts['refund'] ?? 0],
        'reward' => ['label' => 'المكافآت', 'count' => $counts['reward'] ?? 0],
        'purchase' => ['label' => 'مطابقة المشتريات', 'count' => $counts['purchase'] ?? 0],
    ];

    $severityMap = [
        'critical' => ['label' => 'عاجل', 'class' => 'chip-cancel'],
        'high' => ['label' => 'مهم', 'class' => 'chip-waiting'],
        'medium' => ['label' => 'متابعة', 'class' => 'chip-selected'],
        'info' => ['label' => 'تنبيه', 'class' => 'chip-done'],
    ];
@endphp

@section('content')
<div class="tab-bar" data-client-filter-tabs>
    @foreach ($categories as $key => $meta)
        <a
            href="{{ $key ? route('admin.alerts.index', ['category' => $key]) : route('admin.alerts.index') }}"
            data-filter-value="{{ $key ?: 'all' }}"
            class="tab-link {{ $activeCategory === $key ? 'is-active' : '' }}"
        >
            {{ $meta['label'] }}
            @if ($meta['count'] > 0)
                <span style="opacity:0.85;margin-inline-start:4px;">({{ $meta['count'] }})</span>
            @endif
        </a>
    @endforeach
</div>

<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">قائمة الإشعارات النشطة (<span data-client-filter-count>{{ count($alerts) }}</span>)</h2>
            <p class="panel__subtitle">اضغط على أي إشعار لعرض كافة تفاصيله والانتقال المباشر لاتخاذ الإجراء</p>
        </div>
    </div>

    <div class="empty-state" data-client-filter-empty @if (! empty($alerts)) hidden @endif>
        لا توجد إشعارات أو تنبيهات معلقة في هذا التصنيف حالياً.
    </div>

    @if (! empty($alerts))
        <div class="alert-feed" data-client-filter-list>
            @foreach ($alerts as $item)
                @php $sev = $severityMap[$item['severity']] ?? $severityMap['info']; @endphp
                <a href="{{ $item['alert_url'] }}" class="alert-feed__item" data-filter-category="{{ $item['category'] }}">
                    <div class="alert-feed__main">
                        <div class="alert-feed__top">
                            <span class="chip {{ $sev['class'] }}">{{ $sev['label'] }}</span>
                            <span class="chip chip-selected">{{ $item['category_label'] }}</span>
                            <span class="alert-feed__time">{{ $item['created_at']->diffForHumans() }}</span>
                        </div>
                        <strong class="alert-feed__title">{{ $item['title'] }}</strong>
                        <p class="alert-feed__summary">{{ $item['summary'] }}</p>
                    </div>
                    <span class="btn btn-sm btn-ghost">عرض التفاصيل</span>
                </a>
            @endforeach
        </div>
    @endif
</div>
@endsection
