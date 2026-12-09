@extends('layouts.admin')

@section('title', __('admin.nav.quality'))
@section('heading', __('admin.nav.quality'))
@section('subtitle', 'مراجعة التقييمات ومراقبة التقييمات المنخفضة والاعتراضات وسجل الجودة')

@section('content')
<div class="grid-4">
    <div class="kpi-card"><span class="kpi-card__label">متوسط التقييم العام</span><div class="kpi-card__value">{{ $stats['avg_overall'] }} <span class="unit">/ 5</span></div></div>
    <div class="kpi-card"><span class="kpi-card__label">إجمالي التقييمات</span><div class="kpi-card__value">{{ $stats['total_ratings'] }}</div></div>
    <div class="kpi-card"><span class="kpi-card__label">التقييمات المنخفضة (≤ {{ $stats['threshold'] }})</span><div class="kpi-card__value">{{ $stats['low_ratings'] }}</div></div>
    <div class="kpi-card"><span class="kpi-card__label">التقييمات المخفية/المسيئة</span><div class="kpi-card__value">{{ $stats['hidden_ratings'] }}</div></div>
</div>

<div class="panel">
    <form class="filters" method="GET" action="{{ route('admin.quality.index') }}">
        <label style="display:flex;align-items:center;gap:6px;font-size:13px;"><input type="checkbox" name="low_only" value="1" @checked(request()->boolean('low_only'))> التقييمات المنخفضة فقط</label>
        <label style="display:flex;align-items:center;gap:6px;font-size:13px;"><input type="checkbox" name="hidden_only" value="1" @checked(request()->boolean('hidden_only'))> المخفية فقط</label>
        <button class="btn btn-primary" type="submit">تصفية</button>
    </form>

    <table class="zh-table">
        <thead><tr><th>الطلب</th><th>السائق</th><th>النجوم</th><th>التعليق</th><th>الحالة</th><th>الإشراف والاعتراض</th></tr></thead>
        <tbody>
        @forelse ($ratings as $r)
            <tr>
                <td>#{{ \Illuminate\Support\Str::substr($r->order?->public_id ?? '', -6) }}</td>
                <td>{{ $r->order?->assignment?->captain?->captain?->full_name ?? '—' }}</td>
                <td><strong>{{ $r->stars }} / 5</strong></td>
                <td>{{ $r->comment ?? '—' }}</td>
                <td><span class="chip {{ $r->hidden_at ? 'chip-cancel' : 'chip-done' }}">{{ $r->hidden_at ? 'مخفي' : 'ظاهر' }}</span></td>
                <td>
                    <form method="POST" action="{{ route('admin.quality.moderate', $r) }}" style="display:flex;gap:4px;">
                        @csrf
                        <button class="btn btn-sm btn-ghost" name="action" value="{{ $r->hidden_at ? 'unhide' : 'hide' }}" type="submit">{{ $r->hidden_at ? 'إظهار' : 'إخفاء كمسيء' }}</button>
                        <button class="btn btn-sm btn-success" name="action" value="accept_appeal" type="submit">قبول اعتراض</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="empty-state">لا توجد تقييمات مسجلة</td></tr>
        @endforelse
        </tbody>
    </table>
    <div class="pagination-wrap">{{ $ratings->links() }}</div>
</div>
@endsection
