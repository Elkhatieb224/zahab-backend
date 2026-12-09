@extends('layouts.admin')

@section('title', 'البنرات الترويجية')
@section('heading', 'البنرات الترويجية')
@section('subtitle', 'إدارة البنرات والصور الإعلانية الظاهرة في التطبيق')

@php
    $statusLabels = [
        'published' => ['label' => 'منشور', 'class' => 'chip-done'],
        'draft' => ['label' => 'مسودة', 'class' => 'chip-waiting'],
        'archived' => ['label' => 'مؤرشف', 'class' => 'chip-cancel'],
    ];
@endphp

@section('content')
<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">إضافة بنر ترويجي جديد</h2>
            <p class="panel__subtitle">أضف عنوان البنر والصورة الإعلانية ليظهر للمستخدمين داخل التطبيق</p>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.banners.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="form-grid">
            <div class="form-field">
                <label>العنوان *</label>
                <input class="form-control" name="title" placeholder="مثلاً: خصم 20% على التوصيل" required>
            </div>
            <div class="form-field">
                <label>وصف قصير</label>
                <input class="form-control" name="subtitle" placeholder="تفاصيل العرض...">
            </div>
            <div class="form-field">
                <label>صورة البنر (JPG / PNG / WebP)</label>
                <input class="form-control" type="file" name="image" accept="image/jpeg,image/png,image/webp">
            </div>
            <div class="form-field">
                <label>الحالة</label>
                <select class="form-control" name="status">
                    <option value="published">منشور</option>
                    <option value="draft">مسودة</option>
                </select>
            </div>
            <div class="form-field">
                <label>الترتيب</label>
                <input class="form-control" type="number" min="0" name="sort_order" value="0">
            </div>
        </div>
        <button class="btn btn-primary" type="submit">حفظ البنر</button>
    </form>
</div>

<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">قائمة البنرات</h2>
            <p class="panel__subtitle">البنرات المسجلة وحالة نشرها في التطبيق</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>الصورة</th>
                <th>العنوان</th>
                <th>الوصف</th>
                <th>الحالة</th>
                <th>الترتيب</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($banners as $banner)
                @php
                    $st = $statusLabels[$banner->status] ?? ['label' => $banner->status, 'class' => 'chip-waiting'];
                    $imgUrl = $banner->asset_path
                        ? (str_starts_with($banner->asset_path, 'http') || str_starts_with($banner->asset_path, '/')
                            ? $banner->asset_path
                            : asset('storage/' . $banner->asset_path))
                        : null;
                @endphp
                <tr>
                    <td>
                        @if ($imgUrl)
                            <img src="{{ $imgUrl }}" alt="{{ $banner->title }}" style="width:96px;height:52px;object-fit:cover;border-radius:8px;border:1px solid var(--zh-line);">
                        @else
                            <span style="font-size:12px;color:var(--zh-ink-3);">بدون صورة</span>
                        @endif
                    </td>
                    <td><strong>{{ $banner->title }}</strong></td>
                    <td>{{ $banner->subtitle ?? '—' }}</td>
                    <td><span class="chip {{ $st['class'] }}">{{ $st['label'] }}</span></td>
                    <td>{{ (int) $banner->sort_order }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-state">لا توجد بنرات مسجلة بعد</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrap">{{ $banners->links() }}</div>
</div>
@endsection
