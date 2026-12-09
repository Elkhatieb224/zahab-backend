@extends('layouts.admin')

@section('title', __('admin.nav.disputes'))
@section('heading', __('admin.nav.disputes'))
@section('subtitle', 'إدارة الشكاوى والنزاعات المالية والتشغيلية والتصعيد والقرار النهائي الموثق')

@php
    $issueLabels = [
        'purchase_mismatch' => 'اختلاف قيمة المشتريات',
        'purchase_discrepancy' => 'اختلاف قيمة المشتريات',
        'delay' => 'تأخر الطلب',
        'order_delay' => 'تأخر الطلب',
        'lost_item' => 'فقدان أغراض',
        'missing_item' => 'نقص أو فقدان أغراض',
        'refund_request' => 'طلب استرداد',
        'payment_issue' => 'مشكلة دفع',
        'deduction_appeal' => 'اعتراض على خصم',
        'reward_appeal' => 'اعتراض على مكافأة',
        'service_quality' => 'جودة الخدمة',
        'driver_behavior' => 'سلوك السائق',
        'other' => 'شكوى عامة',
    ];

    $statusLabels = [
        'open' => ['label' => 'مفتوح', 'class' => 'chip-waiting'],
        'investigating' => ['label' => 'قيد التحقيق', 'class' => 'chip-selected'],
        'escalated' => ['label' => 'مصعّد', 'class' => 'chip-cancel'],
        'resolved' => ['label' => 'محلول', 'class' => 'chip-done'],
        'closed' => ['label' => 'مغلق', 'class' => 'chip-done'],
    ];

    $priorityLabels = [
        'urgent' => ['label' => 'عاجلة', 'class' => 'chip-cancel'],
        'high' => ['label' => 'عالية', 'class' => 'chip-waiting'],
        'medium' => ['label' => 'متوسطة', 'class' => 'chip-selected'],
        'low' => ['label' => 'منخفضة', 'class' => 'chip-done'],
    ];

    $actorLabels = [
        'customer' => 'عميل',
        'captain' => 'سائق',
    ];

    $serviceLabels = [
        'storeOrder' => 'اطلب من محل',
        'deliverItem' => 'وصّل غرض',
        'gasWater' => 'الغاز والمياه',
        'carPeople' => 'نقل أفراد',
        'carGoods' => 'نقل أغراض',
        'carRental' => 'تأجير سيارة',
        'grocery' => 'بقالة ومقاضي',
        'restaurant' => 'مطاعم',
        'pharmacy' => 'صيدلية',
        'parcel' => 'توصيل طرد',
        'errand' => 'مشوار خاص',
        'shopping' => 'مقاضي',
        'ride' => 'مشوار',
    ];
@endphp

