@extends('layouts.admin')

@section('title', 'تفاصيل الطلب #'.\Illuminate\Support\Str::substr($order->public_id, -6))
@section('heading', 'تفاصيل الطلب #'.\Illuminate\Support\Str::substr($order->public_id, -6))
@section('subtitle', 'عرض للاطلاع والتدقيق — الفصل المالي الكامل بين المشتريات ورسوم التوصيل وسجل الحالات')

@php
    use App\Enums\OrderStatus;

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

    $reconcileLabels = [
        'matched' => ['label' => 'متطابق', 'class' => 'chip-done'],
        'pending' => ['label' => 'بانتظار المطابقة', 'class' => 'chip-waiting'],
        'discrepancy' => ['label' => 'يوجد فرق مطابقة', 'class' => 'chip-cancel'],
    ];

    $paymentMethodLabels = [
        'mada' => 'مدى',
        'apple_pay' => 'Apple Pay',
        'wallet' => 'المحفظة',
        'cash' => 'نقدي (كاش)',
        'card' => 'بطاقة بنكية',
    ];

    $actorLabels = [
        'admin' => 'الإدارة',
        'customer' => 'العميل',
        'captain' => 'المندوب',
        'system' => 'النظام',
    ];

    $attemptLabels = [
        'searching' => ['label' => 'جارٍ البحث', 'class' => 'chip-waiting'],
        'accepted' => ['label' => 'تم قبول عرض', 'class' => 'chip-done'],
        'expired' => ['label' => 'انتهت المدة', 'class' => 'chip-cancel'],
        'cancelled' => ['label' => 'توقف البحث', 'class' => 'chip-cancel'],
    ];

    $endReasonLabels = [
        'no_drivers' => 'لا يوجد سائقون متاحون',
        'no_offers' => 'لم يتقدم أي سائق بعرض',
        'offers_expired' => 'انتهت المهلة قبل اختيار عرض',
        'offer_window_expired' => 'انتهت مهلة العروض',
        'customer_cancel' => 'إلغاء من العميل',
        'customer_cancelled' => 'ألغاه العميل',
        'captain_cancelled' => 'اعتذر السائق',
        'admin_cancelled' => 'ألغته الإدارة',
        'admin_assigned' => 'إسناد من الإدارة',
        'admin_forced_status' => 'تغيير الحالة من الإدارة',
        'offer_accepted' => 'قبل العميل عرضًا',
        'other_offer_accepted' => 'قُبل عرض آخر',
        'order_cancelled' => 'أُلغي الطلب',
        'captain_busy' => 'انشغل السائق بطلب آخر',
        'captain_withdrew' => 'سحبه السائق',
        'admin_voided' => 'أبطلته الإدارة',
        'current_trip_delayed' => 'طلب السائق الحالي سيتأخر',
        'too_far' => 'المسافة بعيدة',
        'vehicle_problem' => 'عطل في المركبة',
        'personal_reason' => 'ظرف طارئ',
        'customer_unreachable' => 'تعذر التواصل مع العميل',
        'other' => 'سبب آخر',
    ];

    $offerStatusLabels = [
        'pending' => 'بانتظار العميل', 'accepted' => 'مقبول', 'rejected' => 'مرفوض',
        'withdrawn' => 'مسحوب', 'expired' => 'منتهٍ', 'voided' => 'ملغى',
    ];

    $tripPointLabels = ['start' => 'البداية', 'end' => 'النهاية', 'handover' => 'نقل لسائق آخر'];

    $status = OrderStatus::tryFrom($order->status);
    $statusLabel = $status?->labelAr() ?? ($orderStatusLabels[$order->status]['label'] ?? $order->status);
    $statusChip = $status?->chipClass() ?? ($orderStatusLabels[$order->status]['class'] ?? 'chip-waiting');
    $recMeta = $reconcileLabels[$order->reconciliation_status] ?? ['label' => $order->reconciliation_status ?? '—', 'class' => 'chip-waiting'];
    $driver = $order->assignment?->captain?->captain;
    $deliveryFee = (float) ($order->delivery_fee_sar > 0 ? $order->delivery_fee_sar : ($order->price_sar ?? 0));
    $linkedDispute = \App\Models\Dispute::query()->where('order_id', $order->id)->latest('id')->first();
