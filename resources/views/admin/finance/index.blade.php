@extends('layouts.admin')

@section('title', __('admin.nav.finance'))
@section('heading', __('admin.nav.finance'))
@section('subtitle', 'الإدارة المالية المركزية — الدفتر المحاسبي، التسويات، الاستردادات، والمصروفات')

@php
    $ledgerCategoryLabels = [
        'delivery_fee' => 'رسوم التوصيل',
        'platform_commission' => 'عمولة المنصة',
        'purchases_escrow' => 'عهدة مشتريات',
        'purchases_passthrough' => 'عهدة مشتريات',
        'driver_reward' => 'مكافأة سائق',
        'driver_deduction' => 'خصم سائق',
        'driver_payout' => 'صرف مستحقات سائق',
        'company_driver_compensation' => 'تعويض سائق شركة',
        'refund' => 'استرداد مالي',
        'operational_expense' => 'مصروف تشغيلي',
        'wallet_credit' => 'إيداع محفظة',
        'wallet_debit' => 'خصم محفظة',
    ];

    $scopeLabels = [
        'platform' => 'المنصة',
        'escrow' => 'عهدة المشتريات',
        'purchases_passthrough' => 'عهدة المشتريات',
        'driver_independent' => 'سائق مستقل',
        'driver_company' => 'سائق شركة',
        'customer_wallet' => 'محفظة العميل',
    ];

    $settlementStatusLabels = [
        'draft' => ['label' => 'مسودة', 'class' => 'chip-waiting'],
        'pending_approval' => ['label' => 'بانتظار الاعتماد', 'class' => 'chip-waiting'],
        'pending_review' => ['label' => 'قيد المراجعة', 'class' => 'chip-waiting'],
        'approved' => ['label' => 'معتمدة — جاهزة للصرف', 'class' => 'chip-selected'],
        'paid' => ['label' => 'تم الصرف', 'class' => 'chip-done'],
        'rejected' => ['label' => 'مرفوضة', 'class' => 'chip-cancel'],
    ];

    $refundStatusLabels = [
        'pending' => ['label' => 'بانتظار المعالجة', 'class' => 'chip-waiting'],
        'processed' => ['label' => 'تم التنفيذ', 'class' => 'chip-done'],
        'rejected' => ['label' => 'مرفوض', 'class' => 'chip-cancel'],
    ];

    $refundDestLabels = [
        'wallet' => 'محفظة العميل',
        'original_method' => 'وسيلة الدفع الأصلية',
        'bank' => 'تحويل بنكي',
    ];
@endphp

@section('content')
{{-- Accounting Summary KPIs --}}
<div class="kpi-grid">
    <div class="kpi-card">
        <span class="kpi-card__label">إيرادات التوصيل</span>
        <div class="kpi-card__value">{{ $summary['delivery_fees'] }} <span class="unit">ر.س</span></div>
        <span class="kpi-card__hint">عمولات المنصة: {{ $summary['platform_commissions'] }} ر.س</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-card__label">قيمة المشتريات (عهدة — غير إيراد)</span>
        <div class="kpi-card__value">{{ $summary['purchases_pass_through'] }} <span class="unit">ر.س</span></div>
        <span class="kpi-card__hint">مفصولة محاسبياً عن إيرادات المنصة</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-card__label">مستحقات السائقين المستقلين</span>
        <div class="kpi-card__value">{{ $summary['independent_driver_dues'] }} <span class="unit">ر.س</span></div>
        <span class="kpi-card__hint">المصروف لهم: {{ $summary['driver_payouts'] }} ر.س</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-card__label">تعويضات سائقي زهاب (الشركة)</span>
        <div class="kpi-card__value">{{ $summary['company_driver_compensation'] }} <span class="unit">ر.س</span></div>
        <span class="kpi-card__hint">المكافآت: {{ $summary['rewards'] }} · الخصومات: {{ $summary['deductions'] }}</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-card__label">الاستردادات والمصروفات</span>
        <div class="kpi-card__value">{{ $summary['refunds'] }} <span class="unit">ر.س</span></div>
        <span class="kpi-card__hint">مصروفات تشغيلية: {{ $summary['operational_expenses'] }} ر.س</span>
    </div>