@section('content')
<div class="panel">
    <div class="panel__head">
        <h2 class="panel__title">فتح نزاع / شكوى جديدة</h2>
        <button type="button" class="btn btn-primary" data-toggle-target="open-dispute-form">+ فتح نزاع</button>
    </div>
    <div id="open-dispute-form" hidden>
        <form method="POST" action="{{ route('admin.disputes.store') }}">
            @csrf
            <div class="form-grid">
                <div class="form-field">
                    <label>الطلب المرتبط (اختياري)</label>
                    <input type="search" class="form-control" id="dispute-order-search" placeholder="ابحث برقم الطلب أو نوع الخدمة..." style="margin-bottom:6px;">
                    <select class="form-control" name="order_id" id="dispute-order-select">
                        <option value="">— غير مرتبط بطلب —</option>
                        @foreach ($recentOrders as $o)
                            @php
                                $shortId = \Illuminate\Support\Str::substr($o->public_id, -6);
                                $srvLabel = $serviceLabels[$o->service_type] ?? $o->service_type;
                            @endphp
                            <option value="{{ $o->id }}" data-search="{{ $shortId }} {{ $o->public_id }} {{ $srvLabel }}">
                                #{{ $shortId }} ({{ $srvLabel }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label>مقدم الشكوى *</label>
                    <select class="form-control" name="complainant_type">
                        <option value="customer">عميل</option>
                        <option value="captain">سائق</option>
                    </select>
                </div>
                <div class="form-field">
                    <label>حساب مقدم الشكوى *</label>
                    <input type="search" class="form-control" id="dispute-user-search" placeholder="ابحث برقم الجوال أو الرقم..." style="margin-bottom:6px;">
                    <select class="form-control" name="complainant_user_id" id="dispute-user-select" required>
                        @foreach ($users as $u)
                            @php $actorAr = $actorLabels[$u->actor_type] ?? $u->actor_type; @endphp
                            <option value="{{ $u->id }}" data-search="{{ $u->id }} {{ $u->phone }} {{ $actorAr }}">
                                #{{ $u->id }} — {{ $u->phone }} ({{ $actorAr }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label>نوع المشكلة *</label>
                    <select class="form-control" name="issue_type">
                        <option value="purchase_mismatch">اختلاف قيمة المشتريات</option>
                        <option value="delay">تأخر الطلب</option>
                        <option value="lost_item">فقدان أغراض</option>
                        <option value="refund_request">طلب استرداد</option>
                        <option value="payment_issue">مشكلة دفع</option>
                        <option value="deduction_appeal">اعتراض على خصم</option>
                        <option value="reward_appeal">اعتراض على مكافأة</option>
                        <option value="other">شكوى عامة</option>
                    </select>
                </div>
                <div class="form-field">
                    <label>الأولوية *</label>
                    <select class="form-control" name="priority">
                        <option value="medium">متوسطة</option>
                        <option value="high">عالية</option>
                        <option value="urgent">عاجلة</option>
                        <option value="low">منخفضة</option>
                    </select>
                </div>
                <div class="form-field"><label>المبلغ المتنازع عليه (ر.س)</label><input class="form-control" type="number" step="0.01" name="disputed_amount_sar"></div>
                <div class="form-field">
                    <label>المسؤول المكلف</label>
                    <select class="form-control" name="assignee_admin_id">
                        <option value="">— غير معيّن —</option>
                        @foreach ($admins as $ad)
                            <option value="{{ $ad->id }}">{{ $ad->display_name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="form-field"><label>تفاصيل النزاع *</label><textarea class="form-control" name="description" required></textarea></div>
            <button class="btn btn-primary" type="submit">تسجيل النزاع</button>
        </form>
    </div>
</div>

<div class="panel">
    <form class="filters" method="GET" action="{{ route('admin.disputes.index') }}">
        <input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="بحث بالرقم المرجعي، الطلب، أو رقم الجوال..." style="min-width:240px;">
        <select class="form-control" name="status">
            <option value="">كل الحالات</option>
            <option value="open" @selected(request('status') === 'open')>مفتوح</option>
            <option value="investigating" @selected(request('status') === 'investigating')>قيد التحقيق</option>
            <option value="escalated" @selected(request('status') === 'escalated')>مصعّد</option>
            <option value="resolved" @selected(request('status') === 'resolved')>محلول</option>
            <option value="closed" @selected(request('status') === 'closed')>مغلق</option>
        </select>
        <select class="form-control" name="priority">
            <option value="">كل الأولويات</option>
            <option value="urgent" @selected(request('priority') === 'urgent')>عاجلة</option>
            <option value="high" @selected(request('priority') === 'high')>عالية</option>
            <option value="medium" @selected(request('priority') === 'medium')>متوسطة</option>
            <option value="low" @selected(request('priority') === 'low')>منخفضة</option>
        </select>
        <button class="btn btn-primary" type="submit">تصفية</button>
    </form>

    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>الرقم المرجعي</th>
                <th>نوع المشكلة</th>
                <th>الطلب</th>
                <th>مقدم الشكوى</th>
                <th>المبلغ</th>
                <th>الأولوية</th>
                <th>الحالة</th>
                <th>المسؤول</th>
                <th>الإجراء</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($disputes as $d)
                @php
                    $issueAr = $issueLabels[$d->issue_type] ?? $d->issue_type;
                    $prioMeta = $priorityLabels[$d->priority] ?? ['label' => $d->priority, 'class' => 'chip-waiting'];
                    $stMeta = $statusLabels[$d->status] ?? ['label' => $d->status, 'class' => 'chip-waiting'];
                    $complainantAr = $actorLabels[$d->complainant_type] ?? $d->complainant_type;
                @endphp
                <tr>
                    <td><code>{{ $d->reference_number }}</code></td>
                    <td>{{ $issueAr }}</td>
                    <td>
                        @if ($d->order)
                            <a href="{{ route('admin.orders.show', $d->order) }}" style="color:var(--zh-primary-deep);font-weight:700;text-decoration:none;">
                                #{{ \Illuminate\Support\Str::substr($d->order->public_id, -6) }}
                            </a>
                        @else
                            —
                        @endif
                    </td>
                    <td>
                        <span dir="ltr">{{ $d->complainant?->phone ?? '—' }}</span>
                        <span style="font-size:11.5px;color:var(--zh-ink-3);">({{ $complainantAr }})</span>
                    </td>
                    <td class="money">{{ $d->disputed_amount_sar ? number_format((float)$d->disputed_amount_sar, 2).' ر.س' : '—' }}</td>
                    <td><span class="chip {{ $prioMeta['class'] }}">{{ $prioMeta['label'] }}</span></td>
                    <td><span class="chip {{ $stMeta['class'] }}">{{ $stMeta['label'] }}</span></td>
                    <td>{{ $d->assignee?->display_name ?? '—' }}</td>
                    <td><a class="btn btn-sm btn-ghost" href="{{ route('admin.disputes.show', $d) }}">معالجة</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-state">لا توجد نزاعات مسجلة</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">{{ $disputes->links() }}</div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const bindSelectSearch = (inputId, selectId) => {
        const input = document.getElementById(inputId);
        const select = document.getElementById(selectId);
        if (!input || !select) return;

        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            let firstVisible = null;
            Array.from(select.options).forEach((opt) => {
                if (!opt.value) {
                    opt.hidden = false;
                    return;
                }
                const hay = (opt.getAttribute('data-search') || opt.textContent || '').toLowerCase();
                const match = !q || hay.includes(q);
                opt.hidden = !match;
                if (match && !firstVisible) firstVisible = opt;
            });
            if (q && firstVisible) {
                select.value = firstVisible.value;
            }
        });
    };

    bindSelectSearch('dispute-order-search', 'dispute-order-select');
    bindSelectSearch('dispute-user-search', 'dispute-user-select');
});
</script>
@endsection
