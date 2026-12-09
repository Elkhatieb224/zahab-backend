@extends('layouts.admin')

@section('title', __('admin.nav.wallets'))
@section('heading', __('admin.nav.wallets'))
@section('subtitle', 'إدارة محافظ العملاء مع فصل كامل عن مستحقات السائقين وإيرادات المنصة')

@section('content')
<div class="grid-4">
    <div class="kpi-card"><span class="kpi-card__label">إجمالي أرصدة العملاء</span><div class="kpi-card__value">{{ $totals['total_balance'] }} <span class="unit">ر.س</span></div></div>
    <div class="kpi-card"><span class="kpi-card__label">إجمالي الإيداعات</span><div class="kpi-card__value">{{ $totals['total_credits'] }} <span class="unit">ر.س</span></div></div>
    <div class="kpi-card"><span class="kpi-card__label">إجمالي الخصومات</span><div class="kpi-card__value">{{ $totals['total_debits'] }} <span class="unit">ر.س</span></div></div>
    <div class="kpi-card"><span class="kpi-card__label">حد التسوية الفردية</span><div class="kpi-card__value">{{ number_format($maxAdjustment, 2) }} <span class="unit">ر.س</span></div></div>
</div>

<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">إيداع أو خصم تسوية محفظة عميل</h2>
    <form method="POST" action="{{ route('admin.wallets.adjust') }}" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
        @csrf
        <div class="form-grid">
            <div class="form-field">
                <label>العميل *</label>
                <select class="form-control" name="customer_user_id" required>
                    @foreach ($customers as $c)
                        <option value="{{ $c->user_id }}">{{ $c->full_name }} ({{ $c->user?->phone }})</option>
                    @endforeach
                </select>
            </div>
            <div class="form-field">
                <label>الاتجاه *</label>
                <select class="form-control" name="direction"><option value="credit">إيداع (Credit)</option><option value="debit">خصم (Debit)</option></select>
            </div>
            <div class="form-field"><label>المبلغ (الحد الأقصى {{ $maxAdjustment }} ر.س) *</label><input class="form-control" type="number" step="0.01" min="0.01" max="{{ $maxAdjustment }}" name="amount_sar" required></div>
            <div class="form-field"><label>السبب الموثق *</label><input class="form-control" name="reason" required></div>
        </div>
        <button class="btn btn-primary" type="submit">تنفيذ وتوثيق في الدفتر المالي</button>
    </form>
</div>

<div class="grid-2">
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">أرصدة المحافظ ({{ $totals['accounts_count'] }})</h2>
        <table class="zh-table">
            <thead><tr><th>العميل</th><th>الهاتف</th><th>الرصيد</th></tr></thead>
            <tbody>
            @forelse ($wallets as $w)
                <tr>
                    <td>{{ $w->customer?->customer?->full_name ?? '—' }}</td>
                    <td dir="ltr">{{ $w->customer?->phone ?? '—' }}</td>
                    <td class="money">{{ number_format((float)$w->balance_sar, 2) }} ر.س</td>
                </tr>
            @empty
                <tr><td colspan="3" class="empty-state">لا توجد محافظ</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="pagination-wrap">{{ $wallets->links() }}</div>
    </div>

    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">سجل حركات المحفظة</h2>
        <table class="zh-table">
            <thead><tr><th>العميل</th><th>النوع</th><th>المبلغ</th><th>الوصف</th><th>التاريخ</th></tr></thead>
            <tbody>
            @forelse ($transactions as $tx)
                <tr>
                    <td>{{ $tx->customer?->customer?->full_name ?? '—' }}</td>
                    <td><span class="chip {{ $tx->type === 'credit' ? 'chip-done' : 'chip-cancel' }}">{{ $tx->type }}</span></td>
                    <td class="money">{{ number_format((float)$tx->amount_sar, 2) }} ر.س</td>
                    <td>{{ $tx->title }}</td>
                    <td>{{ $tx->created_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-state">لا توجد حركات</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="pagination-wrap">{{ $transactions->links() }}</div>
    </div>
</div>
@endsection
