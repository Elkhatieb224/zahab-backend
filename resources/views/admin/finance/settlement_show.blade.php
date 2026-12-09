@extends('layouts.admin')

@section('title', 'تفاصيل التسوية '.$settlement->settlement_number)
@section('heading', 'تفاصيل التسوية: '.$settlement->settlement_number)
@section('subtitle', $settlement->driver_type === 'company' ? 'تسوية سائق تابع لزهاب (الشركة)' : 'تسوية سائق مستقل')

@php
    $statusLabels = [
        'draft' => ['label' => 'مسودة', 'class' => 'chip-waiting'],
        'pending_approval' => ['label' => 'بانتظار الاعتماد', 'class' => 'chip-waiting'],
        'pending_review' => ['label' => 'قيد المراجعة', 'class' => 'chip-waiting'],
        'approved' => ['label' => 'معتمدة — جاهزة للصرف', 'class' => 'chip-selected'],
        'paid' => ['label' => 'تم الصرف', 'class' => 'chip-done'],
        'rejected' => ['label' => 'مرفوضة', 'class' => 'chip-cancel'],
    ];
    $sMeta = $statusLabels[$settlement->status] ?? ['label' => $settlement->status, 'class' => 'chip-waiting'];
@endphp

@section('content')
<div class="grid-2">
    <div class="panel">
        <div class="panel__head">
            <h2 class="panel__title">البيانات الأساسية للتسوية</h2>
            <span class="chip {{ $sMeta['class'] }}">{{ $sMeta['label'] }}</span>
        </div>
        <div class="table-wrap">
            <table class="zh-table">
                <tbody>
                <tr><th style="width:170px;">رقم التسوية</th><td><code>{{ $settlement->settlement_number }}</code></td></tr>
                <tr>
                    <th>السائق</th>
                    <td>
                        @if ($settlement->captain)
                            <a href="{{ route('admin.captains.show', $settlement->captain) }}"><strong>{{ $settlement->captain->full_name }}</strong></a>
                            <span class="chip {{ $settlement->driver_type === 'company' ? 'chip-company' : 'chip-independent' }}">
                                {{ $settlement->driver_type === 'company' ? 'سائق شركة' : 'سائق مستقل' }}
                            </span>
                        @else
                            —
                        @endif
                    </td>
                </tr>
                <tr><th>الفترة المشمولة</th><td>{{ $settlement->period_start->toDateString() }} ← {{ $settlement->period_end->toDateString() }}</td></tr>
                <tr><th>أنشئت بواسطة</th><td>{{ $settlement->creator?->display_name ?? '—' }} ({{ $settlement->created_at?->format('Y-m-d H:i') }})</td></tr>
                <tr><th>اعتمدت بواسطة</th><td>{{ $settlement->approver?->display_name ?? 'لم تُعتمد بعد' }} @if($settlement->approved_at) ({{ $settlement->approved_at->format('Y-m-d H:i') }}) @endif</td></tr>
                <tr><th>ملاحظات</th><td>{{ $settlement->notes ?: '—' }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <div class="panel__head">
            <h2 class="panel__title">التفصيل المالي للتسوية</h2>
            <a href="{{ route('admin.finance.index', ['tab' => $settlement->driver_type === 'company' ? 'company' : 'independent']) }}" class="btn btn-sm btn-ghost">العودة لسجل التسويات</a>
        </div>
        <div class="financial-box">
            <div class="financial-line">
                <span>{{ $settlement->driver_type === 'company' ? 'التعويض الأساسي / الراتب' : 'إجمالي أرباح التوصيل' }}</span>
                <span class="money">{{ number_format((float) $settlement->gross_earnings_sar, 2) }} ر.س</span>
            </div>
            @if ((float) ($settlement->platform_commission_sar ?? 0) > 0)
                <div class="financial-line">
                    <span>عمولة التطبيق</span>
                    <span class="money">- {{ number_format((float) $settlement->platform_commission_sar, 2) }} ر.س</span>
                </div>
            @endif
            <div class="financial-line">
                <span>المكافآت المعتمدة</span>
                <span class="money">+ {{ number_format((float) $settlement->rewards_sar, 2) }} ر.س</span>
            </div>
            <div class="financial-line">
                <span>الخصومات المعتمدة</span>
                <span class="money">- {{ number_format((float) $settlement->deductions_sar, 2) }} ر.س</span>
            </div>
            <div class="financial-line">
                <span>الصافي المستحق للصرف</span>
                <span class="money" style="color:var(--zh-action-dark);">{{ number_format((float) $settlement->net_payable_sar, 2) }} ر.س</span>
            </div>
        </div>

        <div style="margin-top:14px;">
            @if (in_array($settlement->status, ['draft', 'pending_approval', 'pending_review'], true))
                <form method="POST" action="{{ route('admin.finance.settlements.approve', $settlement) }}">
                    @csrf
                    <button class="btn btn-success" type="submit">اعتماد التسوية</button>
                </form>
            @elseif ($settlement->status === 'approved')
                <form method="POST" action="{{ route('admin.finance.settlements.payout', $settlement) }}" enctype="multipart/form-data" class="table-actions" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
                    @csrf
                    <input class="form-control form-control--sm" style="width:190px;" name="transfer_reference" placeholder="رقم المرجع البنكي *" required>
                    <input class="form-control form-control--sm" type="file" name="proof">
                    <button class="btn btn-primary btn-sm" type="submit">تنفيذ الصرف الآن</button>
                </form>
            @endif
        </div>
    </div>
</div>

@if ($settlement->orders->isNotEmpty())
<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">الطلبات المشمولة في التسوية ({{ $settlement->orders->count() }})</h2>
    <div class="table-wrap">
        <table class="zh-table">
            <thead><tr><th>رقم الطلب</th><th>إجمالي التوصيل</th><th>عمولة التطبيق</th><th>صافي السائق</th></tr></thead>
            <tbody>
            @foreach ($settlement->orders as $so)
                <tr>
                    <td>
                        @if ($so->order)
                            <a href="{{ route('admin.orders.show', $so->order) }}"><strong>#{{ \Illuminate\Support\Str::substr($so->order->public_id, -6) }}</strong></a>
                        @else
                            #{{ $so->order_id }}
                        @endif
                    </td>
                    <td class="money">{{ number_format((float) ($so->delivery_fee_sar ?? 0), 2) }} ر.س</td>
                    <td class="money">{{ number_format((float) ($so->commission_sar ?? 0), 2) }} ر.س</td>
                    <td class="money">{{ number_format((float) ($so->driver_net_sar ?? 0), 2) }} ر.س</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">سجل التحويلات والصرف ({{ $settlement->payouts->count() }})</h2>
    <div class="table-wrap">
        <table class="zh-table">
            <thead><tr><th>المرجع البنكي</th><th>المبلغ المصروف</th><th>الحالة</th><th>تاريخ الصرف</th></tr></thead>
            <tbody>
            @forelse ($settlement->payouts as $p)
                <tr>
                    <td><code>{{ $p->transfer_reference ?? '—' }}</code></td>
                    <td class="money">{{ number_format((float) $p->amount_sar, 2) }} ر.س</td>
                    <td><span class="chip chip-done">{{ $p->status === 'paid' ? 'تم الصرف' : $p->status }}</span></td>
                    <td>{{ $p->paid_at?->format('Y-m-d H:i') ?? $p->created_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="empty-state">لم يتم تنفيذ صرف لهذه التسوية بعد.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
