@extends('layouts.admin')

@section('title', __('admin.nav.audit'))
@section('heading', __('admin.nav.audit'))
@section('subtitle', 'سجل تدقيق مركزي غير قابل للتعديل لمتابعة كافة العمليات الإدارية والمالية')

@php
    $entityLabels = [
        'admin_user' => 'موظف إداري',
        'driver_settlement' => 'تسوية سائق',
        'driver_payout' => 'صرف مستحقات سائق',
        'driver_reward' => 'مكافأة سائق',
        'driver_deduction' => 'خصم سائق',
        'driver_subscription' => 'اشتراك سائق',
        'subscription_plan' => 'باقة اشتراك',
        'reward_rule' => 'قاعدة مكافآت',
        'pricing_rule' => 'قاعدة تسعير',
        'platform_setting' => 'إعدادات المنصة',
        'operational_expense' => 'مصروف تشغيلي',
        'ledger_entry' => 'قيد مالي',
        'order' => 'طلب',
        'captain' => 'سائق',
        'customer' => 'عميل',
        'dispute' => 'نزاع / شكوى',
        'ticket' => 'تذكرة دعم',
        'refund' => 'استرداد مالي',
        'withdrawal' => 'طلب سحب',
        'coupon' => 'كوبون خصم',
        'policy' => 'سياسة',
        'role' => 'دور وصلاحيات',
        'service_area' => 'منطقة تغطية',
    ];

    $actionWordLabels = [
        'settlement' => 'تسوية',
        'payout' => 'صرف',
        'create' => 'إنشاء',
        'update' => 'تحديث',
        'delete' => 'حذف',
        'approve' => 'اعتماد',
        'reject' => 'رفض',
        'reverse' => 'قيد عكسي',
        'independent' => 'سائق مستقل',
        'company' => 'سائق شركة',
        'pricing' => 'تسعير',
        'policy' => 'سياسة',
        'publish' => 'نشر',
        'reward' => 'مكافأة',
        'deduction' => 'خصم',
        'target' => 'تارجت',
        'rejected' => 'مرفوض',
        'expense' => 'مصروف',
        'withdrawal' => 'سحب',
        'min_amount' => 'الحد الأدنى',
        'admin_user' => 'موظف إداري',
        'activate' => 'تفعيل',
        'disable' => 'تعطيل',
        'override' => 'تجاوز صلاحية',
        'login' => 'تسجيل دخول',
        'logout' => 'تسجيل خروج',
        'role' => 'دور',
        'subscription' => 'اشتراك',
        'plan' => 'باقة',
        'dispute' => 'نزاع',
        'refund' => 'استرداد',
        'order' => 'طلب',
        'captain' => 'سائق',
        'setting' => 'إعداد',
        'settings' => 'إعدادات',
        'backup' => 'نسخة احتياطية',
    ];

    $translateAction = function (string $action) use ($actionWordLabels): string {
        $parts = explode('.', $action);
        $mapped = array_map(fn ($p) => $actionWordLabels[$p] ?? $p, $parts);
        return implode(' — ', $mapped);
    };
@endphp

@section('content')
<div class="panel">
    <form class="filters" method="GET" action="{{ route('admin.audit.index') }}">
        <select class="form-control" name="actor_admin_id">
            <option value="">كل الموظفين</option>
            @foreach ($admins as $a)
                <option value="{{ $a->id }}" @selected((string)request('actor_admin_id') === (string)$a->id)>{{ $a->display_name }}</option>
            @endforeach
        </select>
        <select class="form-control" name="entity_type">
            <option value="">كل الكيانات</option>
            @foreach ($entityTypes as $et)
                <option value="{{ $et }}" @selected(request('entity_type') === $et)>{{ $entityLabels[$et] ?? $et }}</option>
            @endforeach
        </select>
        <input class="form-control" name="action" value="{{ request('action') }}" placeholder="بحث باسم العملية...">
        <input class="form-control" type="date" name="from" value="{{ request('from') }}">
        <input class="form-control" type="date" name="to" value="{{ request('to') }}">
        <button class="btn btn-primary" type="submit">تصفية</button>
        <a class="btn btn-ghost" href="{{ route('admin.audit.index') }}">إعادة ضبط</a>
    </form>

    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>الوقت</th>
                <th>المنفذ</th>
                <th>العملية</th>
                <th>الكيان</th>
                <th>السبب</th>
                <th>القيم (قبل / بعد)</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td dir="ltr">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                    <td><strong>{{ $log->actor?->display_name ?? 'النظام' }}</strong></td>
                    <td><span class="chip chip-selected">{{ $translateAction((string) $log->action) }}</span></td>
                    <td>{{ $entityLabels[$log->entity_type] ?? $log->entity_type }} #{{ $log->entity_id }}</td>
                    <td>{{ $log->reason ?? '—' }}</td>
                    <td style="max-width:340px;">
                        @if ($log->before_json || $log->after_json)
                            <details>
                                <summary style="cursor:pointer;font-size:12px;color:var(--zh-primary-deep);font-weight:700;">عرض التغييرات</summary>
                                @if ($log->before_json)<pre style="font-size:11px;white-space:pre-wrap;margin:4px 0;">قبل: {{ json_encode($log->before_json, JSON_UNESCAPED_UNICODE) }}</pre>@endif
                                @if ($log->after_json)<pre style="font-size:11px;white-space:pre-wrap;margin:4px 0;">بعد: {{ json_encode($log->after_json, JSON_UNESCAPED_UNICODE) }}</pre>@endif
                            </details>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-state">لا توجد سجلات مطابقة</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">{{ $logs->links() }}</div>
</div>
@endsection
