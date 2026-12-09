@extends('layouts.admin')

@section('title', __('admin.nav.orders'))
@section('heading', __('admin.nav.orders'))
@section('subtitle', 'إدارة جميع الطلبات مع الفصل المالي بين المشتريات ورسوم التوصيل والعمولات')

@php
    use App\Enums\OrderStatus;
    use App\Enums\ServiceType;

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

    $paymentStatusLabels = [
        'paid' => ['label' => 'مدفوع', 'class' => 'chip-done'],
        'captured' => ['label' => 'مدفوع', 'class' => 'chip-done'],
        'unpaid' => ['label' => 'غير مدفوع', 'class' => 'chip-waiting'],
        'pending' => ['label' => 'قيد الدفع', 'class' => 'chip-waiting'],
        'partially_refunded' => ['label' => 'مسترد جزئياً', 'class' => 'chip-selected'],
        'refunded' => ['label' => 'مسترد بالكامل', 'class' => 'chip-cancel'],
        'failed' => ['label' => 'فشل الدفع', 'class' => 'chip-cancel'],
    ];
@endphp

@section('content')
<div class="panel">
    <form class="filters" method="GET" action="{{ route('admin.orders.index') }}">
        <input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="رقم الطلب، العميل، السائق...">
        <select class="form-control" name="status">
            <option value="">كل الحالات</option>
            @foreach (OrderStatus::cases() as $st)
                <option value="{{ $st->value }}" @selected(request('status') === $st->value)>{{ $st->labelAr() }}</option>
            @endforeach
        </select>
        <select class="form-control" name="service_type">
            <option value="">كل الخدمات</option>
            @foreach (ServiceType::cases() as $sv)
                @if ($sv->createsOrder())
                    <option value="{{ $sv->value }}" @selected(request('service_type') === $sv->value)>{{ $sv->labelAr() }}</option>
                @endif
            @endforeach
        </select>
        <select class="form-control" name="driver_type">
            <option value="">كل أنواع السائقين</option>
            <option value="company" @selected(request('driver_type') === 'company')>سائقو الشركة</option>
            <option value="independent" @selected(request('driver_type') === 'independent')>السائقون المستقلون</option>
        </select>
        <select class="form-control" name="service_area_id">
            <option value="">كل المناطق</option>
            @foreach ($areas as $a)
                <option value="{{ $a->id }}" @selected((string)request('service_area_id') === (string)$a->id)>{{ $a->name_ar }}</option>
            @endforeach
        </select>
        <select class="form-control" name="payment_status">
            <option value="">حالة الدفع</option>
            <option value="unpaid" @selected(request('payment_status') === 'unpaid')>غير مدفوع</option>
            <option value="captured" @selected(request('payment_status') === 'captured')>مدفوع</option>
            <option value="partially_refunded" @selected(request('payment_status') === 'partially_refunded')>مسترد جزئياً</option>
            <option value="refunded" @selected(request('payment_status') === 'refunded')>مسترد بالكامل</option>
        </select>
        <input class="form-control" type="date" name="from" value="{{ request('from') }}">
        <input class="form-control" type="date" name="to" value="{{ request('to') }}">
        <label style="display:flex;align-items:center;gap:6px;font-size:13px;">
            <input type="checkbox" name="disputed_only" value="1" @checked(request()->boolean('disputed_only'))> المتنازع عليها فقط
        </label>
        <select class="form-control" name="per_page" onchange="this.form.submit()" aria-label="عدد الطلبات في الصفحة" style="min-width:130px;">
            <option value="10" @selected(($perPageParam ?? '10') === '10')>عرض 10</option>
            <option value="20" @selected(($perPageParam ?? '10') === '20')>عرض 20</option>
            <option value="30" @selected(($perPageParam ?? '10') === '30')>عرض 30</option>
            <option value="all" @selected(($perPageParam ?? '10') === 'all')>عرض الكل</option>
        </select>
        <button class="btn btn-primary" type="submit">تصفية</button>
        <a class="btn btn-ghost" href="{{ route('admin.orders.index') }}">إعادة ضبط</a>
    </form>

    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>رقم الطلب</th>
                <th>العميل</th>
                <th>السائق ونوعه</th>
                <th>الخدمة</th>
                <th>الحالة</th>
                <th>المشتريات</th>
                <th>التوصيل</th>
                <th>الخصم / الضريبة</th>
                <th>المدفوع</th>
                <th>حالة الدفع</th>
                <th>التاريخ</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($orders as $order)
                @php
                    $st = OrderStatus::tryFrom($order->status);
                    $sv = ServiceType::tryFrom($order->service_type);
                    $drv = $order->assignment?->captain?->captain;
                @endphp
                <tr>
                    <td>
                        <a href="{{ route('admin.orders.show', $order) }}"><strong>#{{ \Illuminate\Support\Str::substr($order->public_id, -6) }}</strong></a>
                        @if ($order->is_disputed) <span class="chip chip-cancel">نزاع</span> @endif
                    </td>
                    <td>{{ $order->customerProfile?->full_name ?? '—' }}</td>
                    <td>
                        @if ($drv)
                            {{ $drv->full_name }}
                            <span class="chip {{ $drv->isCompanyDriver() ? 'chip-company' : 'chip-independent' }}">{{ $drv->isCompanyDriver() ? 'شركة' : 'مستقل' }}</span>
                        @else
                            —
                        @endif
                    </td>
                    <td>{{ $sv?->labelAr() ?? ($serviceLabels[$order->service_type] ?? $order->service_type) }}</td>
                    <td><span class="chip {{ $st?->chipClass() ?? ($orderStatusLabels[$order->status]['class'] ?? 'chip-waiting') }}">{{ $st?->labelAr() ?? ($orderStatusLabels[$order->status]['label'] ?? $order->status) }}</span></td>
                    <td class="money">{{ number_format((float)$order->purchases_amount_sar, 2) }} ر.س</td>
                    <td class="money">{{ number_format((float)($order->delivery_fee_sar > 0 ? $order->delivery_fee_sar : ($order->price_sar ?? 0)), 2) }} ر.س</td>
                    <td class="money">-{{ number_format((float)$order->discount_sar, 2) }} / +{{ number_format((float)$order->tax_sar, 2) }}</td>
                    <td class="money">{{ number_format((float)$order->total_paid_sar, 2) }} ر.س</td>
                    @php $payMeta = $paymentStatusLabels[$order->payment_status] ?? ['label' => $order->payment_status ?: '—', 'class' => 'chip-waiting']; @endphp
                    <td><span class="chip {{ $payMeta['class'] }}">{{ $payMeta['label'] }}</span></td>
                    <td>{{ $order->created_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty-state">لا توجد طلبات مطابقة</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">{{ $orders->links() }}</div>
</div>
@endsection