@endphp

@section('content')
@if ($isLocationStale)
    <div class="alert alert-danger">تنبيه تتبع: توقف تحديث موقع السائق منذ أكثر من {{ $staleMinutes }} دقيقة (آخر تحديث: {{ $latestLocation->recorded_at->diffForHumans() }}).</div>
@endif

{{-- Top Financial Separation Card + Order Meta --}}
<div class="grid-2">
    <div class="panel">
        <div class="panel__head">
            <h2 class="panel__title">الفصل المالي للطلب (المشتريات ≠ التوصيل ≠ إيراد المنصة)</h2>
            @if ($linkedDispute)
                <a href="{{ route('admin.disputes.show', $linkedDispute) }}" class="chip chip-cancel" style="font-weight:700;">
                    شكوى مرتبطة ({{ $linkedDispute->reference_number }}) ← عرض الشكوى
                </a>
            @else
                <span class="chip chip-done">لا توجد شكاوى</span>
            @endif
        </div>
        <div class="financial-box">
            <div class="financial-line">
                <span>قيمة الأغراض / المشتريات الفعلية (عهدة غير محسوبة كإيراد)</span>
                <span class="money">{{ number_format((float)$order->purchases_amount_sar, 2) }} ر.س</span>
            </div>
            <div class="financial-line">
                <span>رسوم التوصيل</span>
                <span class="money">{{ number_format($deliveryFee, 2) }} ر.س</span>
            </div>
            @if ((float) ($order->extra_places_fee_sar ?? 0) > 0)
            <div class="financial-line">
                <span>رسوم أماكن إضافية</span>
                <span class="money">{{ number_format((float) $order->extra_places_fee_sar, 2) }} ر.س</span>
            </div>
            @endif
            @php $operationalFee = app(\App\Services\Pricing\CustomerOfferQuote::class)->operationalFee($order); @endphp
            @if ($operationalFee > 0)
            <div class="financial-line">
                <span>التكاليف التشغيلية</span>
                <span class="money">{{ number_format($operationalFee, 2) }} ر.س</span>
            </div>
            @endif
            <div class="financial-line">
                <span>الخصومات والكوبونات {{ $order->coupon_code ? '('.$order->coupon_code.')' : '' }}</span>
                <span class="money">- {{ number_format((float)$order->discount_sar, 2) }} ر.س</span>
            </div>
            <div class="financial-line">
                <span>الضريبة (تُحتسب على رسوم التوصيل والأماكن الإضافية)</span>
                <span class="money">+ {{ number_format((float)$order->tax_sar, 2) }} ر.س</span>
            </div>
            <div class="financial-line">
                <span>عمولة التطبيق (تُحتسب من رسوم التوصيل فقط)</span>
                <span class="money">{{ number_format((float)$order->platform_commission_sar, 2) }} ر.س</span>
            </div>
            <div class="financial-line">
                <span>الإجمالي المدفوع ({{ $paymentMethodLabels[$order->payment_method ?? ''] ?? ($order->payment_method ?? '—') }})</span>
                <span class="money">{{ number_format((float)$order->total_paid_sar, 2) }} ر.س</span>
            </div>
        </div>
    </div>

    <div class="panel">
        <div class="panel__head">
            <h2 class="panel__title">البيانات والأطراف والتوقيتات</h2>
            <span class="chip {{ $statusChip }}">{{ $statusLabel }}</span>
        </div>
        <div style="font-size:13.5px;line-height:28px;">
            <div><strong>العميل:</strong> {{ $order->customerProfile?->full_name ?? '—' }} (<span dir="ltr">{{ $order->customerProfile?->user?->phone ?? '—' }}</span>)</div>
            <div><strong>المندوب (السائق):</strong> {{ $driver?->full_name ?? 'لم يُسند بعد' }}
                @if ($driver) <span class="chip {{ $driver->isCompanyDriver() ? 'chip-company' : 'chip-independent' }}">{{ $driver->isCompanyDriver() ? 'سائق شركة' : 'سائق مستقل' }}</span> @endif
            </div>
            <div><strong>المنطقة:</strong> {{ $order->serviceArea?->name_ar ?? '—' }}</div>
            <div><strong>موقع الاستلام:</strong> {{ $order->pickup_address ?? '—' }}</div>
            <div><strong>موقع التسليم:</strong> {{ $order->delivery_address ?? '—' }}</div>
            <div><strong>الإنشاء:</strong> {{ $order->created_at?->format('Y-m-d H:i') }} · <strong>القبول:</strong> {{ $order->accepted_at?->format('H:i') ?? '—' }}</div>
            <div><strong>الاستلام:</strong> {{ $order->picked_up_at?->format('H:i') ?? '—' }} · <strong>بدء التوصيل:</strong> {{ $order->on_the_way_at?->format('H:i') ?? '—' }} · <strong>التسليم:</strong> {{ $order->completed_at?->format('H:i') ?? '—' }}</div>
        </div>
    </div>
