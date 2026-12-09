@extends('layouts.admin')

@section('title', __('admin.nav.dashboard'))
@section('heading', __('admin.nav.dashboard'))
@section('subtitle', 'لوحة تحكم وإدارة زهاب')

@php
    use App\Enums\OrderStatus;
    use App\Enums\ServiceType;
    $weekMax = max(1, ...array_column($weekSeries, 'count'));
@endphp

@section('content')
{{-- Operational & Financial Alerts Banner --}}
@if (array_sum($alerts) > 0)
<div class="alert alert-warn" style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;">
    <strong>تنبيهات تشغيلية ومالية:</strong>
    @if ($alerts['pending_kyc'] > 0)
        <a href="{{ route('admin.captains.index', ['kyc_status' => 'submitted']) }}" class="chip chip-waiting">{{ $alerts['pending_kyc'] }} سائقين بانتظار المراجعة</a>
    @endif
    @if ($alerts['pending_withdrawals'] > 0)
        <a href="{{ route('admin.withdrawals.index') }}" class="chip chip-waiting">{{ $alerts['pending_withdrawals'] }} طلبات سحب معلقة</a>
    @endif
    @if ($alerts['open_disputes'] > 0)
        <a href="{{ route('admin.disputes.index') }}" class="chip chip-cancel">{{ $alerts['open_disputes'] }} نزاعات مفتوحة</a>
    @endif
    @if ($alerts['purchase_discrepancies'] > 0)
        <a href="{{ route('admin.orders.index') }}" class="chip chip-cancel">{{ $alerts['purchase_discrepancies'] }} فروقات مطابقة مشتريات</a>
    @endif
    @if ($alerts['pending_rewards'] > 0)
        <a href="{{ route('admin.rewards.index') }}" class="chip chip-selected">{{ $alerts['pending_rewards'] }} مكافآت بانتظار الاعتماد</a>
    @endif
    @if ($alerts['pending_refunds'] > 0)
        <a href="{{ route('admin.finance.index', ['tab' => 'refunds']) }}" class="chip chip-cancel">{{ $alerts['pending_refunds'] }} طلبات استرداد معلقة</a>
    @endif
</div>
@endif

{{-- A01 Primary KPI Strip (Figma exact design) --}}
<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-card__top">
            <span class="kpi-card__label">طلبات اليوم</span>
            <span class="kpi-card__icon kpi-card__icon--orders">
                <img src="{{ asset('images/admin/icon-orders-kpi.svg') }}" alt="">
            </span>
        </div>
        <div class="kpi-card__value">{{ number_format($kpis['orders_today']) }}</div>
        <div class="kpi-card__hint {{ ($kpis['orders_delta_pct'] ?? 0) >= 0 ? 'is-up' : 'is-down' }}">
            @if ($kpis['orders_delta_pct'] !== null)
                {{ $kpis['orders_delta_pct'] >= 0 ? '+'.$kpis['orders_delta_pct'] : $kpis['orders_delta_pct'] }}% عن أمس
            @else
                إجمالي الطلبات: {{ number_format($ops['total_orders']) }}
            @endif
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-card__top">
            <span class="kpi-card__label">قيد التنفيذ</span>
            <span class="kpi-card__icon kpi-card__icon--progress">
                <img src="{{ asset('images/admin/icon-clock.svg') }}" alt="">
            </span>
        </div>
        <div class="kpi-card__value">{{ number_format($kpis['in_progress']) }}</div>
        <div class="kpi-card__hint">{{ number_format($kpis['waiting_offers']) }} بانتظار العروض · {{ number_format($ops['disputed_orders']) }} متنازع عليها</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-card__top">
            <span class="kpi-card__label">المكتملة (اليوم)</span>
            <span class="kpi-card__icon kpi-card__icon--done">
                <img src="{{ asset('images/admin/icon-check.svg') }}" alt="">
            </span>
        </div>
        <div class="kpi-card__value">{{ number_format($kpis['completed']) }}</div>
        <div class="kpi-card__hint is-up">
            @if ($kpis['completion_rate'] !== null)
                نسبة الإنجاز {{ $kpis['completion_rate'] }}%
            @else
                الإجمالي: {{ number_format($ops['total_completed']) }}
            @endif
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-card__top">
            <span class="kpi-card__label">الملغاة (اليوم)</span>
            <span class="kpi-card__icon kpi-card__icon--cancel">
                <img src="{{ asset('images/admin/icon-x.svg') }}" alt="">
            </span>
        </div>
        <div class="kpi-card__value">{{ number_format($kpis['cancelled']) }}</div>
        <div class="kpi-card__hint">الإجمالي: {{ number_format($ops['total_cancelled']) }}</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-card__top">
            <span class="kpi-card__label">عمولة زهاب اليوم</span>
            <span class="kpi-card__icon kpi-card__icon--wallet">
                <img src="{{ asset('images/admin/icon-wallet.svg') }}" alt="">
            </span>
        </div>
        <div class="kpi-card__value">
            {{ number_format((float) $kpis['commission_today'], 2) }}
            <span class="unit">ر.س</span>
        </div>
        <div class="kpi-card__hint {{ $kpis['commission_defined'] ? 'is-up' : '' }}">
            {{ $kpis['commission_defined'] ? 'حسب قواعد التسعير الفعالة' : 'القاعدة غير معرّفة بعد' }}
        </div>
    </div>