</div>

{{-- Cash Payment Toggle Control --}}
<div class="cash-toggle-bar">
    <div class="cash-toggle-bar__info">
        <div class="cash-toggle-bar__title" style="margin-bottom:0;">
            <strong>الدفع الكاش عند الاستلام (تطبيق المستخدمين)</strong>
            <span class="chip {{ $cashPaymentEnabled ? 'chip-done' : 'chip-cancel' }}">
                {{ $cashPaymentEnabled ? 'مفعّل — ظاهر في التطبيق' : 'معطّل — مخفي من التطبيق' }}
            </span>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.finance.cash-payment.toggle') }}">
        @csrf
        <button type="submit" class="btn {{ $cashPaymentEnabled ? 'btn-danger' : 'btn-success' }}">
            {{ $cashPaymentEnabled ? 'تعطيل الدفع الكاش' : 'تفعيل الدفع الكاش' }}
        </button>
    </form>
</div>

{{-- Module Sub-Tabs (Instant client-side switching without full reload) --}}
<div class="tab-bar" id="finance-tab-bar">
    <a class="tab-link {{ $tab === 'overview' ? 'is-active' : '' }}" data-tab-target="overview" href="{{ route('admin.finance.index', ['tab' => 'overview']) }}">الدفتر المالي</a>
    <a class="tab-link {{ $tab === 'company' ? 'is-active' : '' }}" data-tab-target="company" href="{{ route('admin.finance.index', ['tab' => 'company']) }}">تسويات سائقي زهاب (الشركة)</a>
    <a class="tab-link {{ $tab === 'independent' ? 'is-active' : '' }}" data-tab-target="independent" href="{{ route('admin.finance.index', ['tab' => 'independent']) }}">تسويات السائقين المستقلين</a>
    <a class="tab-link {{ $tab === 'refunds' ? 'is-active' : '' }}" data-tab-target="refunds" href="{{ route('admin.finance.index', ['tab' => 'refunds']) }}">عمليات الاسترداد</a>
    <a class="tab-link {{ $tab === 'expenses' ? 'is-active' : '' }}" data-tab-target="expenses" href="{{ route('admin.finance.index', ['tab' => 'expenses']) }}">المصروفات التشغيلية</a>
</div>

