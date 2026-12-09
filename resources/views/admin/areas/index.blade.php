@extends('layouts.admin')

@section('title', __('admin.nav.areas'))
@section('heading', __('admin.nav.areas'))
@section('subtitle', 'إدارة مناطق التغطية الجغرافية عبر البحث أو الاختيار المباشر من الخريطة')

@section('content')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">

<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">إضافة منطقة تغطية جديدة من الخريطة</h2>
            <p class="panel__subtitle">ابحث عن المدينة أو الحي أو اضغط مباشرة على الخريطة لتحديد المركز ونطاق التغطية تلقائياً</p>
        </div>
    </div>

    {{-- Map Search Bar --}}
    <div style="position:relative;margin-bottom:12px;">
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            <input
                type="text"
                id="area-map-search"
                class="form-control"
                style="flex:1;min-width:240px;"
                placeholder="ابحث على الخريطة (مثال: شمال الرياض، حي النرجس، جدة، الدمام)..."
                autocomplete="off"
            >
            <button type="button" id="area-map-search-btn" class="btn btn-primary">بحث على الخريطة</button>
            <button type="button" id="area-mode-circle" class="btn btn-sm btn-primary">نطاق دائري</button>
            <button type="button" id="area-mode-poly" class="btn btn-sm btn-ghost">رسم حدود مخصصة</button>
            <button type="button" id="area-clear-poly" class="btn btn-sm btn-ghost" hidden>مسح النقاط</button>
        </div>
        <div id="area-search-results" style="display:none;position:absolute;top:100%;inset-inline:0;z-index:900;background:#fff;border:1px solid var(--zh-line);border-radius:12px;margin-top:4px;box-shadow:0 12px 28px rgba(11,37,69,0.12);max-height:220px;overflow-y:auto;"></div>
    </div>

    {{-- Interactive Leaflet Map --}}
    <div id="zahab-areas-map" style="height:360px;width:100%;border-radius:16px;border:1px solid var(--zh-line);margin-bottom:14px;z-index:1;"></div>

    <form method="POST" action="{{ route('admin.areas.store') }}">
        @csrf
        <div class="form-grid">
            <div class="form-field">
                <label>الاسم (عربي) *</label>
                <input class="form-control" id="area-name-ar" name="name_ar" placeholder="مثال: شمال الرياض" required>
            </div>
            <div class="form-field">
                <label>رمز المنطقة *</label>
                <input class="form-control" id="area-code" name="code" placeholder="مثال: RIYADH-NORTH" required dir="ltr">
            </div>
            <div class="form-field">
                <label>الاسم (إنجليزي — اختياري)</label>
                <input class="form-control" id="area-name-en" name="name_en" placeholder="North Riyadh" dir="ltr">
            </div>
            <div class="form-field" id="area-radius-wrap">
                <label>نطاق التغطية: <strong id="area-radius-label">10</strong> كم</label>
                <input type="range" id="area-radius-km" min="2" max="50" step="1" value="10" style="width:100%;accent-color:var(--zh-primary);margin-top:8px;">
            </div>
            <div class="form-field">
                <label>خط العرض (تلقائي من الخريطة)</label>
                <input class="form-control" id="area-lat" type="number" step="0.000001" name="center_lat" value="24.713600" dir="ltr" readonly>
            </div>
            <div class="form-field">
                <label>خط الطول (تلقائي من الخريطة)</label>
                <input class="form-control" id="area-lng" type="number" step="0.000001" name="center_lng" value="46.675300" dir="ltr" readonly>
            </div>
        </div>
        <input type="hidden" id="area-polygon-raw" name="polygon_raw">
        <button class="btn btn-primary" type="submit">حفظ وإضافة المنطقة</button>
    </form>
</div>

