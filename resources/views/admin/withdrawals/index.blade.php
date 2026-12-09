@extends('layouts.admin')

@section('title', 'طلبات السحب')
@section('heading', 'طلبات السحب')
@section('subtitle', 'إدارة طلبات سحب مستحقات السائقين وتحديد الحد الأدنى للسحب')

@php
    $statusLabels = [
        'requested' => ['label' => 'بانتظار الموافقة', 'class' => 'chip-waiting'],
        'approved' => ['label' => 'معتمد — بانتظار التحويل', 'class' => 'chip-selected'],
        'paid' => ['label' => 'مدفوع', 'class' => 'chip-done'],
        'rejected' => ['label' => 'مرفوض', 'class' => 'chip-cancel'],
    ];
@endphp

@section('content')
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">الحد الأدنى للسحب</h2>
            <p class="panel__subtitle">لا يمكن للسائق تقديم طلب سحب بمبلغ أقل من القيمة المحددة أدناه (0 = بدون حد أدنى)</p>
        </div>
        <span class="chip chip-selected">الحد الحالي: {{ number_format((float) $minWithdrawalSar, 2) }} ر.س</span>
    </div>
    <form method="POST" action="{{ route('admin.withdrawals.min-amount') }}" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
        @csrf
        <div class="form-field" style="min-width:220px;">
            <label>الحد الأدنى للسحب (ر.س) *</label>
            <input class="form-control" type="number" step="0.01" min="0" max="100000" name="min_withdrawal_sar" value="{{ number_format((float) $minWithdrawalSar, 2, '.', '') }}" required>
        </div>
        <button class="btn btn-primary" type="submit">حفظ الحد الأدنى</button>
    </form>
</div>

<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">سجل طلبات السحب</h2>
            <p class="panel__subtitle">مراجعة طلبات السحب والموافقة عليها وتوثيق المرجع البنكي بعد التحويل</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>#</th>
                <th>السائق</th>
                <th>المبلغ</th>
                <th>الحالة</th>
                <th>الحساب البنكي (IBAN)</th>
                <th>إجراء</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($withdrawals as $w)
                @php
                    $st = $statusLabels[$w->status] ?? ['label' => $w->status, 'class' => 'chip-waiting'];
                @endphp
                <tr>
                    <td>{{ $w->id }}</td>
                    <td>
                        @if ($w->captain)
                            <a href="{{ route('admin.captains.show', $w->captain->user_id) }}" style="color:var(--zh-primary-deep);font-weight:700;text-decoration:none;">
                                {{ $w->captain->full_name }}
                            </a>
                        @else
                            #{{ $w->captain_user_id }}
                        @endif
                    </td>
                    <td class="money">{{ number_format((float) $w->amount_sar, 2) }} ر.س</td>
                    <td><span class="chip {{ $st['class'] }}">{{ $st['label'] }}</span></td>
                    <td dir="ltr">{{ $w->bankAccount ? '****'.substr($w->bankAccount->iban, -4) : '—' }}</td>
                    <td>
                        @if ($w->status === 'requested')
                            <div class="table-actions">
                                <form method="POST" action="{{ route('admin.withdrawals.decide', $w) }}">
                                    @csrf
                                    <input type="hidden" name="decision" value="approve">
                                    <button class="btn btn-sm btn-success" type="submit">موافقة</button>
                                </form>
                                <form method="POST" action="{{ route('admin.withdrawals.decide', $w) }}">
                                    @csrf
                                    <input type="hidden" name="decision" value="reject">
                                    <button class="btn btn-sm btn-danger" type="submit">رفض</button>
                                </form>
                            </div>
                        @elseif ($w->status === 'approved')
                            <form method="POST" action="{{ route('admin.withdrawals.mark-paid', $w) }}" class="table-actions__inline">
                                @csrf
                                <input class="form-control form-control--sm" style="width:160px" name="bank_reference" placeholder="مرجع بنكي" required>
                                <button class="btn btn-sm btn-primary" type="submit">تعليم مدفوع</button>
                            </form>
                        @else
                            {{ $w->bank_reference ?? '—' }}
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-state">لا توجد طلبات سحب</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">{{ $withdrawals->links() }}</div>
</div>
@endsection
