@extends('layouts.admin')

@section('title', 'تذاكر الدعم')
@section('heading', 'تذاكر الدعم')
@section('subtitle', 'متابعة استفسارات وتذاكر العملاء والسائقين والرد عليها')

@php
    $statusLabels = [
        'open' => ['label' => 'مفتوحة', 'class' => 'chip-waiting'],
        'pending' => ['label' => 'قيد الانتظار', 'class' => 'chip-selected'],
        'resolved' => ['label' => 'محلولة', 'class' => 'chip-done'],
        'closed' => ['label' => 'مغلقة', 'class' => 'chip-done'],
    ];

    $sourceLabels = [
        'customer_app' => 'تطبيق العميل',
        'captain_app' => 'تطبيق السائق',
        'driver_app' => 'تطبيق السائق',
        'admin' => 'لوحة التحكم',
        'web' => 'الموقع الإلكتروني',
    ];
@endphp

@section('content')
<div class="panel">
    <form class="filters" method="GET">
        <select class="form-control" style="width:200px" name="status">
            <option value="">كل الحالات</option>
            @foreach ($statusLabels as $key => $meta)
                <option value="{{ $key }}" @selected(request('status') === $key)>{{ $meta['label'] }}</option>
            @endforeach
        </select>
        <button class="btn btn-primary" type="submit">تصفية</button>
    </form>

    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>المعرف</th>
                <th>المصدر</th>
                <th>صاحب التذكرة</th>
                <th>الموضوع</th>
                <th>الحالة</th>
                <th>إجراء</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($tickets as $ticket)
                @php
                    $st = $statusLabels[$ticket->status] ?? ['label' => $ticket->status, 'class' => 'chip-waiting'];
                    $src = $sourceLabels[$ticket->source] ?? $ticket->source;
                    $opener = $ticket->opener;
                    $openerName = $opener?->customerProfile?->full_name
                        ?? $opener?->captain?->full_name
                        ?? $opener?->phone;
                    $openerUrl = $opener
                        ? ($opener->actor_type === 'captain' ? route('admin.captains.show', $opener->id) : route('admin.customers.show', $opener->id))
                        : null;
                @endphp
                <tr>
                    <td><code>#{{ \Illuminate\Support\Str::substr($ticket->public_id, -6) }}</code></td>
                    <td><span class="chip chip-selected">{{ $src }}</span></td>
                    <td>
                        @if ($opener)
                            <a href="{{ $openerUrl }}" style="color:var(--zh-primary-deep);font-weight:700;text-decoration:none;">
                                {{ $openerName }}
                            </a>
                            @if ($opener->phone)
                                <div style="font-size:11.5px;color:var(--zh-ink-3);" dir="ltr">{{ $opener->phone }}</div>
                            @endif
                        @else
                            <span style="color:var(--zh-ink-3);">غير مسجل</span>
                        @endif
                    </td>
                    <td><strong>{{ $ticket->subject }}</strong></td>
                    <td><span class="chip {{ $st['class'] }}">{{ $st['label'] }}</span></td>
                    <td><a class="btn btn-sm btn-ghost" href="{{ route('admin.tickets.show', $ticket) }}">فتح</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-state">لا توجد تذاكر دعم حالياً</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">{{ $tickets->links() }}</div>
</div>
@endsection
