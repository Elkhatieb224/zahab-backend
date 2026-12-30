@extends('layouts.admin')

@section('title', 'النزاع '.$dispute->reference_number)
@section('heading', 'معالجة النزاع: '.$dispute->reference_number)
@section('subtitle', 'تصعيد النزاع أو إغلاقه مع مراجعة كاملة لتفاصيل الطلب والمندوب وتوثيق القرار')

@php
    use App\Enums\OrderStatus;
    use App\Enums\ServiceType;

    $statusLabels = [
        'open' => 'مفتوح',
        'in_progress' => 'قيد المعالجة',
        'escalated' => 'مصعّد للإدارة',
        'resolved' => 'تم الحل',
        'closed' => 'مغلق',
    ];

    $priorityLabels = [
        'urgent' => 'عاجلة',
        'high' => 'مرتفعة',
        'medium' => 'متوسطة',
        'low' => 'منخفضة',
    ];

    $issueLabels = [
        'purchase_discrepancy' => 'فرق مطابقة فاتورة المشتريات',
        'billing' => 'مشكلة مالية / فواتير',
        'delivery_delay' => 'تأخر في التوصيل',
        'missing_item' => 'نقص في الطلب',
        'driver_behavior' => 'سلوك السائق',
        'payment' => 'مشكلة في الدفع',
        'refund' => 'طلب استرداد',
        'other' => 'أخرى',
    ];

    $reconcileLabels = [
        'matched' => ['label' => 'متطابق', 'class' => 'chip-done'],
        'pending' => ['label' => 'بانتظار المطابقة', 'class' => 'chip-waiting'],
        'discrepancy' => ['label' => 'يوجد فرق مطابقة', 'class' => 'chip-cancel'],
    ];

    $serviceLabels = [
        'restaurant' => 'مطاعم',
        'grocery' => 'سوبرماركت ومقاضي',
        'pharmacy' => 'صيدلية',
        'parcel' => 'توصيل طرود',
        'errand' => 'مشوار خاص',
        'delivery' => 'توصيل',
    ];

    $paymentMethodLabels = [
        'mada' => 'مدى',
        'apple_pay' => 'Apple Pay',
        'wallet' => 'المحفظة',
        'cash' => 'نقدي (كاش)',
        'card' => 'بطاقة بنكية',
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

    $order = $dispute->order;
    $orderStatus = $order ? OrderStatus::tryFrom($order->status) : null;
    $orderStatusAr = $orderStatus?->labelAr() ?? ($orderStatusLabels[$order?->status ?? '']['label'] ?? ($order?->status ?? '—'));
    $orderStatusChip = $orderStatus?->chipClass() ?? ($orderStatusLabels[$order?->status ?? '']['class'] ?? 'chip-waiting');
    $orderService = $order ? ServiceType::tryFrom($order->service_type) : null;
    $orderServiceAr = $orderService?->labelAr() ?? ($serviceLabels[$order?->service_type ?? ''] ?? ($order?->service_type ?? '—'));
    $autoCalculatedTotal = $order
        ? round((float) $order->purchases_amount_sar + (float) $order->delivery_fee_sar + (float) ($order->extra_places_fee_sar ?? 0) + app(\App\Services\Pricing\CustomerOfferQuote::class)->operationalFee($order) + (float) $order->tax_sar - (float) $order->discount_sar, 2)
        : 0.00;
    $actualReceiptAmount = $order
        ? max(0, round((float) $order->purchases_amount_sar - (float) $order->reconciliation_diff_sar, 2))
        : 0.00;
    $captainUser = $order?->assignment?->captain;
    $captain = $captainUser?->captain;
@endphp

@section('content')
<div class="grid-2">
    <div class="panel">
        <div class="panel__head">
            <h2 class="panel__title">تفاصيل النزاع</h2>
            <span class="chip {{ in_array($dispute->status, ['resolved','closed'], true) ? 'chip-done' : 'chip-cancel' }}">
                {{ $statusLabels[$dispute->status] ?? $dispute->status }}
            </span>
        </div>
        <div style="font-size:13.5px;line-height:28px;">
            <div>
                <strong>نوع المشكلة:</strong> {{ $issueLabels[$dispute->issue_type] ?? $dispute->issue_type }}
                · <strong>الأولوية:</strong>
                <span class="chip {{ $dispute->priority === 'urgent' ? 'chip-cancel' : 'chip-waiting' }}">
                    {{ $priorityLabels[$dispute->priority] ?? $dispute->priority }}
                </span>
            </div>
            <div>
                <strong>مقدم الشكوى:</strong>
                {{ $dispute->complainant_type === 'captain' ? 'مندوب / سائق' : 'عميل' }}
                @if ($dispute->complainant?->phone)
                    (<span dir="ltr">{{ $dispute->complainant->phone }}</span>)
                @endif
            </div>
            <div>
                <strong>الطلب المرتبط:</strong>
                @if ($order)
                    <a href="{{ route('admin.orders.show', $order) }}" style="font-weight:700;">
                        #{{ \Illuminate\Support\Str::substr($order->public_id, -6) }} — {{ $order->title }}
                    </a>
                @else
                    غير مرتبط بطلب
                @endif
            </div>
            <div><strong>المبلغ المتنازع عليه:</strong> <span class="money">{{ number_format((float) ($dispute->disputed_amount_sar ?? 0), 2) }} ر.س</span></div>
            <div><strong>الوصف:</strong> {{ $dispute->description }}</div>
            @if ($dispute->final_decision)
                <hr style="border:none;border-top:1px solid var(--zh-line);margin:10px 0;">
                <div><strong>القرار النهائي:</strong> {{ $dispute->final_decision }}</div>
                <div><strong>سبب القرار:</strong> {{ $dispute->decision_reason }}</div>
                <div><strong>أغلق بواسطة:</strong> {{ $dispute->closedBy?->display_name }} ({{ $dispute->closed_at?->format('Y-m-d H:i') }})</div>
            @endif
        </div>
    </div>

    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">الإجراءات الإدارية</h2>
        @if (! in_array($dispute->status, ['resolved', 'closed'], true))
            <form method="POST" action="{{ route('admin.disputes.escalate', $dispute) }}" style="margin-bottom:16px;">
                @csrf
                <div class="form-field"><label>سبب التصعيد</label><input class="form-control" name="reason" required></div>
                <button class="btn btn-warn btn-sm" type="submit">تصعيد النزاع إلى أولوية عاجلة</button>
            </form>

            <form method="POST" action="{{ route('admin.disputes.close', $dispute) }}" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
                @csrf
                <div class="form-field"><label>القرار النهائي *</label><textarea class="form-control" name="final_decision" required></textarea></div>
                <div class="form-field"><label>توثيق سبب القرار *</label><textarea class="form-control" name="decision_reason" required></textarea></div>
                <div class="form-field">
                    <label>الحالة النهائية</label>
                    <select class="form-control" name="status">
                        <option value="resolved">تم الحل</option>
                        <option value="closed">مغلق</option>
                    </select>
                </div>
                <button class="btn btn-success" type="submit">اعتماد القرار وإغلاق النزاع</button>
            </form>
        @else
            <p style="color:var(--zh-ink-2);">تم إغلاق هذا النزاع وتوثيق قراره النهائي.</p>
        @endif
    </div>
</div>

{{-- Linked Order & Driver Full Verification Panel --}}
@if ($order)
@php
    $diffSar = (float) $order->reconciliation_diff_sar;
    $correctTotalByReceipt = round($actualReceiptAmount + (float) $order->delivery_fee_sar, 2);
@endphp
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">تفاصيل الطلب المرتبط والمندوب للتحقق من الشكوى</h2>
            <p class="panel__subtitle">
                رقم الطلب: #{{ \Illuminate\Support\Str::substr($order->public_id, -6) }} · {{ $order->title }}
            </p>
        </div>
        <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-primary btn-sm">فتح صفحة تفاصيل الطلب الكاملة</a>
    </div>

    @if ($diffSar != 0)
        <div class="alert alert-danger" style="line-height:24px;">
            <strong>توضيح سبب المشكلة (فرق سعر المنتجات):</strong><br>
            @if ($diffSar > 0)
                سجّل المندوب (<strong>{{ $captain?->full_name ?? 'المندوب' }}</strong>) سعر المنتجات بقيمة
                <strong>{{ number_format((float) $order->purchases_amount_sar, 2) }} ر.س</strong>،
                وهي <strong>أعلى من قيمة فاتورة المتجر الفعلية</strong>
                (<strong>{{ number_format($actualReceiptAmount, 2) }} ر.س</strong>)
                بفارق زيادة قدره <strong>{{ number_format($diffSar, 2) }} ر.س</strong>.
                <br>
                وبذلك دفع العميل إجمالي <strong>{{ number_format((float) $order->total_paid_sar, 2) }} ر.س</strong>
                بدلاً من <strong>{{ number_format($correctTotalByReceipt, 2) }} ر.س</strong>
                (الفاتورة الفعلية {{ number_format($actualReceiptAmount, 2) }} ر.س + التوصيل {{ number_format((float) $order->delivery_fee_sar, 2) }} ر.س).
            @else
                سجّل المندوب سعر المنتجات بقيمة <strong>{{ number_format((float) $order->purchases_amount_sar, 2) }} ر.س</strong>،
                وهي أقل من قيمة الفاتورة الفعلية بفارق <strong>{{ number_format(abs($diffSar), 2) }} ر.س</strong>.
            @endif
        </div>
    @endif

    <div class="grid-2" style="margin-bottom:0;">
        <div class="table-wrap">
            <table class="zh-table">
                <tbody>
                <tr>
                    <th style="width:170px;">نوع الخدمة</th>
                    <td>{{ $orderServiceAr }}</td>
                </tr>
                <tr>
                    <th>حالة الطلب</th>
                    <td><span class="chip {{ $orderStatusChip }}">{{ $orderStatusAr }}</span></td>
                </tr>
                <tr>
                    <th>العميل</th>
                    <td>
                        <strong>{{ $order->customerProfile?->full_name ?? '—' }}</strong>
                        @if ($order->customer?->phone)
                            · <span dir="ltr">{{ $order->customer->phone }}</span>
                        @endif
                        @if ($order->customer_user_id)
                            · <a href="{{ route('admin.customers.show', $order->customer_user_id) }}">ملف العميل</a>
                        @endif
                    </td>
                </tr>
                <tr>
                    <th>المندوب (السائق)</th>
                    <td>
                        @if ($captain)
                            <strong>{{ $captain->full_name }}</strong>
                            <span class="chip {{ $captain->isCompanyDriver() ? 'chip-company' : 'chip-independent' }}">
                                {{ $captain->isCompanyDriver() ? 'سائق زهاب (شركة)' : 'سائق مستقل' }}
                            </span>
                            @if ($captainUser?->phone)
                                · <span dir="ltr">{{ $captainUser->phone }}</span>
                            @endif
                            · <a href="{{ route('admin.captains.show', $captain) }}">ملف المندوب</a>
                        @else
                            <span style="color:var(--zh-ink-3);">لم يُسند لمندوب</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <th>المنطقة</th>
                    <td>{{ $order->serviceArea?->name_ar ?? '—' }}</td>
                </tr>
                <tr>
                    <th>عنوان الاستلام / التسليم</th>
                    <td>{{ $order->pickup_address ?? '—' }} ← {{ $order->delivery_address ?? '—' }}</td>
                </tr>
                </tbody>
            </table>
        </div>

        <div class="table-wrap">
            <table class="zh-table">
                <tbody>
                <tr>
                    <th style="width:195px;">سعر المنتجات المسجّل من المندوب</th>
                    <td class="money">{{ number_format((float) $order->purchases_amount_sar, 2) }} ر.س</td>
                </tr>
                @if ((float) $order->reconciliation_diff_sar != 0)
                <tr>
                    <th>سعر المنتجات في فاتورة المتجر</th>
                    <td class="money">{{ number_format($actualReceiptAmount, 2) }} ر.س</td>
                </tr>
                @endif
                <tr>
                    <th>رسوم التوصيل + الضريبة</th>
                    <td class="money">
                        {{ number_format((float) $order->delivery_fee_sar, 2) }} ر.س
                        @if ((float) $order->tax_sar > 0)
                            <span style="color:var(--zh-ink-3);font-weight:500;">(+ {{ number_format((float) $order->tax_sar, 2) }} ضريبة)</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <th>المبلغ الفعلي المدفوع في الطلب</th>
                    <td class="money" style="color:var(--zh-action-dark);font-size:15px;">
                        {{ number_format((float) $order->total_paid_sar, 2) }} ر.س
                        <span style="font-size:11.5px;color:var(--zh-ink-3);font-weight:500;">(محسوب تلقائياً: {{ number_format($autoCalculatedTotal, 2) }} ر.س)</span>
                    </td>
                </tr>
                <tr>
                    <th>حالة مطابقة المشتريات</th>
                    <td>
                        @php $rec = $reconcileLabels[$order->reconciliation_status] ?? ['label' => $order->reconciliation_status ?? '—', 'class' => 'chip-waiting']; @endphp
                        <span class="chip {{ $rec['class'] }}">{{ $rec['label'] }}</span>
                        @if ((float) $order->reconciliation_diff_sar != 0)
                            · <strong style="color:var(--zh-danger);">الفرق: {{ number_format((float) $order->reconciliation_diff_sar, 2) }} ر.س</strong>
                        @endif
                    </td>
                </tr>
                <tr>
                    <th>طريقة وحالة الدفع</th>
                    <td>{{ $paymentMethodLabels[$order->payment_method ?? ''] ?? ($order->payment_method ?? '—') }} · {{ $order->payment_status === 'paid' ? 'مدفوع' : ($order->payment_status === 'refunded' ? 'مسترد' : ($order->payment_status ?? '—')) }}</td>
                </tr>
                <tr>
                    <th>تاريخ الإنشاء / الاكتمال</th>
                    <td>{{ $order->created_at?->format('Y-m-d H:i') }} @if($order->completed_at) · اكتمل: {{ $order->completed_at->format('Y-m-d H:i') }} @endif</td>
                </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
@endif

<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">سجل الإجراءات</h2>
    <div class="table-wrap">
        <table class="zh-table">
            <thead><tr><th>الإجراء</th><th>بواسطة</th><th>التفاصيل</th><th>الوقت</th></tr></thead>
            <tbody>
            @forelse ($dispute->action_log_json ?? [] as $entry)
                <tr>
                    <td><strong>{{ $entry['action'] ?? '—' }}</strong></td>
                    <td>مشرف #{{ $entry['by_admin_id'] ?? '—' }}</td>
                    <td>{{ $entry['reason'] ?? ($entry['decision'] ?? '—') }}</td>
                    <td>{{ $entry['at'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="empty-state">لا توجد إجراءات مسجلة</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
