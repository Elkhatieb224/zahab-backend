@extends('layouts.admin')

@section('title', $alert['title'])
@section('heading', 'تفاصيل الإشعار')
@section('subtitle', $alert['category_label'])

@php
    $severityMap = [
        'critical' => ['label' => 'عاجل', 'class' => 'chip-cancel'],
        'high' => ['label' => 'مهم', 'class' => 'chip-waiting'],
        'medium' => ['label' => 'متابعة', 'class' => 'chip-selected'],
        'info' => ['label' => 'تنبيه', 'class' => 'chip-done'],
    ];
    $sev = $severityMap[$alert['severity']] ?? $severityMap['info'];
@endphp

@section('content')
<div class="panel">
    <div class="panel__head">
        <div>
            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:8px;">
                <span class="chip {{ $sev['class'] }}">{{ $sev['label'] }}</span>
                <span class="chip chip-selected">{{ $alert['category_label'] }}</span>
                @if (! empty($alert['created_at']))
                    <span style="font-size:12px;color:var(--zh-ink-3);">
                        {{ $alert['created_at']->format('Y-m-d H:i') }} ({{ $alert['created_at']->diffForHumans() }})
                    </span>
                @endif
            </div>
            <h2 class="panel__title" style="font-size:20px;">{{ $alert['title'] }}</h2>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="{{ route('admin.alerts.index') }}" class="btn btn-ghost">كل الإشعارات</a>
            <a href="{{ $alert['target_url'] }}" class="btn btn-primary">{{ $alert['target_label'] }}</a>
        </div>
    </div>

    <div class="alert alert-info" style="margin-bottom:20px;">
        <strong>ملخص التنبيه:</strong> {{ $alert['description'] }}
    </div>

    <div class="table-wrap">
        <table class="zh-table">
            <tbody>
            @foreach ($alert['details'] as $label => $value)
                <tr>
                    <th style="width:220px;">{{ $label }}</th>
                    <td><strong>{{ $value }}</strong></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
