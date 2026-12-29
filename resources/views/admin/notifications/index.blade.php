@extends('layouts.admin')

@section('title', __('admin.nav.notifications'))
@section('heading', __('admin.nav.notifications'))
@section('subtitle', 'إرسال إشعارات فورية ومجدولة مستهدفة بالعربية والإنجليزية مع تتبع الوصول وإعادة المحاولة ومنع التكرار')

@section('content')
<div class="grid-2">
    {{-- Send Campaign Form --}}
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">إرسال / جدولة حملة إشعارات مستهدفة</h2>
        <form method="POST" action="{{ route('admin.notifications.campaigns.send') }}">
            @csrf
            <div class="form-grid">
                <div class="form-field">
                    <label>الجمهور المستهدف *</label>
                    <select class="form-control" name="audience_type" required>
                        <option value="all_users">جميع المستخدمين (عملاء وسائقين)</option>
                        <option value="all_customers">جميع العملاء</option>
                        <option value="specific_customers">عملاء محددون</option>
                        <option value="all_drivers">جميع السائقين</option>
                        <option value="company_drivers">سائقو زهاب (الشركة) فقط</option>
                        <option value="independent_drivers">السائقون المستقلون فقط</option>
                        <option value="specific_drivers">سائقون محددون</option>
                        <option value="custom_segment">شريحة مخصصة حسب الفلاتر</option>
                    </select>
                </div>
                <div class="form-field">
                    <label>المستلمون (للعملاء أو السائقين المحددين)</label>
                    <select class="form-control" name="user_ids[]" multiple size="4">
                        <optgroup label="العملاء">
                            @foreach ($customers as $c)
                                <option value="{{ $c->user_id }}">{{ $c->full_name }} — {{ $c->user?->phone }}</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="السائقون">
                            @foreach ($drivers as $d)
                                <option value="{{ $d->user_id }}">{{ $d->full_name }} — {{ $d->user?->phone }}</option>
                            @endforeach
                        </optgroup>
                    </select>
                </div>
                <div class="form-field">
                    <label>قالب محفوظ (اختياري)</label>
                    <select class="form-control" name="template_id">
                        <option value="">— بدون قالب —</option>
                        @foreach ($templates as $t)
                            <option value="{{ $t->id }}">{{ $t->name_ar }} ({{ $t->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field"><label>العنوان (عربي) *</label><input class="form-control" name="title_ar" required></div>
                <div class="form-field"><label>العنوان (إنجليزي)</label><input class="form-control" name="title_en"></div>
                <div class="form-field"><label>تصفية حسب المنطقة</label>
                    <select class="form-control" name="service_area_id"><option value="">الكل</option>@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name_ar }}</option>@endforeach</select>
                </div>
                <div class="form-field"><label>حالة الحساب</label>
                    <select class="form-control" name="account_status"><option value="">الكل</option><option value="active">نشط</option><option value="suspended">موقوف</option></select>
                </div>
                <div class="form-field"><label>مسجل من تاريخ</label><input class="form-control" type="date" name="registered_from"></div>
                <div class="form-field"><label>نشط خلال (أيام)</label><input class="form-control" type="number" name="active_within_days" placeholder="مثال: 30"></div>
                <div class="form-field"><label>الحد الأدنى للطلبات</label><input class="form-control" type="number" name="min_orders"></div>
                <div class="form-field"><label>جدولة الإرسال (اتركه فارغاً للفوري)</label><input class="form-control" type="datetime-local" name="scheduled_at"></div>
            </div>
            <div class="form-field"><label>محتوى الإشعار (عربي) *</label><textarea class="form-control" name="body_ar" required></textarea></div>
            <div class="form-field"><label>محتوى الإشعار (إنجليزي)</label><textarea class="form-control" name="body_en"></textarea></div>
            <button class="btn btn-primary" type="submit">إرسال / جدولة الحملة</button>
        </form>
    </div>

    {{-- Templates --}}
    <div class="panel">
        <h2 class="panel__title" style="margin-bottom:12px;">قوالب الإشعارات القابلة لإعادة الاستخدام</h2>
        <form method="POST" action="{{ route('admin.notifications.templates.store') }}" style="margin-bottom:16px;">
            @csrf
            <div class="form-grid">
                <div class="form-field"><label>الرمز *</label><input class="form-control" name="code" placeholder="ORDER_ACCEPTED" required></div>
                <div class="form-field"><label>اسم القالب *</label><input class="form-control" name="name_ar" required></div>
                <div class="form-field"><label>العنوان عربي *</label><input class="form-control" name="title_ar" required></div>
                <div class="form-field"><label>القناة</label><select class="form-control" name="channel"><option value="both">داخل التطبيق + Push</option><option value="in_app">داخل التطبيق</option><option value="push">Push فقط</option></select></div>
            </div>
            <div class="form-field"><label>النص عربي *</label><textarea class="form-control" name="body_ar" required></textarea></div>
            <button class="btn btn-ghost btn-sm" type="submit">حفظ القالب</button>
        </form>
        <table class="zh-table">
            <thead><tr><th>الرمز</th><th>الاسم</th><th>القناة</th></tr></thead>
            <tbody>
            @forelse ($templates as $t)
                <tr><td><code>{{ $t->code }}</code></td><td>{{ $t->name_ar }}</td><td>{{ $t->channel }}</td></tr>
            @empty
                <tr><td colspan="3" class="empty-state">لا توجد قوالب بعد</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">سجل الإرسال وتقارير النجاح والفشل</h2>
    <table class="zh-table">
        <thead><tr><th>العنوان</th><th>الجمهور</th><th>المستهدف</th><th>نجاح</th><th>فشل</th><th>الحالة</th><th>التاريخ</th><th>إعادة المحاولة</th></tr></thead>
        <tbody>
        @forelse ($campaigns as $c)
            <tr>
                <td><strong>{{ $c->title_ar }}</strong></td>
                <td><span class="chip chip-selected">{{ $c->audience_type }}</span></td>
                <td>{{ $c->total_recipients }}</td>
                <td>{{ $c->sent_count }}</td>
                <td>{{ $c->failed_count }}</td>
                <td><span class="chip {{ $c->status === 'sent' ? 'chip-done' : 'chip-waiting' }}">{{ $c->status }}</span></td>
                <td>{{ $c->created_at?->format('Y-m-d H:i') }}</td>
                <td>
                    @if ($c->failed_count > 0)
                        <form method="POST" action="{{ route('admin.notifications.campaigns.retry', $c) }}">@csrf<button class="btn btn-sm btn-warn" type="submit">إعادة الإرسال</button></form>
                    @else
                        —
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="empty-state">لا توجد حملات إشعارات بعد</td></tr>
        @endforelse
        </tbody>
    </table>
    <div class="pagination-wrap">{{ $campaigns->links() }}</div>
</div>
@endsection
