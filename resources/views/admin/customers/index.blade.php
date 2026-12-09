@extends('layouts.admin')

@section('title', __('admin.nav.customers'))
@section('heading', __('admin.nav.customers'))
@section('subtitle', 'إدارة العملاء والحسابات والنشاط والملخصات المالية')

@section('content')
<div class="panel">
    <form class="filters" method="GET" action="{{ route('admin.customers.index') }}">
        <input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="الاسم، الهاتف، أو البريد الإلكتروني...">
        <select class="form-control" name="status">
            <option value="">كل الحالات</option>
            <option value="active" @selected(request('status') === 'active')>نشط</option>
            <option value="suspended" @selected(request('status') === 'suspended')>موقوف مؤقتاً</option>
            <option value="banned" @selected(request('status') === 'banned')>محظور</option>
        </select>
        <select class="form-control" name="activity">
            <option value="">كل النشاط</option>
            <option value="active_30d" @selected(request('activity') === 'active_30d')>نشط آخر 30 يوم</option>
            <option value="inactive" @selected(request('activity') === 'inactive')>غير نشط</option>
        </select>
        <input class="form-control" type="date" name="registered_from" value="{{ request('registered_from') }}" title="من تاريخ التسجيل">
        <input class="form-control" type="date" name="registered_to" value="{{ request('registered_to') }}" title="إلى تاريخ التسجيل">
        <button class="btn btn-primary" type="submit">تصفية</button>
        <a class="btn btn-ghost" href="{{ route('admin.customers.index') }}">إعادة ضبط</a>
    </form>

    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>#</th>
                <th>الاسم</th>
                <th>الهاتف</th>
                <th>البريد الإلكتروني</th>
                <th>الحالة</th>
                <th>الطلبات</th>
                <th>رصيد المحفظة</th>
                <th>آخر دخول</th>
                <th>الإجراء</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($customers as $c)
                @php $st = $c->user?->status ?? 'active'; @endphp
                <tr>
                    <td>{{ $c->user_id }}</td>
                    <td><strong>{{ $c->full_name }}</strong></td>
                    <td dir="ltr">{{ $c->user?->phone }}</td>
                    <td>{{ $c->user?->email ?? '—' }}</td>
                    <td>
                        <span class="chip {{ $st === 'active' ? 'chip-done' : ($st === 'suspended' ? 'chip-waiting' : 'chip-cancel') }}">
                            {{ $st === 'active' ? 'نشط' : ($st === 'suspended' ? 'موقوف مؤقتاً' : 'محظور') }}
                        </span>
                    </td>
                    <td>{{ number_format((int) $c->orders_count) }}</td>
                    <td class="money">{{ number_format((float) ($c->wallet?->balance_sar ?? 0), 2) }} ر.س</td>
                    <td>{{ $c->user?->last_login_at?->diffForHumans() ?? '—' }}</td>
                    <td><a class="btn btn-sm btn-ghost" href="{{ route('admin.customers.show', $c) }}">الملف الكامل</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-state">لا يوجد عملاء مطابقون</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">{{ $customers->links() }}</div>
</div>
@endsection