</div>

{{-- Operational & Financial Indicators Row --}}
<div class="grid-4">
    <div class="kpi-card">
        <div class="kpi-card__top"><span class="kpi-card__label">المستخدمون (العملاء)</span><span class="chip chip-selected">نشط {{ $ops['active_users'] }}</span></div>
        <div class="kpi-card__value">{{ number_format($ops['total_users']) }}</div>
        <div class="kpi-card__hint">جدد في الفترة: {{ number_format($ops['new_users']) }}</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-card__top"><span class="kpi-card__label">السائقون (الشركة / مستقلون)</span><span class="chip chip-done">متاح {{ $ops['online_drivers'] }}</span></div>
        <div class="kpi-card__value">{{ number_format($ops['total_drivers']) }}</div>
        <div class="kpi-card__hint">تابعون لزهاب: {{ $ops['company_drivers'] }} · مستقلون: {{ $ops['independent_drivers'] }} · توصيل: {{ $ops['on_trip_drivers'] }}</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-card__top"><span class="kpi-card__label">إيرادات التوصيل والمنصة</span><span class="chip chip-done">فصل مالي</span></div>
        <div class="kpi-card__value">{{ number_format((float) $fin['delivery_revenue'], 2) }} <span class="unit">ر.س</span></div>
        <div class="kpi-card__hint">عمولات المنصة: {{ $fin['platform_commissions'] }} ر.س · مشتريات (عهدة): {{ $fin['purchases_value'] }} ر.س</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-card__top"><span class="kpi-card__label">الالتزامات والاستردادات</span><span class="chip chip-waiting">الدفتر المالي</span></div>
        <div class="kpi-card__value">{{ number_format((float) $fin['driver_liabilities'], 2) }} <span class="unit">ر.س</span></div>
        <div class="kpi-card__hint">مكافآت: {{ $fin['rewards'] }} · خصومات: {{ $fin['deductions'] }} · استردادات: {{ $fin['refunds'] }} ر.س</div>
    </div>
</div>

{{-- Services Mix + Period Chart --}}
<div class="dash-row">
    <div class="panel panel--services">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">الطلبات حسب نوع الخدمة</h2>
                <p class="panel__subtitle">الفترة المختارة · {{ number_format($ops['period_orders']) }} طلب
                    @if ($ops['period_orders_delta'] !== null)
                        ({{ $ops['period_orders_delta'] >= 0 ? '+'.$ops['period_orders_delta'] : $ops['period_orders_delta'] }}% مقارنة بالفترة السابقة)
                    @endif
                </p>
            </div>
        </div>
        @foreach ($serviceMix as $row)
            <div class="service-row">
                <div class="service-row__top">
                    <div class="service-row__name">
                        <span class="service-row__chip" style="background: {{ $row['chip'] }}">
                            <img src="{{ asset('images/admin/'.$row['icon']) }}" alt="">
                        </span>
                        <span>{{ $row['label'] }}</span>
                    </div>
                    <div class="service-row__meta">
                        <span class="service-row__count">{{ number_format($row['count']) }} طلب</span>
                        <span class="service-row__pct">{{ $row['pct'] }}%</span>
                    </div>
                </div>
                <div class="service-track">
                    <div class="service-fill" style="width: {{ $row['pct'] }}%; background: {{ $row['color'] }}"></div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="panel panel--chart">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">حجم الطلبات ومقارنة الفترات</h2>
                <p class="panel__subtitle">إجمالي {{ number_format($weekTotal) }} طلب · متوسط {{ number_format($weekAvg) }} لكل فترة</p>
            </div>
            <div class="chart-segment">
                <a href="{{ route('admin.dashboard', ['period' => 'daily']) }}" class="{{ $period === 'daily' ? 'is-active' : '' }}">يومي</a>
                <a href="{{ route('admin.dashboard', ['period' => 'weekly']) }}" class="{{ $period === 'weekly' ? 'is-active' : '' }}">أسبوعي</a>
                <a href="{{ route('admin.dashboard', ['period' => 'monthly']) }}" class="{{ $period === 'monthly' ? 'is-active' : '' }}">شهري</a>
                <a href="{{ route('admin.dashboard', ['period' => 'yearly']) }}" class="{{ $period === 'yearly' ? 'is-active' : '' }}">سنوي</a>
            </div>
        </div>
        <div class="week-chart">
            @foreach ($weekSeries as $bar)
                @php
                    $h = $weekMax > 0 ? max(12, (int) round(($bar['count'] / $weekMax) * 155)) : 12;
                @endphp
                <div class="week-bar {{ $bar['is_today'] ? 'is-today' : '' }}">
                    @if ($bar['is_today'] || $bar['count'] > 0)
                        <span class="week-bar__tip">{{ number_format($bar['count']) }}</span>
                    @endif
                    <div class="week-bar__col" style="height: {{ $h }}px"></div>
                    <span class="week-bar__label">{{ $bar['label'] }}</span>
                </div>
            @endforeach
        </div>
    </div>
