@extends('layouts.admin')

@section('title', __('admin.nav.drivers'))
@section('heading', __('admin.nav.drivers'))
@section('subtitle', 'إدارة سائقي زهاب (التابعين للشركة) والسائقين المستقلين بفصل مالي كامل')

@section('content')
<div class="kpi-grid">
    <div class="kpi-card"><span class="kpi-card__label">إجمالي السائقين</span><div class="kpi-card__value">{{ $counts['total'] }}</div></div>
    <div class="kpi-card"><span class="kpi-card__label">سائقو زهاب (الشركة)</span><div class="kpi-card__value">{{ $counts['company'] }}</div><span class="kpi-card__hint">تعويض تعاقدي — لا أجر تلقائي للطلب</span></div>
    <div class="kpi-card"><span class="kpi-card__label">السائقون المستقلون</span><div class="kpi-card__value">{{ $counts['independent'] }}</div><span class="kpi-card__hint">مستحقات وعمولات مستقلة</span></div>
    <div class="kpi-card"><span class="kpi-card__label">بانتظار مراجعة التوثيق</span><div class="kpi-card__value">{{ $counts['pending_kyc'] }}</div></div>
    <div class="kpi-card"><span class="kpi-card__label">متاحون الآن</span><div class="kpi-card__value">{{ $counts['online'] }}</div></div>
</div>

