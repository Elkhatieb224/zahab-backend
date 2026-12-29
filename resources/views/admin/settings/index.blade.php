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
        'dispatch' => 'إعدادات البحث عن السائقين',
        'tracking' => 'إعدادات تحديث موقع السائق',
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
        'dispatch.initial_radius_km' => 'نصف القطر الذي يبدأ به البحث حول موقع الاستلام (خط مستقيم)',
        'dispatch.max_radius_km' => 'لا يتجاوز البحث هذه المسافة، ويجب ألا تقل عن المسافة الابتدائية',
        'dispatch.stage_seconds' => 'بعد كل مدة يعاد البحث عن سائقين جدد، ويزيد النطاق إذا كان التوسع مفعّلًا ولا يوجد عرض',
        'offer_window_minutes' => 'بعد انتهائها دون قبول عرض يُلغى الطلب تلقائيًا ويمكن للعميل إعادة إرساله',
        'dispatch.location_ttl_available_minutes' => 'السائق المتصل بموقع أقدم من ذلك لا تصله طلبات حتى يتحدث موقعه، ولا يتحول إلى غير متصل',
        'dispatch.location_ttl_trip_minutes' => 'تُطبق على السائق في الطريق عند استقباله طلبًا قادمًا، ويجب أن تزيد عن أقصى فاصل للتحديث',
        'tracking.min_interval_seconds' => 'لا يرسل التطبيق الموقع أسرع من ذلك حتى عند السرعة العالية',
        'tracking.max_interval_seconds' => 'يرسل التطبيق الموقع أثناء الرحلة مرة على الأقل كل هذه المدة حتى عند التوقف',
        'tracking.fast_speed_kmh' => 'فوق هذه السرعة يعتمد التطبيق أقل فاصل، وتحتها يخف التحديث',
        'tax.enabled' => 'تحديد ما إذا كان يتم احتساب ضريبة القيمة المضافة على رسوم التوصيل',
        'tax.rate_percent' => 'النسبة المئوية للضريبة المطبّقة على رسوم التوصيل (مثلاً 15%)',
        'wallet.max_single_adjustment_sar' => 'أقصى مبلغ يمكن إضافته أو خصمه في عملية تعديل واحدة لمحفظة العميل أو السائق',
        'platform.maintenance_mode' => 'عند التفعيل يتم إيقاف استقبال الطلبات الجديدة مؤقتاً للصيانة',
        'payment.stub_only' => 'عند التفعيل يعمل الدفع بالوضع التجريبي دون خصم فعلي من البطاقات',
        'firebase.project_id' => 'غير مستخدم — القيمة الفعلية FIREBASE_PROJECT_ID في ملف ‎.env على السيرفر',
        'firebase.database_url' => 'غير مستخدم — القيمة الفعلية FIREBASE_DATABASE_URL في ملف ‎.env على السيرفر',
        'firebase.server_key' => 'غير مستخدم — أوقفت Google هذا المفتاح، والإرسال يعمل بملف Service Account على السيرفر',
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
                                <input class="form-control" name="settings[{{ $s->key }}]" value="{{ old('settings')[$s->key] ?? $display }}">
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