<div class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">مناطق التغطية المسجلة ({{ $areas->count() }})</h2>
            <p class="panel__subtitle">اضغط على أي منطقة لعرض موقعها على الخريطة أعلاه</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="zh-table">
            <thead>
            <tr>
                <th>الرمز</th>
                <th>المنطقة</th>
                <th>المركز الجغرافي</th>
                <th>الطلبات (الكثافة)</th>
                <th>السائقون</th>
                <th>قواعد التسعير</th>
                <th>الحالة</th>
                <th>الإجراء</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($areas as $a)
                <tr>
                    <td><code>{{ $a->code }}</code></td>
                    <td>
                        <a href="#zahab-areas-map" onclick="window.focusZahabArea && window.focusZahabArea({{ (float) ($a->center_lat ?? 24.7136) }}, {{ (float) ($a->center_lng ?? 46.6753) }}, @js($a->name_ar))">
                            <strong>{{ $a->name_ar }}</strong>
                        </a>
                        {{ $a->name_en ? '('.$a->name_en.')' : '' }}
                    </td>
                    <td dir="ltr">{{ $a->center_lat ? number_format((float)$a->center_lat, 4).', '.number_format((float)$a->center_lng, 4) : '—' }}</td>
                    <td>{{ number_format((int)$a->orders_count) }}</td>
                    <td>{{ number_format((int)$a->captains_count) }}</td>
                    <td>{{ number_format((int)$a->pricing_rules_count) }}</td>
                    <td><span class="chip {{ $a->is_active ? 'chip-done' : 'chip-cancel' }}">{{ $a->is_active ? 'فعالة' : 'معطلة' }}</span></td>
                    <td>
                        <form method="POST" action="{{ route('admin.areas.toggle', $a) }}">
                            @csrf
                            <button class="btn btn-sm btn-ghost" type="submit">{{ $a->is_active ? 'تعطيل' : 'تفعيل' }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-state">لا توجد مناطق تغطية مسجلة</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@php
    $mapAreas = $areas->map(fn ($a) => [
        'name' => $a->name_ar,
        'lat' => $a->center_lat ? (float) $a->center_lat : null,
        'lng' => $a->center_lng ? (float) $a->center_lng : null,
        'active' => (bool) $a->is_active,
    ])->values();
@endphp
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const mapEl = document.getElementById('zahab-areas-map');
    if (!mapEl || typeof L === 'undefined') return;

    const latInput = document.getElementById('area-lat');
    const lngInput = document.getElementById('area-lng');
    const nameArInput = document.getElementById('area-name-ar');
    const codeInput = document.getElementById('area-code');
    const radiusSlider = document.getElementById('area-radius-km');
    const radiusLabel = document.getElementById('area-radius-label');
    const radiusWrap = document.getElementById('area-radius-wrap');
    const polyInput = document.getElementById('area-polygon-raw');
    const searchInput = document.getElementById('area-map-search');
    const searchBtn = document.getElementById('area-map-search-btn');
    const resultsBox = document.getElementById('area-search-results');
    const btnCircle = document.getElementById('area-mode-circle');
    const btnPoly = document.getElementById('area-mode-poly');
    const btnClearPoly = document.getElementById('area-clear-poly');

    const map = L.map('zahab-areas-map').setView([24.7136, 46.6753], 11);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        attribution: '&copy; OpenStreetMap'
    }).addTo(map);

    // Plot existing areas
    const existingAreas = @json($mapAreas);

    existingAreas.forEach((a) => {
        if (a.lat && a.lng) {
            L.circleMarker([a.lat, a.lng], {
                radius: 7,
                color: a.active ? '#157a52' : '#e5484d',
                fillColor: a.active ? '#157a52' : '#e5484d',
                fillOpacity: 0.8
            }).addTo(map).bindPopup('<strong>' + a.name + '</strong>');
        }
    });

    let mode = 'circle';
    let polyPoints = [];
    let customPolyLayer = null;

    const marker = L.marker([24.7136, 46.6753], { draggable: true }).addTo(map);
    const circle = L.circle([24.7136, 46.6753], {
        radius: Number(radiusSlider.value) * 1000,
        color: '#16b5d9',
        fillColor: '#16b5d9',
        fillOpacity: 0.16,
        weight: 2
    }).addTo(map);

    const buildCirclePolygon = (lat, lng, radiusKm) => {
        const pts = [];
        const earthRadius = 6371;
        const steps = 16;
        for (let i = 0; i < steps; i++) {
            const angle = (i / steps) * 2 * Math.PI;
            const dLat = (radiusKm / earthRadius) * (180 / Math.PI) * Math.sin(angle);
            const dLng = ((radiusKm / earthRadius) * (180 / Math.PI) * Math.cos(angle)) / Math.cos(lat * Math.PI / 180);
            pts.push({ lat: Number((lat + dLat).toFixed(6)), lng: Number((lng + dLng).toFixed(6)) });
        }
        return pts;
    };

    const setCenter = (lat, lng, pan = false) => {
        const fLat = Number(lat).toFixed(6);
        const fLng = Number(lng).toFixed(6);
        latInput.value = fLat;
        lngInput.value = fLng;
        marker.setLatLng([lat, lng]);
        circle.setLatLng([lat, lng]);
        if (mode === 'circle') {
            polyInput.value = JSON.stringify(buildCirclePolygon(Number(lat), Number(lng), Number(radiusSlider.value)));
        }
        if (pan) map.setView([lat, lng], 12);
    };

    // Initialize polygon
    setCenter(24.7136, 46.6753, false);

    marker.on('dragend', () => {
        const pos = marker.getLatLng();
        setCenter(pos.lat, pos.lng, false);
    });

    radiusSlider.addEventListener('input', () => {
        radiusLabel.textContent = radiusSlider.value;
        circle.setRadius(Number(radiusSlider.value) * 1000);
        setCenter(Number(latInput.value), Number(lngInput.value), false);
    });

    const redrawCustomPoly = () => {
        if (customPolyLayer) map.removeLayer(customPolyLayer);
        if (polyPoints.length >= 2) {
            customPolyLayer = L.polygon(polyPoints.map(p => [p.lat, p.lng]), {
                color: '#0e9ac0',
                fillColor: '#16b5d9',
                fillOpacity: 0.2,
                weight: 2
            }).addTo(map);
        }
        polyInput.value = polyPoints.length >= 3 ? JSON.stringify(polyPoints) : '';
        if (polyPoints.length > 0) {
            const avgLat = polyPoints.reduce((s, p) => s + p.lat, 0) / polyPoints.length;
            const avgLng = polyPoints.reduce((s, p) => s + p.lng, 0) / polyPoints.length;
            latInput.value = avgLat.toFixed(6);
            lngInput.value = avgLng.toFixed(6);
            marker.setLatLng([avgLat, avgLng]);
        }
    };

    map.on('click', (e) => {
        if (mode === 'circle') {
            setCenter(e.latlng.lat, e.latlng.lng, false);
        } else {
            polyPoints.push({ lat: Number(e.latlng.lat.toFixed(6)), lng: Number(e.latlng.lng.toFixed(6)) });
            redrawCustomPoly();
        }
    });

    btnCircle.addEventListener('click', () => {
        mode = 'circle';
        btnCircle.className = 'btn btn-sm btn-primary';
        btnPoly.className = 'btn btn-sm btn-ghost';
        btnClearPoly.hidden = true;
        radiusWrap.style.display = '';
        if (customPolyLayer) map.removeLayer(customPolyLayer);
        circle.addTo(map);
        setCenter(Number(latInput.value), Number(lngInput.value), false);
    });

    btnPoly.addEventListener('click', () => {
        mode = 'poly';
        btnPoly.className = 'btn btn-sm btn-primary';
        btnCircle.className = 'btn btn-sm btn-ghost';
        btnClearPoly.hidden = false;
        radiusWrap.style.display = 'none';
        map.removeLayer(circle);
        polyPoints = [];
        redrawCustomPoly();
    });

    btnClearPoly.addEventListener('click', () => {
        polyPoints = [];
        redrawCustomPoly();
    });

    window.focusZahabArea = (lat, lng, name) => {
        map.setView([lat, lng], 13);
        L.popup().setLatLng([lat, lng]).setContent('<strong>' + name + '</strong>').openOn(map);
    };

    // Nominatim Map Search
    const runSearch = async () => {
        const q = searchInput.value.trim();
        if (!q) return;
        resultsBox.style.display = 'block';
        resultsBox.innerHTML = '<div style="padding:10px 14px;font-size:13px;color:var(--zh-ink-3);">جاري البحث...</div>';
        try {
            const url = 'https://nominatim.openstreetmap.org/search?format=json&accept-language=ar&countrycodes=sa&limit=6&q=' + encodeURIComponent(q);
            const res = await fetch(url);
            const data = await res.json();
            if (!data.length) {
                resultsBox.innerHTML = '<div style="padding:10px 14px;font-size:13px;color:var(--zh-ink-3);">لم يتم العثور على نتائج مطابقة.</div>';
                return;
            }
            resultsBox.innerHTML = '';
            data.forEach((item) => {
                const row = document.createElement('button');
                row.type = 'button';
                row.style.cssText = 'display:block;width:100%;text-align:start;padding:10px 14px;border:none;border-bottom:1px solid var(--zh-line);background:#fff;cursor:pointer;font-family:inherit;font-size:13px;color:var(--zh-ink);';
                row.textContent = item.display_name;
                row.addEventListener('click', () => {
                    const lat = parseFloat(item.lat);
                    const lng = parseFloat(item.lon);
                    setCenter(lat, lng, true);
                    if (!nameArInput.value.trim()) {
                        nameArInput.value = item.display_name.split('،')[0].split(',')[0].trim();
                    }
                    if (!codeInput.value.trim()) {
                        codeInput.value = 'AREA-' + Math.floor(1000 + Math.random() * 9000);
                    }
                    resultsBox.style.display = 'none';
                });
                resultsBox.appendChild(row);
            });
        } catch (err) {
            resultsBox.innerHTML = '<div style="padding:10px 14px;font-size:13px;color:var(--zh-danger);">تعذر الاتصال بخدمة البحث حالياً، يمكنك الضغط مباشرة على الخريطة.</div>';
        }
    };

    searchBtn.addEventListener('click', runSearch);
    searchInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            runSearch();
        }
    });
    document.addEventListener('click', (e) => {
        if (!resultsBox.contains(e.target) && e.target !== searchInput && e.target !== searchBtn) {
            resultsBox.style.display = 'none';
        }
    });
});
</script>
@endsection
