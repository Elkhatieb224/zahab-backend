@extends('layouts.admin')

@section('title', __('admin.nav.rewards'))
@section('heading', __('admin.nav.rewards'))
@section('subtitle', 'نظام مالي وإداري موحد للمكافآت والخصومات وحملات تارجت الطلبات لسائقي الشركة والمستقلين')

@php
    $rewardCategoryLabels = [
        'performance' => 'مكافأة الأداء المتميز',
        'performance_bonus' => 'مكافأة الأداء المتميز',
        'orders_count' => 'مكافأة عدد الطلبات (التارجت)',
        'commitment' => 'مكافأة الالتزام',
        'high_rating' => 'مكافأة التقييمات المرتفعة',
        'seasonal' => 'مكافأة حملة موسمية',
        'custom' => 'مكافأة مخصصة',
    ];

    $deductionCategoryLabels = [
        'operational_violation' => 'مخالفة تشغيلية',
        'policy_breach' => 'عدم الالتزام بالسياسات',
        'proven_damage' => 'أضرار مثبتة',
        'administrative' => 'خصم إداري معتمد',
        'late_delivery' => 'تأخر في التسليم',
    ];

    $approvalLabels = [
        'pending' => ['label' => 'بانتظار الاعتماد', 'class' => 'chip-waiting'],
        'approved' => ['label' => 'معتمد', 'class' => 'chip-done'],
        'rejected' => ['label' => 'مرفوض', 'class' => 'chip-cancel'],
        'reversed' => ['label' => 'ملغى بقيد عكسي', 'class' => 'chip-cancel'],
    ];

    $postingLabels = [
        'unposted' => ['label' => 'غير مرحّل', 'class' => 'chip-waiting'],
        'posted' => ['label' => 'مرحّل للدفتر', 'class' => 'chip-done'],
        'reversed' => ['label' => 'معكوس محاسبياً', 'class' => 'chip-cancel'],
    ];

    $driverTypeLabels = [
        'all' => 'جميع السائقين',
        'company' => 'سائقو زهاب (الشركة)',
        'independent' => 'السائقون المستقلون',
    ];

    $triggerLabels = [
        'orders_count' => 'عدد الطلبات',
        'rating_threshold' => 'عتبة التقييم',
        'commitment' => 'الالتزام',
        'seasonal' => 'حملة موسمية',
    ];
@endphp

@section('content')
<div class="tab-bar" data-client-tabs>
    <a class="tab-link {{ $tab === 'rewards' ? 'is-active' : '' }}" data-tab-target="rewards" href="{{ route('admin.rewards.index', ['tab' => 'rewards']) }}">المكافآت المالية</a>
    <a class="tab-link {{ $tab === 'targets' ? 'is-active' : '' }}" data-tab-target="targets" href="{{ route('admin.rewards.index', ['tab' => 'targets', 'filter_min_orders' => max(1, (int) ($filters['min_orders'] ?: 1)), 'filter_from' => $filters['from'], 'filter_to' => $filters['to']]) }}">مكافآت التارجت (عدد الطلبات)</a>
    <a class="tab-link {{ $tab === 'deductions' ? 'is-active' : '' }}" data-tab-target="deductions" href="{{ route('admin.rewards.index', ['tab' => 'deductions']) }}">الخصومات المالية</a>
    <a class="tab-link {{ $tab === 'rules' ? 'is-active' : '' }}" data-tab-target="rules" href="{{ route('admin.rewards.index', ['tab' => 'rules']) }}">قواعد المكافآت التلقائية</a>
</div>