{{-- TAB 1: OVERVIEW / LEDGER --}}
<div data-tab-panel="overview" @if($tab !== 'overview') hidden @endif>
    <div class="panel">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">الدفتر المالي المركزي</h2>
                <p class="panel__subtitle">لا يمكن تعديل أو حذف أي حركة — الإلغاء يتم حصراً عبر قيد عكسي موثق</p>
            </div>
        </div>
        <form class="filters" method="GET" action="{{ route('admin.finance.index') }}">
            <input type="hidden" name="tab" value="overview">
            <select class="form-control" name="scope">
                <option value="">كل النطاقات</option>
                <option value="platform" @selected(request('scope') === 'platform')>المنصة</option>
                <option value="escrow" @selected(request('scope') === 'escrow')>عهدة المشتريات</option>
                <option value="driver_independent" @selected(request('scope') === 'driver_independent')>سائق مستقل</option>
                <option value="driver_company" @selected(request('scope') === 'driver_company')>سائق شركة</option>
                <option value="customer_wallet" @selected(request('scope') === 'customer_wallet')>محفظة العميل</option>
            </select>
            <input class="form-control" name="category" value="{{ request('category') }}" placeholder="التصنيف...">
            <button class="btn btn-primary" type="submit">تصفية</button>
        </form>
        <div class="table-wrap">
            <table class="zh-table">
                <thead><tr><th>المرجع</th><th>التصنيف</th><th>النطاق</th><th>الاتجاه</th><th>المبلغ</th><th>السائق / الطلب</th><th>الوصف</th><th>التاريخ</th><th>قيد عكسي</th></tr></thead>
                <tbody>
                @forelse ($transactions as $tx)
                    <tr>
                        <td><code>{{ $tx->reference_code }}</code></td>
                        <td>{{ $ledgerCategoryLabels[$tx->category] ?? $tx->category }}</td>
                        <td><span class="chip chip-selected">{{ $scopeLabels[$tx->account_scope] ?? $tx->account_scope }}</span></td>
                        <td><span class="chip {{ $tx->direction === 'credit' ? 'chip-done' : 'chip-cancel' }}">{{ $tx->direction === 'credit' ? 'دائن' : 'مدين' }}</span></td>
                        <td class="money">{{ number_format((float)$tx->amount_sar, 2) }} ر.س</td>
                        <td>{{ $tx->captain?->full_name ?? ($tx->order ? '#'.\Illuminate\Support\Str::substr($tx->order->public_id, -4) : '—') }}</td>
                        <td>{{ $tx->description }}</td>
                        <td>{{ $tx->posted_at?->format('Y-m-d H:i') }}</td>
                        <td>
                            @if ($tx->reversed_transaction_id === null)
                                <form method="POST" action="{{ route('admin.finance.transactions.reverse', $tx) }}" class="table-actions__inline" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
                                    @csrf
                                    <input class="form-control form-control--sm" name="reason" placeholder="السبب..." required>
                                    <button class="btn btn-sm btn-danger" type="submit">عكس</button>
                                </form>
                            @else
                                <span class="chip chip-waiting">قيد عكسي</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty-state">لا توجد حركات مالية بعد</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination-wrap">{{ $transactions->links() }}</div>
    </div>
</div>

{{-- TAB 2 & 3: COMPANY & INDEPENDENT SETTLEMENTS --}}
@foreach (['company', 'independent'] as $settlementTab)
@php
    $isCompany = $settlementTab === 'company';
    $settlementList = $isCompany ? $companySettlements : $independentSettlements;
    $driverList = $isCompany ? $companyDrivers : $independentDrivers;