</div>

{{-- Live Active Orders Map (Real DB Locations) + Latest Orders --}}
<div class="dash-row">
    <div class="panel panel--map">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">التتبع المباشر والطلبات الحية</h2>
                <p class="panel__subtitle">{{ number_format($onlineCaptains) }} سائق متاح · {{ $liveLocations->count() }} موقع مسجل حالياً</p>
            </div>
            <span class="live-pill"><i></i> {{ $mapsConfigured ? 'Google Maps متصل' : 'جاهز لـ Maps/Firebase' }}</span>
        </div>
        @if ($liveLocations->isEmpty())
            <div class="empty-state" style="padding:36px 12px;">
                لا توجد إحداثيات GPS حية لطلبات قيد التنفيذ حالياً.<br>
                <small>تظهر النقاط تلقائياً فور ورود تحديثات الموقع من الطلبات النشطة.</small>
            </div>
        @else
            <div class="table-wrap">
                <table class="zh-table">
                    <thead><tr><th>الطلب</th><th>السائق</th><th>الإحداثيات</th><th>آخر تحديث</th></tr></thead>
                    <tbody>
                    @foreach ($liveLocations as $loc)
                        <tr>
                            <td><a href="{{ route('admin.orders.show', $loc->order_id) }}">#{{ \Illuminate\Support\Str::substr($loc->order?->public_id ?? '', -4) }}</a></td>
                            <td>{{ $loc->captain?->full_name ?? '—' }}</td>
                            <td class="money">{{ number_format((float)$loc->lat, 4) }}, {{ number_format((float)$loc->lng, 4) }}</td>
                            <td>{{ $loc->recorded_at?->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="panel panel--table">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">أحدث الطلبات</h2>
                <p class="panel__subtitle">بيانات حقيقية من قاعدة البيانات</p>
            </div>
            <a class="panel__link" href="{{ route('admin.orders.index') }}">عرض كل الطلبات</a>
        </div>
        <div class="table-wrap">
            <table class="zh-table">
                <thead>
                <tr>
                    <th>المعرف</th>
                    <th>الخدمة</th>
                    <th>العميل</th>
                    <th>السائق</th>
                    <th>الحالة</th>
                    <th>المشتريات</th>
                    <th>التوصيل</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($latestOrders as $order)
                    @php
                        $status = OrderStatus::tryFrom($order->status);
                        $service = ServiceType::tryFrom($order->service_type);
                        $statusFallback = [
                            'completed' => ['مكتمل', 'chip-done'],
                            'delivered' => ['تم التسليم', 'chip-done'],
                            'in_progress' => ['قيد التنفيذ', 'chip-progress'],
                            'on_the_way' => ['في الطريق', 'chip-progress'],
                            'waiting_offers' => ['بانتظار العروض', 'chip-waiting'],
                            'cancelled' => ['ملغى', 'chip-cancel'],
                        ];
                        $serviceFallback = [
                            'restaurant' => 'مطاعم',
                            'grocery' => 'سوبرماركت ومقاضي',
                            'pharmacy' => 'صيدلية',
                            'parcel' => 'توصيل طرود',
                            'errand' => 'مشوار خاص',
                        ];
                        $customerName = $order->customerProfile?->full_name ?? '—';
                        $captainUser = $order->assignment?->captain;
                        $captainName = $captainUser?->captain?->full_name ?? $captainUser?->phone ?? '—';
                    @endphp
                    <tr>
                        <td><a href="{{ route('admin.orders.show', $order) }}">#{{ \Illuminate\Support\Str::substr($order->public_id, -6) }}</a></td>
                        <td>{{ $service?->labelAr() ?? ($serviceFallback[$order->service_type] ?? $order->service_type) }}</td>
                        <td>{{ $customerName }}</td>
                        <td>{{ $captainName }}</td>
                        <td><span class="chip {{ $status?->chipClass() ?? ($statusFallback[$order->status][1] ?? 'chip-waiting') }}">{{ $status?->labelAr() ?? ($statusFallback[$order->status][0] ?? $order->status) }}</span></td>
                        <td class="money">{{ number_format((float) $order->purchases_amount_sar, 2) }} ر.س</td>
                        <td class="money">{{ number_format((float) ($order->delivery_fee_sar > 0 ? $order->delivery_fee_sar : ($order->price_sar ?? 0)), 2) }} ر.س</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty-state">لا توجد طلبات مسجلة بعد</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Top Areas + Top Drivers + Latest Financial Ledger Operations --}}
@php
    $ledgerCategoryLabels = [
        'delivery_fee' => 'رسوم التوصيل',
        'platform_commission' => 'عمولة المنصة',
        'purchases_escrow' => 'عهدة مشتريات',
        'purchases_passthrough' => 'عهدة مشتريات',
        'driver_reward' => 'مكافأة سائق',
        'driver_deduction' => 'خصم سائق',
        'driver_payout' => 'صرف مستحقات سائق',
        'refund' => 'استرداد مالي',
        'operational_expense' => 'مصروف تشغيلي',
        'wallet_credit' => 'إيداع محفظة',
        'wallet_debit' => 'خصم محفظة',
    ];
@endphp
<div class="grid-3">
    <div class="panel">
        <div class="panel__head">
            <h2 class="panel__title">أكثر المناطق نشاطاً</h2>
            <a class="panel__link" href="{{ route('admin.areas.index') }}">إدارة المناطق</a>
        </div>
        <div class="table-wrap">
            <table class="zh-table">
                <thead><tr><th>المنطقة</th><th>الطلبات</th><th>التوصيل</th></tr></thead>
                <tbody>
                @forelse ($topAreas as $row)
                    <tr>
                        <td>{{ $row->serviceArea?->name_ar ?? '—' }}</td>
                        <td>{{ number_format((int) $row->orders_count) }}</td>
                        <td class="money">{{ number_format((float) $row->delivery_sar, 2) }} ر.س</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="empty-state">لا توجد بيانات مناطق بعد</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <div class="panel__head">
            <h2 class="panel__title">أفضل 5 سائقين</h2>
            <a class="panel__link" href="{{ route('admin.captains.index') }}">كل السائقين</a>
        </div>
        <div class="table-wrap">
            <table class="zh-table">
                <thead><tr><th>السائق</th><th>النوع</th><th>الطلبات</th><th>التقييم</th></tr></thead>
                <tbody>
                @forelse ($topDrivers->take(5) as $drv)
                    <tr>
                        <td><a href="{{ route('admin.captains.show', $drv) }}">{{ $drv->full_name }}</a></td>
                        <td><span class="chip {{ $drv->isCompanyDriver() ? 'chip-company' : 'chip-independent' }}">{{ $drv->isCompanyDriver() ? 'شركة' : 'مستقل' }}</span></td>
                        <td>{{ number_format((int) $drv->trips_count) }}</td>
                        <td>{{ $drv->rating_avg !== null ? number_format((float) $drv->rating_avg, 2) : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty-state">لا يوجد سائقون بعد</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <div class="panel__head">
            <h2 class="panel__title">آخر العمليات المالية (الدفتر)</h2>
            <a class="panel__link" href="{{ route('admin.finance.index') }}">الدفتر الكامل</a>
        </div>
        <div class="table-wrap">
            <table class="zh-table">
                <thead><tr><th>التصنيف</th><th>الاتجاه</th><th>المبلغ</th></tr></thead>
                <tbody>
                @forelse ($latestTransactions as $tx)
                    <tr>
                        <td>{{ $ledgerCategoryLabels[$tx->category] ?? $tx->category }}</td>
                        <td><span class="chip {{ $tx->direction === 'credit' ? 'chip-done' : 'chip-cancel' }}">{{ $tx->direction === 'credit' ? 'دائن' : 'مدين' }}</span></td>
                        <td class="money">{{ number_format((float) $tx->amount_sar, 2) }} ر.س</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="empty-state">لا توجد حركات مالية بعد</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
