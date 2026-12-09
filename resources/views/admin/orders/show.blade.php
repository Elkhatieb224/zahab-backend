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
            <div class="financial-line">
                <span>الخصومات والكوبونات {{ $order->coupon_code ? '('.$order->coupon_code.')' : '' }}</span>
                <span class="money">- {{ number_format((float)$order->discount_sar, 2) }} ر.س</span>
            </div>
            <div class="financial-line">
                <span>الضريبة (تُحتسب على رسوم التوصيل فقط)</span>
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
@endsection
