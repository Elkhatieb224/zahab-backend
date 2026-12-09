@extends('layouts.admin')

@section('title', 'ملف العميل: '.$customer->full_name)
@section('heading', 'ملف العميل: '.$customer->full_name)
@section('subtitle', 'ملخص مالي وتشغيلي كامل وإدارة الحساب والملاحظات الداخلية')

@php
    $accountStatusLabels = [
        'active' => ['label' => 'نشط', 'class' => 'chip-done'],
        'suspended' => ['label' => 'موقوف مؤقتاً', 'class' => 'chip-waiting'],
        'banned' => ['label' => 'محظور', 'class' => 'chip-cancel'],
    ];

    $orderStatusLabels = [
        'completed' => ['label' => 'مكتمل', 'class' => 'chip-done'],
        'delivered' => ['label' => 'تم التسليم', 'class' => 'chip-done'],
        'in_progress' => ['label' => 'قيد التنفيذ', 'class' => 'chip-progress'],
        'on_the_way' => ['label' => 'في الطريق', 'class' => 'chip-progress'],
        'picked_up' => ['label' => 'تم الاستلام', 'class' => 'chip-progress'],
        'accepted' => ['label' => 'مقبول', 'class' => 'chip-selected'],
        'waiting_offers' => ['label' => 'بانتظار العروض', 'class' => 'chip-waiting'],
        'pending' => ['label' => 'قيد الانتظار', 'class' => 'chip-waiting'],
        'cancelled' => ['label' => 'ملغى', 'class' => 'chip-cancel'],
    ];

    $serviceLabels = [
        'restaurant' => 'مطاعم',
        'grocery' => 'سوبرماركت ومقاضي',
        'pharmacy' => 'صيدلية',
        'parcel' => 'توصيل طرود',
        'errand' => 'مشوار خاص',
        'delivery' => 'توصيل',
    ];

    $disputeStatusLabels = [
        'open' => 'مفتوح',
        'in_progress' => 'قيد المعالجة',
        'escalated' => 'مصعّد للإدارة',
        'resolved' => 'تم الحل',
        'closed' => 'مغلق',
    ];

    $disputeIssueLabels = [
        'purchase_discrepancy' => 'فرق مطابقة فاتورة المشتريات',
        'billing' => 'مشكلة مالية / فواتير',
        'delivery_delay' => 'تأخر في التوصيل',
        'missing_item' => 'نقص في الطلب',
        'driver_behavior' => 'سلوك السائق',
        'payment' => 'مشكلة في الدفع',
        'refund' => 'طلب استرداد',
        'other' => 'أخرى',
    ];

    $accMeta = $accountStatusLabels[$customer->user->status] ?? ['label' => $customer->user->status, 'class' => 'chip-waiting'];
@endphp

@section('content')
<div class="grid-4">
    <div class="kpi-card">
        <span class="kpi-card__label">إجمالي الطلبات</span>
        <div class="kpi-card__value">{{ $summary['orders_total'] }}</div>
        <div class="kpi-card__hint">مكتمل: {{ $summary['orders_completed'] }} · ملغي: {{ $summary['orders_cancelled'] }}</div>
    </div>
    <div class="kpi-card">
        <span class="kpi-card__label">إجمالي المدفوعات</span>
        <div class="kpi-card__value">{{ $summary['total_paid_sar'] }} <span class="unit">ر.س</span></div>
        <div class="kpi-card__hint">المشتريات: {{ $summary['total_purchases_sar'] }} · التوصيل: {{ $summary['total_delivery_sar'] }} ر.س</div>
    </div>
    <div class="kpi-card">
        <span class="kpi-card__label">رصيد المحفظة</span>
        <div class="kpi-card__value">{{ $summary['wallet_balance_sar'] }} <span class="unit">ر.س</span></div>
        <div class="kpi-card__hint">كوبونات مستخدمة: {{ $summary['coupons_used'] }}</div>
    </div>
    <div class="kpi-card">
        <span class="kpi-card__label">حالة الحساب</span>
        <div class="kpi-card__value" style="font-size:18px;">
            <span class="chip {{ $accMeta['class'] }}">{{ $accMeta['label'] }}</span>
        </div>
        <div class="kpi-card__hint">{{ $customer->user->status_reason ?: 'لا يوجد سبب حظر/إيقاف' }}</div>
    </div>
</div>

<div class="grid-2">
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:14px;">إدارة حالة الحساب (تفعيل / إيقاف مؤقت / حظر)</h2>
        <form method="POST" action="{{ route('admin.customers.status', $customer) }}" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
            @csrf
            <div class="form-grid">
                <div class="form-field">
                    <label>الحالة الجديدة</label>
                    <select class="form-control" name="status" required>
                        <option value="active" @selected($customer->user->status === 'active')>نشط (تفعيل)</option>
                        <option value="suspended" @selected($customer->user->status === 'suspended')>إيقاف مؤقت</option>
                        <option value="banned" @selected($customer->user->status === 'banned')>حظر دائم</option>
                    </select>
                </div>
                <div class="form-field">
                    <label>السبب (إلزامي عند الإيقاف أو الحظر)</label>
                    <input class="form-control" type="text" name="reason" value="{{ $customer->user->status_reason }}" placeholder="توثيق السبب الإداري...">
                </div>
            </div>
            <button class="btn btn-danger" type="submit">تحديث حالة الحساب</button>
        </form>
    </div>

    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:14px;">تحديث بيانات الاتصال</h2>
        <form method="POST" action="{{ route('admin.customers.contact', $customer) }}">
            @csrf
            <div class="form-grid">
                <div class="form-field"><label>الاسم الكامل</label><input class="form-control" name="full_name" value="{{ $customer->full_name }}" required></div>
                <div class="form-field"><label>رقم الهاتف</label><input class="form-control" name="phone" value="{{ $customer->user->phone }}" required></div>
                <div class="form-field"><label>البريد الإلكتروني</label><input class="form-control" type="email" name="email" value="{{ $customer->user->email }}"></div>
            </div>
            <button class="btn btn-primary" type="submit">حفظ البيانات</button>
        </form>
    </div>
