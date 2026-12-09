@extends('layouts.admin')

@section('title', $policy->title_ar)
@section('heading', $policy->title_ar)
@section('subtitle', 'تحرير نص السياسة وتحديد التطبيق المستهدف وإصدار نسخة جديدة موثقة')

@php
    $audienceOptions = [
        'all' => 'جميع التطبيقات (المستخدمين والسائقين)',
        'customers' => 'تطبيق المستخدمين (العملاء) فقط',
        'drivers' => 'تطبيق السائقين فقط',
        'company_drivers' => 'تطبيق السائقين — سائقو الشركة فقط',
        'independent_drivers' => 'تطبيق السائقين — السائقون المستقلون فقط',
    ];
@endphp

@section('content')
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">تحرير السياسة وإصدار نسخة جديدة</h2>
            <p class="panel__subtitle">الإصدار الفعال حالياً: الإصدار {{ $policy->currentVersion?->version_number ?? 1 }}</p>
        </div>
        <a class="btn btn-ghost btn-sm" href="{{ route('admin.policies.index') }}">← العودة للسياسات</a>
    </div>

    <form method="POST" action="{{ route('admin.policies.publish', $policy) }}" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
        @csrf
        <div class="form-grid">
            <div class="form-field">
                <label>التطبيق المستهدف *</label>
                <select class="form-control" name="target_audience" required>
                    @foreach ($audienceOptions as $val => $label)
                        <option value="{{ $val }}" @selected($policy->target_audience === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-field">
                <label>تاريخ بدء التطبيق</label>
                <input class="form-control" type="date" name="effective_from" value="{{ now()->toDateString() }}">
            </div>
            <div class="form-field">
                <label>ملخص التعديل *</label>
                <input class="form-control" name="changelog" placeholder="مثلاً: تحديث بنود السياسة..." required>
            </div>
        </div>

        <div class="form-field" style="margin-top:8px;">
            <label>نص السياسة (بالعربية) *</label>
            <textarea class="form-control" name="content_ar" rows="8" style="height:auto;padding:12px;" required>{{ $policy->currentVersion?->content_ar }}</textarea>
        </div>

        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-top:14px;">
            <label style="display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:600;">
                <input type="checkbox" name="requires_acceptance" value="1" @checked($policy->requires_acceptance)>
                يتطلب تسجيل موافقة المستخدم على النسخة الجديدة داخل التطبيق
            </label>
            <button class="btn btn-primary" type="submit">نشر النسخة الجديدة</button>
        </div>
    </form>
</div>

<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">سجل النسخ والتعديلات</h2>
            <p class="panel__subtitle">تاريخ الإصدارات السابقة للسياسة ومن قام بنشرها</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>الإصدار</th>
                <th>تاريخ التطبيق</th>
                <th>ملخص التعديل</th>
                <th>الناشر</th>
                <th>تاريخ النشر</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($policy->versions as $v)
                <tr>
                    <td><strong>الإصدار {{ $v->version_number }}</strong></td>
                    <td>{{ $v->effective_from?->toDateString() ?? 'فوري' }}</td>
                    <td>{{ $v->changelog ?? '—' }}</td>
                    <td>{{ $v->publisher?->display_name ?? 'النظام' }}</td>
                    <td dir="ltr">{{ $v->published_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