{{-- Add New Driver (Company or Independent) --}}
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">إضافة سائق جديد (تابع لزهاب أو مستقل)</h2>
            <p class="panel__subtitle">سائق الشركة لا يُحتسب له أجر تلقائي لكل طلب، وإنما يُدار عبر العقد وخطة التعويض</p>
        </div>
        <button type="button" class="btn btn-primary" data-toggle-target="create-driver-form">+ إضافة سائق</button>
    </div>

    <div id="create-driver-form" hidden>
        <form method="POST" action="{{ route('admin.captains.store') }}">
            @csrf
            <div class="form-grid">
                <div class="form-field"><label>الاسم الكامل *</label><input class="form-control" name="full_name" required></div>
                <div class="form-field"><label>رقم الهاتف *</label><input class="form-control" name="phone" placeholder="+9665..." required></div>
                <div class="form-field"><label>كلمة المرور *</label><input class="form-control" type="password" name="password" minlength="8" required></div>
                <div class="form-field">
                    <label>نوع السائق *</label>
                    <select class="form-control" name="driver_type" required>
                        <option value="company">سائق زهاب (تابع للشركة)</option>
                        <option value="independent">سائق مستقل</option>
                    </select>
                </div>
                <div class="form-field">
                    <label>فئة المركبة *</label>
                    <select class="form-control" name="vehicle_class" required>
                        <option value="bike">دباب</option>
                        <option value="car">سيارة</option>
                    </select>
                </div>
                <div class="form-field">
                    <label>المنطقة</label>
                    <select class="form-control" name="service_area_id">
                        <option value="">— غير محددة —</option>
                        @foreach ($areas as $a)
                            <option value="{{ $a->id }}">{{ $a->name_ar }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field"><label>رقم الهوية</label><input class="form-control" name="national_id"></div>
                <div class="form-field"><label>رقم رخصة القيادة</label><input class="form-control" name="license_number"></div>
                <div class="form-field"><label>انتهاء الرخصة</label><input class="form-control" type="date" name="license_expiry"></div>
                <div class="form-field"><label>لوحة المركبة</label><input class="form-control" name="plate"></div>
                <div class="form-field"><label>تفاصيل المركبة</label><input class="form-control" name="vehicle_details"></div>
                <div class="form-field"><label>رقم الآيبان (IBAN)</label><input class="form-control" name="iban"></div>
            </div>
            <button class="btn btn-primary" type="submit">حفظ وإضافة السائق</button>
        </form>
    </div>
</div>

{{-- Filters & List --}}
<div class="panel">
    <form class="filters" method="GET" action="{{ route('admin.captains.index') }}">
        <input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="الاسم، الهاتف، الهوية...">
        <select class="form-control" name="driver_type">
            <option value="">كل الأنواع</option>
            <option value="company" @selected(request('driver_type') === 'company')>سائقو زهاب (الشركة)</option>
            <option value="independent" @selected(request('driver_type') === 'independent')>السائقون المستقلون</option>
        </select>
        <select class="form-control" name="kyc_status">
            <option value="">كل حالات الاعتماد</option>
            <option value="submitted" @selected(request('kyc_status') === 'submitted')>بانتظار المراجعة</option>
            <option value="in_review" @selected(request('kyc_status') === 'in_review')>قيد المراجعة</option>
            <option value="approved" @selected(request('kyc_status') === 'approved')>معتمد</option>
            <option value="rejected" @selected(request('kyc_status') === 'rejected')>مرفوض</option>
            <option value="suspended" @selected(request('kyc_status') === 'suspended')>موقوف</option>
        </select>
        <select class="form-control" name="service_area_id">
            <option value="">كل المناطق</option>
            @foreach ($areas as $a)
                <option value="{{ $a->id }}" @selected((string)request('service_area_id') === (string)$a->id)>{{ $a->name_ar }}</option>
            @endforeach
        </select>
        <button class="btn btn-primary" type="submit">تصفية</button>
        <a class="btn btn-ghost" href="{{ route('admin.captains.index') }}">إعادة ضبط</a>
    </form>

    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>#</th>
                <th>الاسم</th>
                <th>النوع</th>
                <th>الهاتف</th>
                <th>المركبة</th>
                <th>المنطقة</th>
                <th>حالة التوثيق</th>
                <th>التواجد</th>
                <th>الطلبات</th>
                <th>التقييم</th>
                <th>الإجراء</th>
            </tr>
            </thead>
            <tbody>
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
                    'online' => ['label' => 'متاح', 'class' => 'chip-done'],
                    'on_trip' => ['label' => 'في توصيل', 'class' => 'chip-progress'],
                    'offline' => ['label' => 'غير متصل', 'class' => 'chip-waiting'],
                ];
            @endphp
            @forelse ($captains as $cap)
                @php $pres = $presenceLabels[$cap->is_on_trip ? 'on_trip' : $cap->presence] ?? ['label' => $cap->presence ?: 'غير متصل', 'class' => 'chip-waiting']; @endphp
                <tr>
                    <td>{{ $cap->user_id }}</td>
                    <td><strong>{{ $cap->full_name }}</strong></td>
                    <td>
                        <span class="chip {{ $cap->isCompanyDriver() ? 'chip-company' : 'chip-independent' }}">
                            {{ $cap->isCompanyDriver() ? 'تابع لزهاب' : 'مستقل' }}
                        </span>
                    </td>
                    <td dir="ltr">{{ $cap->user?->phone }}</td>
                    <td>{{ $cap->vehicle_class === 'car' ? 'سيارة' : 'دباب' }} {{ $cap->currentVehicle ? '('.$cap->currentVehicle->plate.')' : '' }}</td>
                    <td>{{ $cap->serviceArea?->name_ar ?? '—' }}</td>
                    <td>
                        <span class="chip {{ $cap->kyc_status === 'approved' ? 'chip-done' : (in_array($cap->kyc_status, ['rejected','suspended'], true) ? 'chip-cancel' : 'chip-waiting') }}">
                            {{ $kycLabels[$cap->kyc_status] ?? $cap->kyc_status }}
                        </span>
                    </td>
                    <td><span class="chip {{ $pres['class'] }}">{{ $pres['label'] }}</span></td>
                    <td>{{ number_format((int)$cap->trips_count) }}</td>
                    <td>{{ $cap->rating_avg !== null ? number_format((float)$cap->rating_avg, 2) : '—' }}</td>
                    <td><a class="btn btn-sm btn-ghost" href="{{ route('admin.captains.show', $cap) }}">ملف السائق</a></td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty-state">لا يوجد سائقون مطابقون</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">{{ $captains->links() }}</div>
</div>
@endsection
