@extends('layouts.admin')

@section('title', 'ملف السائق: '.$captain->full_name)
@section('heading', 'ملف السائق: '.$captain->full_name)
@section('subtitle', ($captain->isCompanyDriver() ? 'سائق تابع لزهاب (الشركة) — تعويض تعاقدي مستقل بدون أجر تلقائي للطلب' : 'سائق مستقل — مستحقات وعمولات وتسويات مستقلة'))

@php
    $kycLabels = [
        'approved' => 'معتمد',
        'submitted' => 'بانتظار المراجعة',
        'in_review' => 'قيد المراجعة',
        'rejected' => 'مرفوض',
        'suspended' => 'موقوف',
        'pending' => 'بانتظار المراجعة',
    ];
    $presenceLabels = [
        'online' => 'متاح الآن',
        'on_trip' => 'في توصيل',
        'offline' => 'غير متصل',
    ];
    $docTypeLabels = [
        'national_id' => 'الهوية الوطنية',
        'license' => 'رخصة القيادة',
        'driving_license' => 'رخصة القيادة',
        'vehicle_registration' => 'استمارة المركبة',
        'iban_certificate' => 'شهادة الآيبان',
        'contract' => 'العقد الموقع',
    ];
    $docStatusLabels = [
        'pending' => ['label' => 'قيد المراجعة', 'class' => 'chip-waiting'],
        'approved' => ['label' => 'مقبول', 'class' => 'chip-done'],
        'rejected' => ['label' => 'مرفوض', 'class' => 'chip-cancel'],
    ];
    $bankStatusLabels = [
        'verified' => 'موثّق',
        'pending' => 'بانتظار التوثيق',
        'rejected' => 'مرفوض',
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
    $ledgerCategoryLabels = [
        'delivery_fee' => 'رسوم التوصيل',
        'platform_commission' => 'عمولة المنصة',
        'purchases_escrow' => 'عهدة مشتريات',
        'purchases_passthrough' => 'عهدة مشتريات',
        'driver_reward' => 'مكافأة سائق',
        'driver_deduction' => 'خصم سائق',
        'driver_payout' => 'صرف مستحقات سائق',
        'refund' => 'استرداد مالي',
    ];
    $planTypeLabels = [
        'monthly_salary' => 'راتب شهري',
        'per_shift' => 'أجر بالوردية',
        'per_hour' => 'أجر بالساعة',
        'custom_contract' => 'عقد مخصص',
        'manual_settlement' => 'تسوية يدوية',
        'independent_commission' => 'عمولة سائق مستقل',
    ];

    $driverOrders = $captain->assignments->pluck('order')->filter()->values();
    $nonCancelledOrders = $driverOrders->filter(fn ($o) => $o->status !== 'cancelled');
    $grossDelivery = (float) $nonCancelledOrders->sum(fn ($o) => (float) ($o->delivery_fee_sar > 0 ? $o->delivery_fee_sar : ($o->price_sar ?? 0)));
    $totalTaxOnDelivery = (float) $nonCancelledOrders->sum(fn ($o) => (float) $o->tax_sar);
    $totalAppCommission = (float) $nonCancelledOrders->sum(fn ($o) => (float) $o->platform_commission_sar);
    $netDeliveryDue = max(0, round($grossDelivery - $totalTaxOnDelivery - $totalAppCommission, 2));
    $purchasesDue = round((float) $nonCancelledOrders->sum(fn ($o) => (float) $o->purchases_amount_sar), 2);
    $totalDriverEntitlement = round($netDeliveryDue + $purchasesDue, 2);
    $isApprovedOrSuspended = in_array($captain->kyc_status, ['approved', 'suspended'], true);
@endphp

@section('content')
{{-- 23-Point Summary Strip --}}
<div class="grid-4">
    <div class="kpi-card">
        <span class="kpi-card__label">نوع السائق والحالة</span>
        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px;">
            <span class="chip {{ $captain->isCompanyDriver() ? 'chip-company' : 'chip-independent' }}">
                {{ $captain->isCompanyDriver() ? 'سائق زهاب (شركة)' : 'سائق مستقل' }}
            </span>
            <span class="chip {{ $captain->kyc_status === 'approved' ? 'chip-done' : 'chip-waiting' }}">{{ $kycLabels[$captain->kyc_status] ?? $captain->kyc_status }}</span>
        </div>
        <div class="kpi-card__hint">المنطقة: {{ $captain->serviceArea?->name_ar ?? 'غير محددة' }} · التواجد: {{ $presenceLabels[$captain->assignments->contains('status', 'active') ? 'on_trip' : $captain->presence] ?? ($captain->presence ?: 'غير متصل') }}</div>
    </div>

    <div class="kpi-card">
        <span class="kpi-card__label">إحصائيات الطلبات والتقييم</span>
        <div class="kpi-card__value">{{ number_format((int)$captain->trips_count) }} <span class="unit">مكتمل</span></div>
        <div class="kpi-card__hint">ملغي: {{ $captain->cancelled_orders_count }} · مرفوض: {{ $captain->rejected_orders_count }} · التقييم: {{ $captain->rating_avg ?? '—' }}</div>
    </div>

    <div class="kpi-card">
        <span class="kpi-card__label">المكافآت والخصومات</span>
        <div class="kpi-card__value">{{ $statement['total_rewards'] }} <span class="unit">ر.س</span></div>
        <div class="kpi-card__hint">الخصومات المرحلة: {{ $statement['total_deductions'] }} ر.س</div>
    </div>

    <div class="kpi-card">
        <span class="kpi-card__label">الرصيد المالي (الدفتر)</span>
        <div class="kpi-card__value">{{ $statement['balance_sar'] }} <span class="unit">ر.س</span></div>
        <div class="kpi-card__hint">إجمالي المستحقات: {{ $statement['total_dues'] }} · المدفوعات: {{ $statement['total_paid'] }} ر.س</div>
    </div>
</div>

{{-- Quick Actions Bar --}}
<div class="panel" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
    @if ($captain->isIndependentDriver() && $captain->kyc_status !== 'approved')
        <form method="POST" action="{{ route('admin.captains.approve', $captain) }}">@csrf<button class="btn btn-success" type="submit">اعتماد السائق المستقل</button></form>
    @endif
    @if ($captain->kyc_status === 'suspended')
        <form method="POST" action="{{ route('admin.captains.activate', $captain) }}">@csrf<button class="btn btn-primary" type="submit">إعادة تفعيل</button></form>
    @else
        <form method="POST" action="{{ route('admin.captains.suspend', $captain) }}" style="display:flex;gap:6px;" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
            @csrf
            <input class="form-control" name="reason" placeholder="سبب الإيقاف..." style="width:200px;">
            <button class="btn btn-danger" type="submit">إيقاف السائق</button>
        </form>
    @endif
    @if ($captain->isIndependentDriver())
        <form method="POST" action="{{ route('admin.captains.reject', $captain) }}" style="display:flex;gap:6px;" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
            @csrf
            <input class="form-control" name="reason" placeholder="سبب رفض التوثيق..." style="width:200px;" required>
            <button class="btn btn-ghost" type="submit">رفض التوثيق</button>
        </form>
    @endif
</div>

{{-- Driver Entitlements Breakdown (Approved Independent Drivers ONLY) --}}
@if ($captain->isIndependentDriver() && $isApprovedOrSuspended)
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">إجمالي مستحقات السائق المستقل من الطلبات</h2>
        </div>
        <span class="chip chip-done" style="font-size:13.5px;padding:6px 14px;">
            إجمالي المستحق: {{ number_format($totalDriverEntitlement, 2) }} ر.س
        </span>
    </div>
    <div class="grid-4" style="margin-bottom:0;">
        <div class="kpi-card">
            <span class="kpi-card__label">مستحق مقابل التوصيل (صافي)</span>
            <div class="kpi-card__value">{{ number_format($netDeliveryDue, 2) }} <span class="unit">ر.س</span></div>
            <div class="kpi-card__hint">
                إجمالي التوصيل: {{ number_format($grossDelivery, 2) }} · الضريبة: -{{ number_format($totalTaxOnDelivery, 2) }} · عمولة التطبيق: -{{ number_format($totalAppCommission, 2) }} ر.س
            </div>
        </div>
        <div class="kpi-card">
            <span class="kpi-card__label">مستحق مقابل المشتريات (عهدة)</span>
            <div class="kpi-card__value">{{ number_format($purchasesDue, 2) }} <span class="unit">ر.س</span></div>
            <div class="kpi-card__hint is-up">لا تُطبّق عليها ضريبة أو عمولة للتطبيق (100% عهدة)</div>
        </div>
        <div class="kpi-card">
            <span class="kpi-card__label">إجمالي المستحق للسائق</span>
            <div class="kpi-card__value" style="color:var(--zh-action-dark);">{{ number_format($totalDriverEntitlement, 2) }} <span class="unit">ر.س</span></div>
            <div class="kpi-card__hint">مجموع صافي التوصيل + قيمة المشتريات لـ {{ $nonCancelledOrders->count() }} طلب غير ملغى</div>
        </div>
        <div class="kpi-card">
            <span class="kpi-card__label">ربح التطبيق من السائق</span>
            <div class="kpi-card__value" style="color:var(--zh-success);">{{ number_format($totalAppCommission, 2) }} <span class="unit">ر.س</span></div>
            <div class="kpi-card__hint">الضريبة على التطبيق من السائق: {{ number_format($totalTaxOnDelivery, 2) }} ر.س (على رسوم التوصيل)</div>
        </div>
    </div>
</div>
@endif

{{-- All Driver Orders Table (Approved/Active Drivers ONLY) --}}
@if ($isApprovedOrSuspended)
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">جميع طلبات السائق ({{ $driverOrders->count() }})</h2>
            <p class="panel__subtitle">
                {{ $captain->isCompanyDriver()
                    ? 'كافة الطلبات المسندة لسائق زهاب (التعويض عبر العقد والراتب — بدون عمولة تلقائية لكل طلب)'
                    : 'كافة الطلبات المسندة للسائق المستقل مع تفصيل المشتريات والتوصيل وصافي المستحق' }}
            </p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>رقم الطلب</th>
                <th>الخدمة</th>
                <th>الحالة</th>
                <th>المشتريات (عهدة)</th>
                <th>رسوم التوصيل</th>
                @if ($captain->isIndependentDriver())
                    <th>الضريبة / عمولة التطبيق</th>
                    <th>صافي مستحق السائق</th>
                @endif
                <th>التاريخ</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($driverOrders as $ord)
                @php
                    $stMeta = $orderStatusLabels[$ord->status] ?? ['label' => $ord->status, 'class' => 'chip-waiting'];
                    $ordDelivery = (float) ($ord->delivery_fee_sar > 0 ? $ord->delivery_fee_sar : ($ord->price_sar ?? 0));
                    $ordDeliveryNet = $ord->status === 'cancelled'
                        ? 0.00
                        : max(0, round($ordDelivery - (float) $ord->tax_sar - (float) $ord->platform_commission_sar, 2));
                    $ordPurchases = $ord->status === 'cancelled' ? 0.00 : (float) $ord->purchases_amount_sar;
                    $ordTotalDue = round($ordDeliveryNet + $ordPurchases, 2);
                @endphp
                <tr>
                    <td><a href="{{ route('admin.orders.show', $ord) }}"><strong>#{{ \Illuminate\Support\Str::substr($ord->public_id, -6) }}</strong></a></td>
                    <td>{{ $serviceLabels[$ord->service_type] ?? $ord->service_type }}</td>
                    <td><span class="chip {{ $stMeta['class'] }}">{{ $stMeta['label'] }}</span></td>
                    <td class="money">{{ number_format((float) $ord->purchases_amount_sar, 2) }} ر.س</td>
                    <td class="money">{{ number_format($ordDelivery, 2) }} ر.س</td>
                    @if ($captain->isIndependentDriver())
                        <td class="money">-{{ number_format((float) $ord->tax_sar, 2) }} / -{{ number_format((float) $ord->platform_commission_sar, 2) }}</td>
                        <td class="money" style="color:var(--zh-action-dark);">{{ number_format($ordTotalDue, 2) }} ر.س</td>
                    @endif
                    <td>{{ $ord->created_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $captain->isIndependentDriver() ? 8 : 6 }}" class="empty-state">لا توجد طلبات مسندة لهذا السائق بعد</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

<div class="{{ $captain->isCompanyDriver() ? 'grid-2' : '' }}">
    {{-- Edit Personal & Driver Type Info --}}
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:14px;">البيانات الشخصية والنوع والمنطقة</h2>
        <form method="POST" action="{{ route('admin.captains.update', $captain) }}">
            @csrf
            <div class="form-grid">
                <div class="form-field"><label>الاسم الكامل</label><input class="form-control" name="full_name" value="{{ $captain->full_name }}" required></div>
                <div class="form-field">
                    <label>نوع السائق</label>
                    <select class="form-control" name="driver_type">
                        <option value="company" @selected($captain->isCompanyDriver())>سائق زهاب (تابع للشركة)</option>
                        <option value="independent" @selected($captain->isIndependentDriver())>سائق مستقل</option>
                    </select>
                </div>
                <div class="form-field">
                    <label>فئة المركبة</label>
                    <select class="form-control" name="vehicle_class">
                        <option value="bike" @selected($captain->vehicle_class === 'bike')>دباب</option>
                        <option value="car" @selected($captain->vehicle_class === 'car')>سيارة</option>
                    </select>
                </div>
                <div class="form-field">
                    <label>المنطقة</label>
                    <select class="form-control" name="service_area_id">
                        <option value="">— غير محددة —</option>
                        @foreach ($areas as $a)
                            <option value="{{ $a->id }}" @selected((int)$captain->service_area_id === (int)$a->id)>{{ $a->name_ar }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field"><label>رقم الهوية</label><input class="form-control" name="national_id" value="{{ $captain->national_id }}"></div>
                <div class="form-field"><label>رقم الرخصة</label><input class="form-control" name="license_number" value="{{ $captain->license_number }}"></div>
                <div class="form-field"><label>انتهاء الرخصة</label><input class="form-control" type="date" name="license_expiry" value="{{ $captain->license_expiry?->toDateString() }}"></div>
                @if ($captain->isIndependentDriver())
                    <div class="form-field">
                        <label>تخصيص عمولة المنصة (للمستقل فقط)</label>
                        <select class="form-control" name="commission_override_type">
                            <option value="">القاعدة العامة للتسعير</option>
                            <option value="percent" @selected($captain->commission_override_type === 'percent')>نسبة مئوية %</option>
                            <option value="fixed" @selected($captain->commission_override_type === 'fixed')>مبلغ ثابت (ر.س)</option>
                        </select>
                    </div>
                    <div class="form-field"><label>قيمة العمولة المخصصة</label><input class="form-control" type="number" step="0.01" name="commission_override_value" value="{{ $captain->commission_override_value }}"></div>
                @endif
            </div>
            <button class="btn btn-primary" type="submit">حفظ التعديلات</button>
        </form>
    </div>

    {{-- Contract & Compensation Plan (Company Drivers ONLY) --}}
    @if ($captain->isCompanyDriver())
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:6px;">العقد وخطة التعويض المالي (سائق زهاب)</h2>
        <p class="panel__subtitle" style="margin-bottom:14px;">
            سائق الشركة: لا يُحتسب أجر لكل طلب تلقائياً — يُفعّل التعويض فقط حسب الخطة المعتمدة أدناه.
        </p>
        <form method="POST" action="{{ route('admin.captains.contracts.store', $captain) }}">
            @csrf
            <div class="form-grid">
                <div class="form-field"><label>رقم العقد (اختياري)</label><input class="form-control" name="contract_number" placeholder="تلقائي"></div>
                <div class="form-field"><label>بداية العقد *</label><input class="form-control" type="date" name="start_date" value="{{ now()->toDateString() }}" required></div>
                <div class="form-field"><label>نهاية العقد</label><input class="form-control" type="date" name="end_date"></div>
                <div class="form-field">
                    <label>نظام التعويض *</label>
                    <select class="form-control" name="plan_type" required>
                        @if ($captain->isCompanyDriver())
                            <option value="monthly_salary">راتب شهري</option>
                            <option value="per_shift">مستحقات حسب الوردية</option>
                            <option value="per_hour">مستحقات حسب ساعات العمل</option>
                            <option value="custom_contract">نظام تعاقدي مخصص</option>
                            <option value="manual_settlement">تسويات يدوية معتمدة</option>
                        @else
                            <option value="independent_commission">عمولة سائق مستقل</option>
                            <option value="manual_settlement">تسويات يدوية معتمدة</option>
                        @endif
                    </select>
                </div>
                <div class="form-field"><label>المبلغ الأساسي / الراتب (ر.س)</label><input class="form-control" type="number" step="0.01" name="base_amount_sar" value="0"></div>
                @if ($captain->isCompanyDriver())
                    <div class="form-field"><label>أجر الوردية (ر.س)</label><input class="form-control" type="number" step="0.01" name="shift_rate_sar"></div>
                    <div class="form-field"><label>أجر الساعة (ر.س)</label><input class="form-control" type="number" step="0.01" name="hourly_rate_sar"></div>
                @endif
            </div>
            <button class="btn btn-primary" type="submit">اعتماد العقد وخطة التعويض</button>
        </form>

        @if ($captain->compensationPlans->isNotEmpty())
            <div style="margin-top:14px;border-top:1px solid var(--zh-line);padding-top:10px;">
                <strong>الخطط المسجلة:</strong>
                @foreach ($captain->compensationPlans as $plan)
                    <div style="font-size:12.5px;padding:4px 0;">
                        <span class="chip {{ $plan->status === 'approved' ? 'chip-done' : 'chip-waiting' }}">{{ $plan->status === 'approved' ? 'معتمد' : 'قيد المراجعة' }}</span>
                        {{ $planTypeLabels[$plan->plan_type] ?? $plan->plan_type }} — أساسي: {{ $plan->base_amount_sar }} ر.س
                        @if ($plan->shift_rate_sar) · وردية: {{ $plan->shift_rate_sar }} @endif
                        @if ($plan->hourly_rate_sar) · ساعة: {{ $plan->hourly_rate_sar }} @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
    @endif
</div>

{{-- Documents + Bank Accounts + Vehicle --}}
<div class="{{ $isApprovedOrSuspended ? 'grid-3' : 'grid-2' }}">
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">مستندات التحقق والتوثيق</h2>
        <form method="POST" action="{{ route('admin.captains.documents.upload', $captain) }}" enctype="multipart/form-data" style="margin-bottom:12px;">
            @csrf
            <div class="form-field">
                <select class="form-control" name="doc_type">
                    <option value="national_id">الهوية الوطنية</option>
                    <option value="license">رخصة القيادة</option>
                    <option value="vehicle_registration">استمارة المركبة</option>
                    <option value="iban_certificate">شهادة الآيبان</option>
                    <option value="contract">العقد الموقع</option>
                </select>
            </div>
            <div class="form-field"><input class="form-control" type="file" name="file" required></div>
            <button class="btn btn-sm btn-primary" type="submit">رفع مستند</button>
        </form>
        @forelse ($captain->documents as $doc)
            @php $dSt = $docStatusLabels[$doc->status] ?? ['label' => $doc->status, 'class' => 'chip-selected']; @endphp
            <div style="padding:8px 0;border-top:1px solid var(--zh-line);font-size:12.5px;">
                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                    <strong>{{ $docTypeLabels[$doc->doc_type] ?? $doc->doc_type }}</strong>
                    <span class="chip {{ $dSt['class'] }}">{{ $dSt['label'] }}</span>
                    <a href="{{ route('admin.captains.documents.download', [$captain, $doc]) }}">تحميل</a>
                </div>
                <form method="POST" action="{{ route('admin.captains.documents.review', [$captain, $doc]) }}" style="display:flex;gap:4px;margin-top:6px;">
                    @csrf
                    <button class="btn btn-sm btn-success" name="decision" value="approve" type="submit">قبول</button>
                    <button class="btn btn-sm btn-danger" name="decision" value="reject" type="submit">رفض</button>
                </form>
            </div>
        @empty
            <p style="color:var(--zh-ink-3);font-size:13px;">لا توجد مستندات مرفوعة.</p>
        @endforelse
    </div>

    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">{{ $captain->isIndependentDriver() ? 'المركبات والحسابات البنكية' : 'مركبات سائق الشركة' }}</h2>
        <form method="POST" action="{{ route('admin.captains.vehicles.store', $captain) }}" style="margin-bottom:12px;">
            @csrf
            <div class="form-field"><input class="form-control" name="plate" placeholder="رقم اللوحة *" required></div>
            <div class="form-field"><input class="form-control" name="details" placeholder="الموديل واللون"></div>
            <input type="hidden" name="vehicle_class" value="{{ $captain->vehicle_class }}">
            <button class="btn btn-sm btn-primary" type="submit">ربط مركبة</button>
        </form>
        @if ($captain->isIndependentDriver())
            @foreach ($captain->bankAccounts as $bank)
                <div style="padding:8px 0;border-top:1px solid var(--zh-line);font-size:12.5px;">
                    <div dir="ltr">{{ $bank->iban }}</div>
                    <span class="chip {{ $bank->status === 'verified' ? 'chip-done' : 'chip-waiting' }}">{{ $bankStatusLabels[$bank->status] ?? $bank->status }}</span>
                    <form method="POST" action="{{ route('admin.captains.banks.verify', [$captain, $bank]) }}" style="display:inline-flex;gap:4px;margin-top:4px;">
                        @csrf
                        <button class="btn btn-sm btn-success" name="status" value="verified" type="submit">توثيق الآيبان</button>
                        <button class="btn btn-sm btn-danger" name="status" value="rejected" type="submit">رفض</button>
                    </form>
                </div>
            @endforeach
        @endif
    </div>

    @if ($isApprovedOrSuspended)
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">{{ $captain->isCompanyDriver() ? 'الورديات والمخالفات' : 'المخالفات' }}</h2>
        @if ($captain->isCompanyDriver())
            <form method="POST" action="{{ route('admin.captains.shifts.store', $captain) }}" style="margin-bottom:14px;">
                @csrf
                <div class="form-grid">
                    <div class="form-field"><label>التاريخ</label><input class="form-control" type="date" name="shift_date" value="{{ now()->toDateString() }}" required></div>
                    <div class="form-field"><label>الساعات</label><input class="form-control" type="number" step="0.5" name="hours_worked" value="8" required></div>
                </div>
                <input type="hidden" name="status" value="completed">
                <button class="btn btn-sm btn-primary" type="submit">تسجيل وردية مكتملة</button>
            </form>
        @endif
        <form method="POST" action="{{ route('admin.captains.violations.store', $captain) }}">
            @csrf
            <div class="form-field"><input class="form-control" name="violation_type" placeholder="نوع المخالفة..." required></div>
            <div class="form-field">
                <select class="form-control" name="severity">
                    <option value="low">منخفضة</option>
                    <option value="medium">متوسطة</option>
                    <option value="high">عالية</option>
                    <option value="critical">حرجة</option>
                </select>
            </div>
            <div class="form-field"><input class="form-control" name="description" placeholder="وصف المخالفة..." required></div>
            <button class="btn btn-sm btn-danger" type="submit">تسجيل مخالفة</button>
        </form>
    </div>
    @endif
</div>

{{-- Driver Financial Statement (كشف حساب السائق — Approved Drivers ONLY) --}}
@if ($isApprovedOrSuspended)
<div class="panel">
    <div class="panel__head">
        <h2 class="panel__title">كشف حساب السائق (الدفتر المالي غير القابل للتعديل)</h2>
        <a class="panel__link" href="{{ route('admin.finance.index', ['tab' => $captain->isCompanyDriver() ? 'company' : 'independent']) }}">إدارة التسويات والصرف</a>
    </div>
    <div class="table-wrap">
        <table class="zh-table">
            <thead><tr><th>المرجع</th><th>التصنيف</th><th>الاتجاه</th><th>المبلغ</th><th>الوصف</th><th>التاريخ</th></tr></thead>
            <tbody>
            @forelse ($statement['transactions'] as $tx)
                <tr>
                    <td>{{ $tx->reference_code }}</td>
                    <td>{{ $ledgerCategoryLabels[$tx->category] ?? $tx->category }}</td>
                    <td><span class="chip {{ $tx->direction === 'credit' ? 'chip-done' : 'chip-cancel' }}">{{ $tx->direction === 'credit' ? 'دائن' : 'مدين' }}</span></td>
                    <td class="money">{{ number_format((float)$tx->amount_sar, 2) }} ر.س</td>
                    <td>{{ $tx->description }}</td>
                    <td>{{ $tx->posted_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-state">لا توجد حركات مالية مسجلة لهذا السائق بعد</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
