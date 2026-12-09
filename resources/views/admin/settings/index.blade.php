@extends('layouts.admin')

@section('title', __('admin.nav.settings'))
@section('heading', __('admin.nav.settings'))
@section('subtitle', 'الإعدادات العامة وإعدادات الطلبات والتوصيل والدفع والخرائط والإشعارات والأمان')

@php
    $groupLabels = [
        'general' => 'الإعدادات العامة للمنصة',
        'contact' => 'معلومات التواصل والدعم',
        'platform' => 'إعدادات المنصة والهوية',
        'orders' => 'إعدادات الطلبات والتوصيل',
        'delivery' => 'إعدادات التوصيل',
        'finance' => 'الإعدادات المالية والضريبة',
        'payments' => 'إعدادات بوابات الدفع',
        'integrations' => 'الربط الخارجي والخرائط والإشعارات',
        'maps' => 'إعدادات الخرائط والموقع',
        'notifications' => 'إعدادات الإشعارات والربط',
        'firebase' => 'إعدادات الإشعارات الفورية',
        'security' => 'إعدادات الأمان والخصوصية',
        'quality' => 'إعدادات الجودة والتقييم',
        'support' => 'إعدادات الدعم والتواصل',
    ];

    // Hidden keys: logo URL, legacy large gas price (handled like regular orders where driver enters price), and unused commission.rule
    $hiddenKeys = ['platform.logo_url', 'gas.large_sar', 'commission.rule'];

    $fieldHints = [
        'tax.enabled' => 'تحديد ما إذا كان يتم احتساب ضريبة القيمة المضافة على رسوم التوصيل',
        'tax.rate_percent' => 'النسبة المئوية للضريبة المطبّقة على رسوم التوصيل (مثلاً 15%)',
        'wallet.max_single_adjustment_sar' => 'أقصى مبلغ يمكن إضافته أو خصمه في عملية تعديل واحدة لمحفظة العميل أو السائق',
        'platform.maintenance_mode' => 'عند التفعيل يتم إيقاف استقبال الطلبات الجديدة مؤقتاً للصيانة',
        'payment.stub_only' => 'عند التفعيل يعمل الدفع بالوضع التجريبي دون خصم فعلي من البطاقات',
    ];
@endphp

@section('content')
<div class="panel" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
    <div>
        <h2 class="panel__title">النسخ الاحتياطي لقاعدة البيانات</h2>
        <p class="panel__subtitle">إنشاء وتوثيق نسخة احتياطية آمنة داخل مجلد التخزين المحلي المحمي</p>
    </div>
    <form method="POST" action="{{ route('admin.settings.backup') }}">
        @csrf
        <button class="btn btn-primary" type="submit">إنشاء نسخة احتياطية الآن</button>
    </form>
</div>

<form method="POST" action="{{ route('admin.settings.update') }}" data-confirm="{{ __('admin.common.confirm_sensitive') }}">
    @csrf
    @foreach ($settings as $group => $items)
        @php
            $visibleItems = $items->reject(fn ($s) => in_array($s->key, $hiddenKeys, true));
        @endphp
        @if ($visibleItems->isNotEmpty())
            <div class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">{{ $groupLabels[strtolower((string) $group)] ?? $group }}</h2>
                        <p class="panel__subtitle">{{ $visibleItems->count() }} إعدادات متاحة للتخصيص</p>
                    </div>
                </div>
                <div class="form-grid">
                    @foreach ($visibleItems as $s)
                        @php
                            $rawVal = is_array($s->value_json) && array_key_exists('value', $s->value_json)
                                ? $s->value_json['value']
                                : $s->value_json;
                            $isBool = is_bool($rawVal);
                            $display = is_array($rawVal) ? json_encode($rawVal, JSON_UNESCAPED_UNICODE) : (string) $rawVal;
                            $hint = $fieldHints[$s->key] ?? null;
                        @endphp
                        <div class="form-field">
                            <label>{{ $s->label_ar ?: $s->key }}</label>
                            @if ($s->is_secret)
                                <input class="form-control" type="password" name="secrets[{{ $s->key }}]" placeholder="{{ $s->hasSecretValue() ? '•••••••• (مُعد ومشفر — اكتب قيمة جديدة للاستبدال)' : 'غير مُعد — أدخل المفتاح للتشفير والحفظ' }}" autocomplete="new-password">
                            @elseif ($isBool)
                                <select class="form-control" name="settings[{{ $s->key }}]">
                                    <option value="true" @selected($rawVal === true)>مفعّل (نعم)</option>
                                    <option value="false" @selected($rawVal === false)>معطّل (لا)</option>
                                </select>
                            @else
                                <input class="form-control" name="settings[{{ $s->key }}]" value="{{ $display }}">
                            @endif
                            @if ($hint)
                                <div style="font-size:11.5px;color:var(--zh-ink-3);margin-top:4px;">{{ $hint }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endforeach

    <div style="display:flex;justify-content:flex-end;margin-top:8px;">
        <button class="btn btn-primary" type="submit">حفظ جميع الإعدادات</button>
    </div>
</form>
@endsection
