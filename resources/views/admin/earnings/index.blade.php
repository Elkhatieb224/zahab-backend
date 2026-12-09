@extends('layouts.admin')
@section('title','الأرباح')
@section('heading','المكافآت والأرباح')
@section('content')
<p style="margin-bottom:16px"><a class="btn btn-ghost" href="{{ route('admin.withdrawals.index') }}">طلبات السحب</a></p>
<div class="panel">
<h2 class="panel__title">الأرباح</h2>
<p>العمولة: القاعدة غير معرّفة (0.00 ر.س)</p>
<div class="table-wrap"><table class="zh-table">
<thead><tr><th>السائق</th><th>النوع</th><th>صافي</th><th>عمولة</th><th>الحالة</th></tr></thead>
<tbody>
@forelse($earnings as $row)
<tr>
<td>{{ $row->captain_user_id }}</td>
<td>{{ $row->kind }}</td>
<td>{{ $row->net_sar }}</td>
<td>{{ $row->commission_sar }}</td>
<td>{{ $row->status }}</td>
</tr>
@empty
<tr><td colspan="5" class="empty-state">لا توجد قيود أرباح</td></tr>
@endforelse
</tbody></table></div>
{{ $earnings->links() }}
</div>
<div class="panel">
<h2 class="panel__title">طلبات السحب</h2>
<div class="table-wrap"><table class="zh-table">
<thead><tr><th>السائق</th><th>المبلغ</th><th>الحالة</th><th>المرجع</th></tr></thead>
<tbody>
@forelse($withdrawals as $w)
<tr>
<td>{{ $w->captain_user_id }}</td>
<td>{{ $w->amount_sar }}</td>
<td>{{ $w->status }}</td>
<td>{{ $w->bank_reference ?? '—' }}</td>
</tr>
@empty
<tr><td colspan="4" class="empty-state">لا توجد طلبات سحب</td></tr>
@endforelse
</tbody></table></div>
{{ $withdrawals->links() }}
</div>
@endsection