@endphp
<div data-tab-panel="{{ $settlementTab }}" @if($tab !== $settlementTab) hidden @endif>
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:6px;">
            {{ $isCompany ? 'إنشاء تسوية مالية لسائق تابع لزهاب (الشركة)' : 'إنشاء تسوية مالية لسائق مستقل' }}
        </h2>
        <p class="panel__subtitle" style="margin-bottom:14px;">
            {{ $isCompany
                ? 'تُحتسب حسب العقد وخطة التعويض المعتمدة (راتب / ورديات / ساعات / تسوية يدوية) + المكافآت - الخصومات.'
                : 'تُحتسب حسب الطلبات المكتملة غير المسوّاة (مع منع تكرار تسوية أي طلب) + المكافآت - الخصومات.' }}
        </p>
        <form method="POST" action="{{ route('admin.finance.settlements.store') }}">
            @csrf
            <input type="hidden" name="driver_type" value="{{ $isCompany ? 'company' : 'independent' }}">
            <div class="form-grid">
                <div class="form-field">
                    <label>السائق *</label>
                    <select class="form-control" name="captain_user_id" required>
                        @foreach ($driverList as $d)
                            <option value="{{ $d->user_id }}">{{ $d->full_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field"><label>من تاريخ *</label><input class="form-control" type="date" name="period_start" value="{{ now()->startOfMonth()->toDateString() }}" required></div>
                <div class="form-field"><label>إلى تاريخ *</label><input class="form-control" type="date" name="period_end" value="{{ now()->toDateString() }}" required></div>
                @if ($isCompany)
                    <div class="form-field"><label>مبلغ تسوية يدوية (اختياري)</label><input class="form-control" type="number" step="0.01" name="manual_amount_sar" placeholder="تلقائي من خطة التعويض إن وجدت"></div>
                @endif
                <div class="form-field"><label>ملاحظات</label><input class="form-control" name="notes"></div>
            </div>
            <button class="btn btn-primary" type="submit">إنشاء التسوية للمراجعة والاعتماد</button>
        </form>
    </div>

    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">سجل التسويات والصرف ({{ $isCompany ? 'سائقو الشركة' : 'السائقون المستقلون' }})</h2>
        <div class="table-wrap">
            <table class="zh-table">
                <thead><tr><th>المرجع</th><th>السائق</th><th>الفترة</th><th>الإجمالي</th><th>مكافآت / خصومات</th><th>الصافي</th><th>الحالة</th><th>الإجراءات</th></tr></thead>
                <tbody>
                @forelse ($settlementList as $s)
                    @php $sMeta = $settlementStatusLabels[$s->status] ?? ['label' => $s->status, 'class' => 'chip-waiting']; @endphp
                    <tr>
                        <td><a href="{{ route('admin.finance.settlements.show', $s) }}"><code>{{ $s->settlement_number }}</code></a></td>
                        <td>{{ $s->captain?->full_name }}</td>
                        <td>{{ $s->period_start->toDateString() }} ← {{ $s->period_end->toDateString() }}</td>
                        <td class="money">{{ number_format((float)$s->gross_earnings_sar, 2) }} ر.س</td>
                        <td class="money">+{{ number_format((float)$s->rewards_sar, 2) }} / -{{ number_format((float)$s->deductions_sar, 2) }}</td>
                        <td class="money"><strong>{{ number_format((float)$s->net_payable_sar, 2) }} ر.س</strong></td>
                        <td><span class="chip {{ $sMeta['class'] }}">{{ $sMeta['label'] }}</span></td>
                        <td>
                            <div class="table-actions">
                                <a class="btn btn-sm btn-ghost" href="{{ route('admin.finance.settlements.show', $s) }}">التفاصيل</a>
                                @if (in_array($s->status, ['draft', 'pending_approval', 'pending_review'], true))
                                    <form method="POST" action="{{ route('admin.finance.settlements.approve', $s) }}">@csrf<button class="btn btn-sm btn-success" type="submit">اعتماد التسوية</button></form>
                                @elseif ($s->status === 'approved')
                                    <form method="POST" action="{{ route('admin.finance.settlements.payout', $s) }}" enctype="multipart/form-data" class="table-actions" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
                                        @csrf
                                        <input class="form-control form-control--sm" name="transfer_reference" placeholder="رقم التحويل البنكي *" required>
                                        <input class="form-control form-control--sm" type="file" name="proof">
                                        <button class="btn btn-sm btn-primary" type="submit">تنفيذ الصرف</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty-state">لا توجد تسويات مسجلة بعد</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endforeach

{{-- TAB 4: REFUNDS --}}
<div data-tab-panel="refunds" @if($tab !== 'refunds') hidden @endif>
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">تقديم طلب استرداد جديد</h2>
        <form method="POST" action="{{ route('admin.finance.refunds.store') }}">
            @csrf
            <div class="form-grid">
                <div class="form-field"><label>معرّف الطلب *</label><input class="form-control" type="number" name="order_id" required></div>
                <div class="form-field"><label>المبلغ (ر.س) *</label><input class="form-control" type="number" step="0.01" min="0.01" name="amount_sar" required></div>
                <div class="form-field">
                    <label>وجهة الاسترداد *</label>
                    <select class="form-control" name="destination">
                        <option value="original_method">وسيلة الدفع الأصلية</option>
                        <option value="wallet">محفظة العميل</option>
                    </select>
                </div>
                <div class="form-field"><label>السبب *</label><input class="form-control" name="reason" required></div>
            </div>
            <button class="btn btn-primary" type="submit">تسجيل طلب استرداد</button>
        </form>
    </div>

    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">سجل عمليات الاسترداد</h2>
        <div class="table-wrap">
            <table class="zh-table">
                <thead><tr><th>#</th><th>الطلب</th><th>المبلغ</th><th>الوجهة</th><th>السبب</th><th>الحالة</th><th>الإجراء</th></tr></thead>
                <tbody>
                @forelse ($refunds as $r)
                    @php $rMeta = $refundStatusLabels[$r->status] ?? ['label' => $r->status, 'class' => 'chip-waiting']; @endphp
                    <tr>
                        <td>{{ $r->id }}</td>
                        <td>#{{ \Illuminate\Support\Str::substr($r->order?->public_id ?? '', -6) }}</td>
                        <td class="money">{{ number_format((float)$r->amount_sar, 2) }} ر.س</td>
                        <td>{{ $refundDestLabels[$r->destination] ?? $r->destination }}</td>
                        <td>{{ $r->reason }}</td>
                        <td><span class="chip {{ $rMeta['class'] }}">{{ $rMeta['label'] }}</span></td>
                        <td>
                            @if ($r->status === 'pending')
                                <div class="table-actions">
                                    <form method="POST" action="{{ route('admin.finance.refunds.process', $r) }}" data-confirm="{{ __('admin.common.confirm_sensitive') }}">@csrf<button class="btn btn-sm btn-success" type="submit">اعتماد وتنفيذ</button></form>
                                    <form method="POST" action="{{ route('admin.finance.refunds.reject', $r) }}" class="table-actions__inline">@csrf<input class="form-control form-control--sm" name="reason" placeholder="السبب..." required><button class="btn btn-sm btn-danger" type="submit">رفض</button></form>
                                </div>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty-state">لا توجد طلبات استرداد</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- TAB 5: EXPENSES --}}
<div data-tab-panel="expenses" @if($tab !== 'expenses') hidden @endif>
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">تسجيل مصروف تشغيلي جديد</h2>
        <form method="POST" action="{{ route('admin.finance.expenses.store') }}">
            @csrf
            <div class="form-grid">
                <div class="form-field"><label>التصنيف *</label><input class="form-control" name="category" placeholder="تسويق / بنية تحتية / تشغيل..." required></div>
                <div class="form-field"><label>العنوان *</label><input class="form-control" name="title" required></div>
                <div class="form-field"><label>المبلغ (ر.س) *</label><input class="form-control" type="number" step="0.01" name="amount_sar" required></div>
                <div class="form-field"><label>التاريخ *</label><input class="form-control" type="date" name="expense_date" value="{{ now()->toDateString() }}" required></div>
                <div class="form-field"><label>رقم الفاتورة / المرجع</label><input class="form-control" name="reference_number"></div>
                <div class="form-field"><label>ملاحظات</label><input class="form-control" name="notes"></div>
            </div>
            <button class="btn btn-primary" type="submit">تسجيل المصروف</button>
        </form>
    </div>

    <div class="panel">
        <div class="table-wrap">
            <table class="zh-table">
                <thead><tr><th>التصنيف</th><th>العنوان</th><th>المبلغ</th><th>التاريخ</th><th>المرجع</th><th>بواسطة</th></tr></thead>
                <tbody>
                @forelse ($expenses as $ex)
                    <tr>
                        <td>{{ $ex->category }}</td>
                        <td>{{ $ex->title }}</td>
                        <td class="money">{{ number_format((float)$ex->amount_sar, 2) }} ر.س</td>
                        <td>{{ $ex->expense_date?->toDateString() }}</td>
                        <td>{{ $ex->reference_number ?? '—' }}</td>
                        <td>{{ $ex->creator?->display_name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty-state">لا توجد مصروفات مسجلة بعد</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const tabBar = document.getElementById('finance-tab-bar');
    if (!tabBar) return;

    const links = tabBar.querySelectorAll('.tab-link[data-tab-target]');
    const panels = document.querySelectorAll('[data-tab-panel]');

    links.forEach((link) => {
        link.addEventListener('click', (e) => {
            e.preventDefault();
            const target = link.getAttribute('data-tab-target');
            links.forEach((l) => l.classList.toggle('is-active', l === link));
            panels.forEach((p) => {
                p.hidden = p.getAttribute('data-tab-panel') !== target;
            });
            const url = new URL(window.location.href);
            url.searchParams.set('tab', target);
            window.history.replaceState({}, '', url.toString());
        });
    });
});
</script>
@endsection