</div>

<div class="grid-2">
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:14px;">تسوية المحفظة</h2>
        <form method="POST" action="{{ route('admin.customers.wallet.adjust', $customer) }}" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
            @csrf
            <div class="form-grid">
                <div class="form-field">
                    <label>نوع الحركة</label>
                    <select class="form-control" name="direction" required>
                        <option value="credit">إيداع (إضافة رصيد)</option>
                        <option value="debit">خصم رصيد</option>
                    </select>
                </div>
                <div class="form-field"><label>المبلغ (ر.س)</label><input class="form-control" type="number" step="0.01" min="0.01" name="amount_sar" required></div>
                <div class="form-field"><label>السبب</label><input class="form-control" name="reason" required></div>
            </div>
            <button class="btn btn-primary" type="submit">تنفيذ الحركة</button>
        </form>
    </div>

    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:14px;">الملاحظات الداخلية</h2>
        <form method="POST" action="{{ route('admin.customers.notes', $customer) }}" style="margin-bottom:12px;">
            @csrf
            <div class="form-field"><textarea class="form-control" name="body" placeholder="أضف ملاحظة داخلية لفريق التشغيل..." required></textarea></div>
            <button class="btn btn-ghost" type="submit">إضافة ملاحظة</button>
        </form>
        @forelse ($customer->internalNotes as $note)
            <div style="padding:8px 10px;border-bottom:1px solid var(--zh-line);font-size:13px;">
                <div>{{ $note->body }}</div>
                <small style="color:var(--zh-ink-3)">{{ $note->author?->display_name ?? 'إدارة' }} · {{ $note->created_at?->format('Y-m-d H:i') }}</small>
            </div>
        @empty
            <p style="color:var(--zh-ink-3);font-size:13px;">لا توجد ملاحظات داخلية.</p>
        @endforelse
    </div>
</div>

<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">سجل الطلبات</h2>
    <div class="table-wrap">
        <table class="zh-table">
            <thead><tr><th>المعرف</th><th>الخدمة</th><th>الحالة</th><th>المشتريات</th><th>التوصيل</th><th>المدفوع</th><th>التاريخ</th></tr></thead>
            <tbody>
            @forelse ($customer->orders as $order)
                @php
                    $stMeta = $orderStatusLabels[$order->status] ?? ['label' => $order->status, 'class' => 'chip-selected'];
                @endphp
                <tr>
                    <td><a href="{{ route('admin.orders.show', $order) }}">#{{ \Illuminate\Support\Str::substr($order->public_id, -6) }}</a></td>
                    <td>{{ $serviceLabels[$order->service_type] ?? $order->service_type }}</td>
                    <td><span class="chip {{ $stMeta['class'] }}">{{ $stMeta['label'] }}</span></td>
                    <td class="money">{{ number_format((float)$order->purchases_amount_sar, 2) }} ر.س</td>
                    <td class="money">{{ number_format((float)$order->delivery_fee_sar, 2) }} ر.س</td>
                    <td class="money">{{ number_format((float)$order->total_paid_sar, 2) }} ر.س</td>
                    <td>{{ $order->created_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty-state">لا توجد طلبات</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="grid-2">
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">سجل المدفوعات وحركات المحفظة</h2>
        <table class="zh-table">
            <thead><tr><th>النوع</th><th>المبلغ</th><th>الوصف</th><th>التاريخ</th></tr></thead>
            <tbody>
            @forelse ($customer->walletTransactions as $wt)
                <tr>
                    <td><span class="chip {{ $wt->type === 'credit' ? 'chip-done' : 'chip-cancel' }}">{{ $wt->type === 'credit' ? 'إيداع' : 'خصم' }}</span></td>
                    <td class="money">{{ number_format((float)$wt->amount_sar, 2) }} ر.س</td>
                    <td>{{ $wt->title }} {{ $wt->subtitle ? '— '.$wt->subtitle : '' }}</td>
                    <td>{{ $wt->created_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="empty-state">لا توجد حركات محفظة</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">التقييمات والشكاوى والكوبونات</h2>
        <p style="font-size:13px;color:var(--zh-ink-2);">التقييمات المسجلة: <strong>{{ $ratings->count() }}</strong> · النزاعات: <strong>{{ $disputes->count() }}</strong> · التذاكر: <strong>{{ $customer->user->supportTickets->count() }}</strong> · الإشعارات: <strong>{{ $customer->user->notifications->count() }}</strong></p>
        @foreach ($disputes as $d)
            <div style="padding:8px 0;border-bottom:1px solid var(--zh-line);">
                <a href="{{ route('admin.disputes.show', $d) }}">{{ $d->reference_number }}</a> — {{ $disputeIssueLabels[$d->issue_type] ?? $d->issue_type }} <span class="chip chip-waiting">{{ $disputeStatusLabels[$d->status] ?? $d->status }}</span>
            </div>
        @endforeach
    </div>
</div>
@endsection
