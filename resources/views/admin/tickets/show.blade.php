@extends('layouts.admin')

@section('title', 'تذكرة دعم')
@section('heading', 'تذكرة دعم #' . \Illuminate\Support\Str::substr($ticket->public_id, -6))
@section('subtitle', $ticket->subject)

@php
    $statusLabels = [
        'open' => ['label' => 'مفتوحة', 'class' => 'chip-waiting'],
        'pending' => ['label' => 'قيد الانتظار', 'class' => 'chip-selected'],
        'resolved' => ['label' => 'محلولة', 'class' => 'chip-done'],
        'closed' => ['label' => 'مغلقة', 'class' => 'chip-done'],
    ];

    $sourceLabels = [
        'customer_app' => 'تطبيق العميل',
        'captain_app' => 'تطبيق السائق',
        'driver_app' => 'تطبيق السائق',
        'admin' => 'لوحة التحكم',
        'web' => 'الموقع الإلكتروني',
    ];

    $actorLabels = [
        'customer' => 'العميل',
        'captain' => 'السائق',
        'driver' => 'السائق',
        'admin' => 'الدعم الفني',
        'system' => 'النظام',
    ];

    $st = $statusLabels[$ticket->status] ?? ['label' => $ticket->status, 'class' => 'chip-waiting'];
    $src = $sourceLabels[$ticket->source] ?? $ticket->source;
    $opener = $ticket->opener;
    $openerName = $opener?->customerProfile?->full_name
        ?? $opener?->captain?->full_name
        ?? $opener?->phone;
    $openerUrl = $opener
        ? ($opener->actor_type === 'captain' ? route('admin.captains.show', $opener->id) : route('admin.customers.show', $opener->id))
        : null;
@endphp

@section('content')
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">{{ $ticket->subject }}</h2>
            <p class="panel__subtitle">
                الحالة: <span class="chip {{ $st['class'] }}">{{ $st['label'] }}</span>
                · المصدر: <span class="chip chip-selected">{{ $src }}</span>
                @if ($ticket->order)
                    · الطلب المرتبط:
                    <a href="{{ route('admin.orders.show', $ticket->order) }}" style="color:var(--zh-primary-deep);font-weight:700;text-decoration:none;">
                        #{{ \Illuminate\Support\Str::substr($ticket->order->public_id, -6) }}
                    </a>
                @endif
            </p>
        </div>
        <a class="btn btn-ghost btn-sm" href="{{ route('admin.tickets.index') }}">← العودة للتذاكر</a>
    </div>

    @if ($opener)
        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;padding:12px 14px;border:1px solid var(--zh-line);border-radius:12px;background:var(--zh-bg);">
            <div>
                <div style="font-size:12px;color:var(--zh-ink-3);margin-bottom:2px;">
                    {{ $opener->actor_type === 'captain' ? 'السائق المسجل في التطبيق' : 'العميل المسجل في التطبيق' }}
                </div>
                <strong style="font-size:15px;">{{ $openerName }}</strong>
                @if ($opener->phone)
                    <span style="margin-inline-start:8px;font-size:13px;color:var(--zh-ink-2);" dir="ltr">{{ $opener->phone }}</span>
                @endif
            </div>
            <a class="btn btn-sm btn-primary" href="{{ $openerUrl }}">
                الدخول إلى حساب {{ $opener->actor_type === 'captain' ? 'السائق' : 'العميل' }} ←
            </a>
        </div>
    @endif
</div>

<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">المحادثة</h2>
    @forelse ($ticket->messages as $message)
        @php
            $authorLabel = $actorLabels[$message->author_actor] ?? $message->author_actor;
            $isCustomerSide = in_array($message->author_actor, ['customer', 'captain', 'driver'], true);
        @endphp
        <div style="border-bottom:1px solid var(--zh-line);padding:12px 0;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;flex-wrap:wrap;">
                <div style="display:flex;align-items:center;gap:8px;">
                    <span class="chip {{ $isCustomerSide ? 'chip-waiting' : 'chip-done' }}">{{ $authorLabel }}</span>
                    @if ($isCustomerSide && $opener)
                        <a href="{{ $openerUrl }}" style="font-weight:700;color:var(--zh-primary-deep);text-decoration:none;">
                            {{ $openerName }}
                        </a>
                    @endif
                </div>
                <span class="kpi-card__hint" dir="ltr">{{ $message->created_at?->format('Y-m-d H:i') }}</span>
            </div>
            <div style="font-size:14px;line-height:1.6;">{{ $message->body }}</div>
        </div>
    @empty
        <div class="empty-state">لا توجد رسائل في هذه التذكرة بعد</div>
    @endforelse
</div>

@if ($ticket->status !== 'closed')
<div class="panel">
    <h2 class="panel__title" style="margin-bottom:12px;">إضافة رد</h2>
    <form method="POST" action="{{ route('admin.tickets.reply', $ticket) }}">
        @csrf
        <div class="form-field">
            <label>نص الرد *</label>
            <textarea class="form-control" name="body" rows="4" placeholder="اكتب رد فريق الدعم هنا..." required style="height:auto;padding:10px"></textarea>
        </div>
        <div style="display:flex;gap:8px;align-items:center;margin-top:10px;flex-wrap:wrap;">
            <button class="btn btn-primary" type="submit">إرسال الرد</button>
        </div>
    </form>
    <form method="POST" action="{{ route('admin.tickets.close', $ticket) }}" style="margin-top:12px">
        @csrf
        <button class="btn btn-ghost" type="submit">إغلاق التذكرة</button>
    </form>
</div>
@endif
@endsection