{{-- ===================== TAB 1: REWARDS ===================== --}}
<div data-tab-panel="rewards" @if ($tab !== 'rewards') hidden @endif>
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">فلترة واختيار السائقين لإضافة مكافأة مالية</h2>
            <p class="panel__subtitle">تظهر السائقون المعتمدون فقط — يمكنك التصفية حسب عدد الطلبات المكتملة في مدة محددة، التقييم، النوع، أو البحث بالاسم/الجوال</p>
        </div>
    </div>

    {{-- Driver Filter Form (GET) --}}
    <form method="GET" action="{{ route('admin.rewards.index') }}" class="driver-filter-box">
        <input type="hidden" name="tab" value="rewards">
        <div class="form-grid">
            <div class="form-field">
                <label>بحث بالاسم أو الجوال</label>
                <input class="form-control" name="filter_q" value="{{ $filters['q'] }}" placeholder="اسم السائق أو رقم الجوال...">
            </div>
            <div class="form-field">
                <label>نوع السائق</label>
                <select class="form-control" name="filter_driver_type">
                    <option value="all" @selected($filters['driver_type'] === 'all')>الجميع</option>
                    <option value="company" @selected($filters['driver_type'] === 'company')>سائقو زهاب (الشركة)</option>
                    <option value="independent" @selected($filters['driver_type'] === 'independent')>السائقون المستقلون</option>
                </select>
            </div>
            <div class="form-field">
                <label>الحد الأدنى للطلبات المكتملة</label>
                <input class="form-control" type="number" min="0" name="filter_min_orders" value="{{ $filters['min_orders'] }}" placeholder="مثلاً: 5">
            </div>
            <div class="form-field">
                <label>من تاريخ</label>
                <input class="form-control" type="date" name="filter_from" value="{{ $filters['from'] }}">
            </div>
            <div class="form-field">
                <label>إلى تاريخ</label>
                <input class="form-control" type="date" name="filter_to" value="{{ $filters['to'] }}">
            </div>
            <div class="form-field">
                <label>الحد الأدنى للتقييم</label>
                <input class="form-control" type="number" step="0.1" min="0" max="5" name="filter_min_rating" value="{{ $filters['min_rating'] }}" placeholder="مثلاً: 4.5">
            </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:4px;">
            <button class="btn btn-primary btn-sm" type="submit">تطبيق الفلاتر ({{ $filteredDrivers->count() }} سائق معتمد)</button>
            <a class="btn btn-ghost btn-sm" href="{{ route('admin.rewards.index', ['tab' => 'rewards']) }}">إعادة ضبط</a>
        </div>
    </form>

    {{-- Create Reward Form (POST) --}}
    <form method="POST" action="{{ route('admin.rewards.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="form-grid">
            <div class="form-field">
                <label>النطاق المستهدف *</label>
                <select class="form-control" name="target_mode" required>
                    <option value="specific">السائقون المحددون من القائمة أدناه</option>
                    <option value="all">جميع السائقين المعتمدين</option>
                    <option value="company">سائقو زهاب (الشركة) فقط</option>
                    <option value="independent">السائقون المستقلون المعتمدون فقط</option>
                </select>
            </div>
            <div class="form-field">
                <label>التصنيف *</label>
                <select class="form-control" name="category">
                    <option value="performance">مكافأة الأداء المتميز</option>
                    <option value="orders_count">مكافأة عدد الطلبات (التارجت)</option>
                    <option value="commitment">مكافأة الالتزام</option>
                    <option value="high_rating">مكافأة التقييمات المرتفعة</option>
                    <option value="seasonal">مكافأة حملة موسمية</option>
                    <option value="custom">مكافأة مخصصة</option>
                </select>
            </div>
            <div class="form-field">
                <label>نوع الاحتساب</label>
                <select class="form-control" name="calc_type">
                    <option value="fixed">مبلغ ثابت</option>
                    <option value="percent">نسبة مئوية</option>
                </select>
            </div>
            <div class="form-field">
                <label>المبلغ (ر.س) *</label>
                <input class="form-control" type="number" step="0.01" min="0.01" name="amount_sar" required>
            </div>
            <div class="form-field">
                <label>تاريخ الاستحقاق</label>
                <input class="form-control" type="date" name="due_date" value="{{ now()->toDateString() }}">
            </div>
            <div class="form-field">
                <label>السبب *</label>
                <input class="form-control" name="reason" placeholder="مثلاً: مكافأة تحقيق التارجت الأسبوعي" required>
            </div>
            <div class="form-field">
                <label>مرفق داعم (اختياري)</label>
                <input class="form-control" type="file" name="attachment">
            </div>
        </div>

        {{-- Organized Searchable Driver Picker --}}
        <div class="driver-picker" data-driver-picker>
            <div class="driver-picker__head">
                <strong>اختيار السائقين المعتمدين (<span data-picker-selected-count>0</span> محدد من أصل {{ $filteredDrivers->count() }})</strong>
                <label class="driver-picker__all">
                    <input type="checkbox" data-picker-select-all>
                    تحديد الكل الظاهر
                </label>
            </div>
            <div class="driver-picker__toolbar">
                <input type="search" class="form-control driver-picker__search" data-picker-search placeholder="بحث فوري بالاسم أو رقم الجوال...">
                <div class="driver-picker__pills">
                    <button type="button" class="driver-picker__pill is-active" data-picker-type="all">الكل</button>
                    <button type="button" class="driver-picker__pill" data-picker-type="company">شركة</button>
                    <button type="button" class="driver-picker__pill" data-picker-type="independent">مستقل</button>
                </div>
            </div>
            <div class="table-wrap" style="max-height:240px;overflow-y:auto;">
                <table class="zh-table">
                    <thead>
                    <tr>
                        <th style="width:42px;">اختيار</th>
                        <th>السائق</th>
                        <th>النوع</th>
                        <th>طلبات الفترة</th>
                        <th>إجمالي الرحلات</th>
                        <th>التقييم</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($filteredDrivers as $d)
                        <tr data-picker-row data-type="{{ $d->isCompanyDriver() ? 'company' : 'independent' }}" data-search="{{ $d->full_name }} {{ $d->user?->phone ?? '' }}">
                            <td><input type="checkbox" data-picker-cb name="captain_user_ids[]" value="{{ $d->user_id }}"></td>
                            <td>
                                <strong>{{ $d->full_name }}</strong>
                                @if ($d->user?->phone)
                                    <div style="font-size:11.5px;color:var(--zh-ink-3);" dir="ltr">{{ $d->user->phone }}</div>
                                @endif
                            </td>
                            <td><span class="chip {{ $d->isCompanyDriver() ? 'chip-company' : 'chip-independent' }}">{{ $d->isCompanyDriver() ? 'شركة' : 'مستقل' }}</span></td>
                            <td><span class="chip {{ $d->period_orders_count > 0 ? 'chip-done' : 'chip-waiting' }}">{{ $d->period_orders_count }} طلب</span></td>
                            <td>{{ (int) $d->trips_count }}</td>
                            <td>{{ $d->rating_avg !== null ? number_format((float) $d->rating_avg, 2) . ' ★' : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">لا يوجد سائقون معتمدون مطابقون لمعايير الفلترة الحالية</td></tr>
                    @endforelse
                    <tr data-picker-empty hidden><td colspan="6" class="empty-state">لا توجد نتائج مطابقة للبحث</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-top:14px;">
            <label style="display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:600;">
                <input type="checkbox" name="auto_approve" value="1"> اعتماد فوري وترحيل للدفتر المالي
            </label>
            <button class="btn btn-primary" type="submit">إنشاء المكافأة</button>
        </div>
    </form>
</div>

<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">سجل المكافآت</h2>
            <p class="panel__subtitle">متابعة حالة الاعتماد والترحيل المحاسبي وتنفيذ القرارات المالية</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>السائق</th>
                <th>النوع</th>
                <th>التصنيف</th>
                <th>المبلغ</th>
                <th>السبب</th>
                <th>الاعتماد</th>
                <th>الترحيل</th>
                <th>الإجراءات</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($rewards as $rw)
                @php
                    $appMeta = $approvalLabels[$rw->approval_status] ?? ['label' => $rw->approval_status, 'class' => 'chip-waiting'];
                    $postMeta = $postingLabels[$rw->posting_status] ?? ['label' => $rw->posting_status, 'class' => 'chip-waiting'];
                    $catLabel = $rewardCategoryLabels[$rw->category] ?? $rw->category;
                @endphp
                <tr>
                    <td><strong>{{ $rw->captain?->full_name ?? '—' }}</strong></td>
                    <td><span class="chip {{ $rw->driver_type_snapshot === 'company' ? 'chip-company' : 'chip-independent' }}">{{ $rw->driver_type_snapshot === 'company' ? 'شركة' : 'مستقل' }}</span></td>
                    <td><span class="chip chip-selected">{{ $catLabel }}</span></td>
                    <td class="money">{{ number_format((float)$rw->amount_sar, 2) }} ر.س</td>
                    <td style="max-width:260px;">{{ $rw->reason }}</td>
                    <td><span class="chip {{ $appMeta['class'] }}">{{ $appMeta['label'] }}</span></td>
                    <td><span class="chip {{ $postMeta['class'] }}">{{ $postMeta['label'] }}</span></td>
                    <td>
                        @if ($rw->approval_status === 'pending')
                            <div class="table-actions">
                                <form method="POST" action="{{ route('admin.rewards.approve', $rw) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-success" type="submit">اعتماد</button>
                                </form>
                                <form method="POST" action="{{ route('admin.rewards.reject', $rw) }}" class="table-actions__inline">
                                    @csrf
                                    <input class="form-control form-control--sm" name="reason" placeholder="سبب الرفض..." required>
                                    <button class="btn btn-sm btn-danger" type="submit">رفض</button>
                                </form>
                            </div>
                        @elseif ($rw->approval_status === 'approved' && $rw->posting_status === 'posted')
                            <form method="POST" action="{{ route('admin.rewards.reverse', $rw) }}" class="table-actions__inline" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
                                @csrf
                                <input class="form-control form-control--sm" name="reason" placeholder="سبب القيد العكسي..." required>
                                <button class="btn btn-sm btn-danger" type="submit">قيد عكسي</button>
                            </form>
                        @else
                            <span style="color:var(--zh-ink-3);">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-state">لا توجد مكافآت مسجلة</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">{{ $rewards->links() }}</div>
</div>
</div>

{{-- ===================== TAB 2: ORDER TARGET REWARDS ===================== --}}
<div data-tab-panel="targets" @if ($tab !== 'targets') hidden @endif>
@php
    $targetOrders = max(1, (int) ($filters['min_orders'] ?: 1));
    $targetAmount = max(1, (float) ($filters['reward_amount'] ?: 100));
@endphp
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">حملة مكافأة عدد الطلبات (التارجت)</h2>
            <p class="panel__subtitle">حدّد عدد الطلبات المطلوب ومدة العرض وقيمة المكافأة لاستعراض السائقين الذين حققوا التارجت ومنحهم المكافأة أو رفضها مع ذكر السبب</p>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.rewards.index') }}" class="driver-filter-box">
        <input type="hidden" name="tab" value="targets">
        <div class="form-grid">
            <div class="form-field">
                <label>عدد الطلبات المطلوب (التارجت) *</label>
                <input class="form-control" type="number" min="1" name="filter_min_orders" value="{{ $targetOrders }}" required>
            </div>
            <div class="form-field">
                <label>بداية مدة العرض *</label>
                <input class="form-control" type="date" name="filter_from" value="{{ $filters['from'] }}" required>
            </div>
            <div class="form-field">
                <label>نهاية مدة العرض *</label>
                <input class="form-control" type="date" name="filter_to" value="{{ $filters['to'] }}" required>
            </div>
            <div class="form-field">
                <label>قيمة المكافأة (ر.س) *</label>
                <input class="form-control" type="number" step="0.01" min="0.01" name="target_amount" value="{{ $targetAmount }}" required>
            </div>
            <div class="form-field">
                <label>نوع السائق</label>
                <select class="form-control" name="filter_driver_type">
                    <option value="all" @selected($filters['driver_type'] === 'all')>الجميع</option>
                    <option value="company" @selected($filters['driver_type'] === 'company')>سائقو زهاب (الشركة)</option>
                    <option value="independent" @selected($filters['driver_type'] === 'independent')>السائقون المستقلون</option>
                </select>
            </div>
            <div class="form-field">
                <label>الحد الأدنى للتقييم (اختياري)</label>
                <input class="form-control" type="number" step="0.1" min="0" max="5" name="filter_min_rating" value="{{ $filters['min_rating'] }}" placeholder="مثلاً: 4.5">
            </div>
        </div>
        <button class="btn btn-primary" type="submit">استعراض السائقين المحققين للتارجت</button>
    </form>
</div>

<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">السائقون الذين حققوا التارجت ({{ $filteredDrivers->count() }} سائق)</h2>
            <p class="panel__subtitle">التارجت: {{ $targetOrders }} طلب مكتمل أو أكثر خلال الفترة ({{ $filters['from'] }} إلى {{ $filters['to'] }}) · المكافأة المقترحة: {{ number_format($targetAmount, 2) }} ر.س</p>
        </div>
    </div>

    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>السائق</th>
                <th>النوع</th>
                <th>الطلبات المكتملة في الفترة</th>
                <th>التقييم</th>
                <th>المكافأة المقترحة</th>
                <th>القرار (إضافة المكافأة / الرفض مع السبب)</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($filteredDrivers as $drv)
                <tr>
                    <td>
                        <strong>{{ $drv->full_name }}</strong>
                        @if ($drv->user?->phone)
                            <div style="font-size:11.5px;color:var(--zh-ink-3);" dir="ltr">{{ $drv->user->phone }}</div>
                        @endif
                    </td>
                    <td><span class="chip {{ $drv->isCompanyDriver() ? 'chip-company' : 'chip-independent' }}">{{ $drv->isCompanyDriver() ? 'شركة' : 'مستقل' }}</span></td>
                    <td><span class="chip chip-done">{{ $drv->period_orders_count }} / {{ $targetOrders }} طلب ✓</span></td>
                    <td>{{ $drv->rating_avg !== null ? number_format((float) $drv->rating_avg, 2) . ' ★' : '—' }}</td>
                    <td class="money">{{ number_format($targetAmount, 2) }} ر.س</td>
                    <td>
                        <div class="table-actions">
                            <form method="POST" action="{{ route('admin.rewards.target-decide') }}">
                                @csrf
                                <input type="hidden" name="captain_user_id" value="{{ $drv->user_id }}">
                                <input type="hidden" name="decision" value="grant">
                                <input type="hidden" name="amount_sar" value="{{ $targetAmount }}">
                                <input type="hidden" name="target_orders" value="{{ $targetOrders }}">
                                <input type="hidden" name="period_from" value="{{ $filters['from'] }}">
                                <input type="hidden" name="period_to" value="{{ $filters['to'] }}">
                                <input type="hidden" name="auto_approve" value="1">
                                <button class="btn btn-sm btn-success" type="submit">إضافة المكافأة</button>
                            </form>

                            <form method="POST" action="{{ route('admin.rewards.target-decide') }}" class="table-actions__inline">
                                @csrf
                                <input type="hidden" name="captain_user_id" value="{{ $drv->user_id }}">
                                <input type="hidden" name="decision" value="reject">
                                <input type="hidden" name="amount_sar" value="{{ $targetAmount }}">
                                <input type="hidden" name="target_orders" value="{{ $targetOrders }}">
                                <input type="hidden" name="period_from" value="{{ $filters['from'] }}">
                                <input type="hidden" name="period_to" value="{{ $filters['to'] }}">
                                <input class="form-control form-control--sm" name="reason" placeholder="سبب الرفض..." required>
                                <button class="btn btn-sm btn-danger" type="submit">رفض</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-state">لا يوجد سائقون حققوا تارجت {{ $targetOrders }} طلب مكتمل خلال الفترة المحددة.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
</div>

{{-- ===================== TAB 3: DEDUCTIONS ===================== --}}
<div data-tab-panel="deductions" @if ($tab !== 'deductions') hidden @endif>
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">تسجيل خصم مالي على سائق أو مجموعة</h2>
            <p class="panel__subtitle">تظهر السائقون المعتمدون فقط — يمكنك البحث بالاسم أو رقم الجوال وتحديد سائق أو أكثر بسهولة</p>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.deductions.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="form-grid">
            <div class="form-field">
                <label>النطاق المستهدف *</label>
                <select class="form-control" name="target_mode" required>
                    <option value="specific">السائقون المحددون من القائمة أدناه</option>
                    <option value="company">سائقو زهاب (الشركة) فقط</option>
                    <option value="independent">السائقون المستقلون المعتمدون فقط</option>
                    <option value="all">جميع السائقين المعتمدين</option>
                </select>
            </div>
            <div class="form-field">
                <label>التصنيف *</label>
                <select class="form-control" name="category">
                    <option value="operational_violation">مخالفة تشغيلية</option>
                    <option value="policy_breach">عدم الالتزام بالسياسات</option>
                    <option value="proven_damage">أضرار مثبتة</option>
                    <option value="administrative">خصم إداري معتمد</option>
                    <option value="late_delivery">تأخر في التسليم</option>
                </select>
            </div>
            <div class="form-field">
                <label>نوع الاحتساب</label>
                <select class="form-control" name="calc_type"><option value="fixed">مبلغ ثابت</option><option value="percent">نسبة مئوية</option></select>
            </div>
            <div class="form-field"><label>المبلغ (ر.س) *</label><input class="form-control" type="number" step="0.01" min="0.01" name="amount_sar" required></div>
            <div class="form-field"><label>تاريخ الاستحقاق</label><input class="form-control" type="date" name="due_date" value="{{ now()->toDateString() }}"></div>
            <div class="form-field"><label>السبب الموثق *</label><input class="form-control" name="reason" placeholder="مثلاً: مخالفة تشغيلية موثقة..." required></div>
            <div class="form-field"><label>مرفق الإثبات (اختياري)</label><input class="form-control" type="file" name="attachment"></div>
        </div>

        {{-- Modern Searchable Driver Picker for Deductions --}}
        <div class="driver-picker" data-driver-picker>
            <div class="driver-picker__head">
                <strong>اختيار السائقين المعتمدين (<span data-picker-selected-count>0</span> محدد من أصل {{ $drivers->count() }})</strong>
                <label class="driver-picker__all">
                    <input type="checkbox" data-picker-select-all>
                    تحديد الكل الظاهر
                </label>
            </div>
            <div class="driver-picker__toolbar">
                <input type="search" class="form-control driver-picker__search" data-picker-search placeholder="ابحث باسم السائق أو رقم الجوال...">
                <div class="driver-picker__pills">
                    <button type="button" class="driver-picker__pill is-active" data-picker-type="all">الكل</button>
                    <button type="button" class="driver-picker__pill" data-picker-type="company">شركة</button>
                    <button type="button" class="driver-picker__pill" data-picker-type="independent">مستقل</button>
                </div>
            </div>
            <div class="driver-picker__list">
                @forelse ($drivers as $d)
                    <label class="driver-picker__item" data-picker-row data-type="{{ $d->isCompanyDriver() ? 'company' : 'independent' }}" data-search="{{ $d->full_name }} {{ $d->user?->phone ?? '' }}">
                        <span class="driver-picker__item-main">
                            <input type="checkbox" data-picker-cb name="captain_user_ids[]" value="{{ $d->user_id }}">
                            <span>
                                <strong style="display:block;font-size:13.5px;">{{ $d->full_name }}</strong>
                                @if ($d->user?->phone)
                                    <span style="font-size:11.5px;color:var(--zh-ink-3);" dir="ltr">{{ $d->user->phone }}</span>
                                @endif
                            </span>
                        </span>
                        <span class="driver-picker__item-meta">
                            @if ($d->rating_avg !== null)
                                <span style="font-size:12px;color:var(--zh-ink-2);">{{ number_format((float) $d->rating_avg, 2) }} ★</span>
                            @endif
                            <span class="chip {{ $d->isCompanyDriver() ? 'chip-company' : 'chip-independent' }}">{{ $d->isCompanyDriver() ? 'شركة' : 'مستقل' }}</span>
                        </span>
                    </label>
                @empty
                    <div class="empty-state">لا يوجد سائقون معتمدون حالياً</div>
                @endforelse
                <div class="empty-state" data-picker-empty hidden>لا توجد نتائج مطابقة للبحث</div>
            </div>
        </div>

        <div style="margin-top:14px;">
            <button class="btn btn-danger" type="submit">تسجيل الخصم للاعتماد</button>
        </div>
    </form>
</div>

<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">سجل الخصومات</h2>
    <div class="table-wrap">
        <table class="zh-table">
            <thead><tr><th>السائق</th><th>النوع</th><th>التصنيف</th><th>المبلغ</th><th>السبب</th><th>الاعتماد</th><th>الترحيل</th><th>الإجراء</th></tr></thead>
            <tbody>
            @forelse ($deductions as $dd)
                @php
                    $appMeta = $approvalLabels[$dd->approval_status] ?? ['label' => $dd->approval_status, 'class' => 'chip-waiting'];
                    $postMeta = $postingLabels[$dd->posting_status] ?? ['label' => $dd->posting_status, 'class' => 'chip-waiting'];
                    $catLabel = $deductionCategoryLabels[$dd->category] ?? $dd->category;
                @endphp
                <tr>
                    <td><strong>{{ $dd->captain?->full_name ?? '—' }}</strong></td>
                    <td><span class="chip {{ $dd->driver_type_snapshot === 'company' ? 'chip-company' : 'chip-independent' }}">{{ $dd->driver_type_snapshot === 'company' ? 'شركة' : 'مستقل' }}</span></td>
                    <td><span class="chip chip-cancel">{{ $catLabel }}</span></td>
                    <td class="money">{{ number_format((float)$dd->amount_sar, 2) }} ر.س</td>
                    <td style="max-width:260px;">{{ $dd->reason }}</td>
                    <td><span class="chip {{ $appMeta['class'] }}">{{ $appMeta['label'] }}</span></td>
                    <td><span class="chip {{ $postMeta['class'] }}">{{ $postMeta['label'] }}</span></td>
                    <td>
                        @if ($dd->approval_status === 'pending')
                            <form method="POST" action="{{ route('admin.deductions.approve', $dd) }}">@csrf<button class="btn btn-sm btn-success" type="submit">اعتماد وترحيل</button></form>
                        @elseif ($dd->approval_status === 'approved' && $dd->posting_status === 'posted')
                            <form method="POST" action="{{ route('admin.deductions.reverse', $dd) }}" class="table-actions__inline" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
                                @csrf
                                <input class="form-control form-control--sm" name="reason" placeholder="سبب القيد العكسي..." required>
                                <button class="btn btn-sm btn-danger" type="submit">قيد عكسي</button>
                            </form>
                        @else
                            <span style="color:var(--zh-ink-3);">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-state">لا توجد خصومات مسجلة</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">{{ $deductions->links() }}</div>
</div>
</div>

{{-- ===================== TAB 4: AUTOMATIC RULES ===================== --}}
<div data-tab-panel="rules" @if ($tab !== 'rules') hidden @endif>
<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">إنشاء قاعدة مكافآت تلقائية (تُنشئ مكافآت للمراجعة قبل الترحيل)</h2>
    <form method="POST" action="{{ route('admin.reward-rules.store') }}">
        @csrf
        <div class="form-grid">
            <div class="form-field"><label>اسم القاعدة (عربي) *</label><input class="form-control" name="name_ar" required></div>
            <div class="form-field">
                <label>الفئة المستهدفة</label>
                <select class="form-control" name="target_driver_type">
                    <option value="all">جميع السائقين</option>
                    <option value="company">سائقو زهاب (الشركة)</option>
                    <option value="independent">السائقون المستقلون</option>
                </select>
            </div>
            <div class="form-field">
                <label>نوع المحفّز</label>
                <select class="form-control" name="trigger_type">
                    <option value="orders_count">عدد الطلبات</option>
                    <option value="rating_threshold">عتبة التقييم</option>
                    <option value="commitment">الالتزام</option>
                    <option value="seasonal">حملة موسمية</option>
                </select>
            </div>
            <div class="form-field"><label>الحد الأدنى للطلبات</label><input class="form-control" type="number" name="min_trips"></div>
            <div class="form-field"><label>الحد الأدنى للتقييم (1-5)</label><input class="form-control" type="number" step="0.1" name="min_rating"></div>
            <div class="form-field"><label>قيمة المكافأة (ر.س) *</label><input class="form-control" type="number" step="0.01" name="reward_amount_sar" required></div>
        </div>
        <button class="btn btn-primary" type="submit">حفظ القاعدة</button>
    </form>
</div>

<div class="panel">
    <div class="table-wrap">
        <table class="zh-table">
            <thead><tr><th>القاعدة</th><th>الفئة</th><th>المحفّز</th><th>الشروط</th><th>المبلغ</th><th>التشغيل</th></tr></thead>
            <tbody>
            @forelse ($rules as $rule)
                <tr>
                    <td><strong>{{ $rule->name_ar }}</strong></td>
                    <td>{{ $driverTypeLabels[$rule->target_driver_type] ?? $rule->target_driver_type }}</td>
                    <td><span class="chip chip-selected">{{ $triggerLabels[$rule->trigger_type] ?? $rule->trigger_type }}</span></td>
                    <td>
                        @if (! empty($rule->conditions_json['min_trips']))
                            <span class="chip chip-waiting">الحد الأدنى: {{ $rule->conditions_json['min_trips'] }} طلب</span>
                        @endif
                        @if (! empty($rule->conditions_json['min_rating']))
                            <span class="chip chip-done">التقييم: {{ $rule->conditions_json['min_rating'] }} ★</span>
                        @endif
                    </td>
                    <td class="money">{{ number_format((float)$rule->reward_amount_sar, 2) }} ر.س</td>
                    <td>
                        <form method="POST" action="{{ route('admin.reward-rules.run', $rule) }}">@csrf<button class="btn btn-sm btn-primary" type="submit">تقييم وتشغيل الآن</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-state">لا توجد قواعد تلقائية بعد</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
</div>
@endsection