</div>

{{-- Receipts + Status History (Read-Only) --}}
<div class="grid-2">
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">إيصالات الشراء والدفع وفاتورة المشتريات</h2>
        @if ($order->invoice)
            <p style="font-size:13px;"><strong>بنود الفاتورة:</strong></p>
            @foreach ($order->invoice->lines as $line)
                <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid var(--zh-line);font-size:13px;">
                    <span>{{ $line->title }}</span>
                    <span class="money">{{ number_format((float)$line->amount_sar, 2) }} ر.س</span>
                </div>
            @endforeach
        @else
            <div class="empty-state" style="padding:24px 12px;">لا توجد بنود فاتورة مرفقة لهذا الطلب.</div>
        @endif
    </div>

    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">سجل تغيير حالات الطلب</h2>
        <div class="table-wrap">
            <table class="zh-table">
                <thead><tr><th>من</th><th>إلى</th><th>المنفذ</th><th>السبب</th><th>الوقت</th></tr></thead>
                <tbody>
                @forelse ($order->statusHistories as $h)
                    <tr>
                        <td>{{ $h->from_status ? ($orderStatusLabels[$h->from_status]['label'] ?? $h->from_status) : '—' }}</td>
                        <td><strong>{{ $orderStatusLabels[$h->to_status]['label'] ?? $h->to_status }}</strong></td>
                        <td>{{ $actorLabels[$h->actor_type] ?? $h->actor_type }} {{ $h->actor_id ? '#'.$h->actor_id : '' }}</td>
                        <td>{{ $h->reason ?? '—' }}</td>
                        <td>{{ $h->created_at?->format('Y-m-d H:i:s') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty-state">لا توجد تغييرات مسجلة بعد</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@if ($order->status === 'cancelled')
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">تفاصيل الإلغاء</h2>
        <div style="font-size:13.5px;line-height:28px;">
            <div><strong>الجهة:</strong> {{ $actorLabels[$order->cancelled_by_actor] ?? ($order->cancelled_by_actor ?? '—') }}
                @if ($order->cancelled_by_actor === 'captain') ({{ $driver?->full_name ?? '#'.$order->cancelled_by_user_id }}) @endif
            </div>
            <div><strong>السبب:</strong> {{ $endReasonLabels[$order->cancel_reason] ?? ($order->cancel_reason ?? '—') }}</div>
            @if ($order->cancel_note)
                <div><strong>التوضيح:</strong> {{ $order->cancel_note }}</div>
            @endif
            <div><strong>الوقت:</strong> {{ $order->cancelled_at?->format('Y-m-d H:i:s') ?? '—' }}</div>
        </div>

        @if ($cancellationDeductions->isNotEmpty())
            <div style="margin-top:14px;">
                <strong>الخصومات الموقعة على هذا الإلغاء</strong>
                @foreach ($cancellationDeductions as $deduction)
                    <div style="font-size:13.5px;line-height:26px;">
                        {{ number_format((float) $deduction->amount_sar, 2) }} ر.س
                        · {{ $deduction->reason }}
                        · {{ $deduction->approval_status === 'approved' ? 'معتمد ومرحّل' : $deduction->approval_status }}
                    </div>
                @endforeach
            </div>
        @endif

        @php
            $canDeduct = in_array('system.super', $adminPermissions ?? [], true)
                || in_array('deductions.manage', $adminPermissions ?? [], true);
            $cancelCaptainId = (int) ($order->cancelled_by_user_id ?: $order->assignment?->captain_user_id);
        @endphp
        @if ($order->cancelled_by_actor === 'captain' && $canDeduct && $cancelCaptainId > 0)
            <form method="POST" action="{{ route('admin.orders.cancellation-deduction', $order) }}" style="margin-top:16px;">
                @csrf
                <strong>توقيع خصم على السائق</strong>
                <div class="form-grid" style="margin-top:10px;">
                    <div class="form-field">
                        <label>المبلغ (ر.س) *</label>
                        <input class="form-control" type="number" step="0.01" min="0.01" name="amount_sar" required>
                    </div>
                    <div class="form-field">
                        <label>التصنيف</label>
                        <select class="form-control" name="category">
                            <option value="operational_violation">مخالفة تشغيلية</option>
                            <option value="policy_breach">عدم الالتزام بالسياسات</option>
                            <option value="administrative">خصم إداري معتمد</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>سبب الخصم *</label>
                        <input class="form-control" name="reason" required maxlength="500" value="إلغاء الطلب بعد قبول العميل: {{ $endReasonLabels[$order->cancel_reason] ?? ($order->cancel_reason ?? '') }}">
                    </div>
                </div>
                <button class="btn btn-danger" type="submit" style="margin-top:12px;">توقيع الخصم</button>
            </form>
        @endif
    </div>
@endif

<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">محاولات البحث عن سائق</h2>
    @forelse ($order->searchAttempts as $attempt)
        <div style="font-size:13.5px;line-height:28px;margin-top:10px;">
            <strong>المحاولة {{ $attempt->attempt_no }}</strong>
            <span class="chip {{ $attemptLabels[$attempt->status]['class'] ?? 'chip-waiting' }}">{{ $attemptLabels[$attempt->status]['label'] ?? $attempt->status }}</span>
            @if ($attempt->end_reason) · {{ $endReasonLabels[$attempt->end_reason] ?? $attempt->end_reason }} @endif
            · النطاق {{ $attempt->current_radius_km }} من {{ $attempt->max_radius_km }} كم · المرحلة {{ $attempt->stage }}
            · {{ $attempt->started_at?->format('Y-m-d H:i:s') }} ← {{ $attempt->ended_at?->format('H:i:s') ?? 'مستمرة' }}
        </div>
        @php $attemptOffers = $order->offers->where('search_attempt_id', $attempt->id)->keyBy('captain_user_id'); @endphp
        <div class="table-wrap">
            <table class="zh-table">
                <thead><tr><th>السائق</th><th>المرحلة</th><th>المسافة</th><th>وصله عن طريق</th><th>العرض</th><th>الوقت</th></tr></thead>
                <tbody>
                @forelse ($attempt->recipients as $recipient)
                    @php $offer = $attemptOffers->get($recipient->captain_user_id); @endphp
                    <tr>
                        <td>{{ $recipient->captainProfile?->full_name ?? '#'.$recipient->captain_user_id }}</td>
                        <td>{{ $recipient->stage }}</td>
                        <td>{{ number_format((float) $recipient->distance_km, 1) }} كم</td>
                        <td>{{ $recipient->channel === 'push' ? 'إشعار' : 'قائمة الطلبات' }}</td>
                        <td>
                            @if ($offer)
                                {{ number_format((float) $offer->price_sar, 2) }} ر.س · {{ $offerStatusLabels[$offer->status] ?? $offer->status }}
                                @if ($offer->closed_reason) ({{ $endReasonLabels[$offer->closed_reason] ?? $offer->closed_reason }}) @endif
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $recipient->created_at?->format('H:i:s') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty-state">لم يصل الطلب إلى أي سائق في هذه المحاولة</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @empty
        <div class="empty-state" style="padding:24px 12px;">لا توجد محاولات بحث مسجلة لهذا الطلب.</div>
    @endforelse
</div>

@if ($order->tripPoints->isNotEmpty())
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">نقاط الرحلة المحفوظة</h2>
        @foreach ($order->tripPoints as $point)
            <div style="font-size:13.5px;line-height:28px;">
                <strong>{{ $tripPointLabels[$point->kind] ?? $point->kind }}:</strong>
                <span dir="ltr">{{ $point->lat }}, {{ $point->lng }}</span> · {{ $point->recorded_at?->format('Y-m-d H:i:s') }}
            </div>
        @endforeach
    </div>
@endif
@endsection
