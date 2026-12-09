<!DOCTYPE html>
<html lang="{{ $adminLocale ?? 'ar' }}" dir="{{ $adminDir ?? 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', __('admin.admin_panel')) — {{ __('admin.brand') }}</title>
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body class="admin-body">
<div class="admin-shell">
    @include('admin.partials.sidebar')
    <div class="admin-sidebar-backdrop" id="admin-sidebar-backdrop" aria-hidden="true"></div>
    <div class="admin-main">
        <header class="admin-topbar">
            <button
                type="button"
                class="admin-menu-btn"
                id="admin-sidebar-toggle"
                aria-label="فتح القائمة الجانبية"
                aria-controls="admin-sidebar"
                aria-expanded="false"
            >
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
            </button>

            <div class="admin-topbar__title">
                <h1>@yield('heading', __('admin.nav.dashboard'))</h1>
                <p>@yield('subtitle', 'لوحة تحكم وإدارة زهاب')</p>
            </div>
            <div class="admin-topbar__spacer"></div>

            <form class="admin-search" method="GET" action="{{ route('admin.orders.index') }}">
                <input type="search" name="q" placeholder="{{ __('admin.search_placeholder') }}" value="{{ request('q') }}">
                <img src="{{ asset('images/admin/icon-search.svg') }}" alt="" width="17" height="17">
            </form>

            <div class="admin-date">
                <span>{{ now('Asia/Riyadh')->locale($adminLocale ?? 'ar')->translatedFormat('l، j F Y') }}</span>
                <img src="{{ asset('images/admin/icon-calendar.svg') }}" alt="" width="16" height="16">
            </div>

            <div class="admin-bell-wrap" id="admin-bell-wrap">
                <button
                    type="button"
                    class="admin-bell"
                    id="admin-bell-toggle"
                    aria-haspopup="true"
                    aria-expanded="false"
                    aria-controls="admin-bell-menu"
                    aria-label="إشعارات لوحة التحكم"
                    title="إشعارات لوحة التحكم"
                >
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"></path>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                    </svg>
                    @if (($adminAlertsCount ?? 0) > 0)
                        <span class="admin-bell__badge">{{ $adminAlertsCount > 99 ? '99+' : $adminAlertsCount }}</span>
                    @endif
                </button>

                <div class="admin-bell-menu" id="admin-bell-menu" hidden>
                    <div class="admin-bell-menu__head">
                        <div>
                            <strong>إشعارات لوحة التحكم</strong>
                            <span>{{ ($adminAlertsCount ?? 0) > 0 ? $adminAlertsCount . ' تنبيه نشط للإدارة' : 'لا توجد تنبيهات معلقة' }}</span>
                        </div>
                        <a href="{{ route('admin.alerts.index') }}" class="panel__link">عرض الكل</a>
                    </div>

                    <div class="admin-bell-menu__list">
                        @forelse (($adminAlerts ?? []) as $alertItem)
                            <a href="{{ $alertItem['alert_url'] }}" class="admin-bell-item">
                                <span class="admin-bell-item__dot admin-bell-item__dot--{{ $alertItem['severity'] }}"></span>
                                <div class="admin-bell-item__body">
                                    <div class="admin-bell-item__meta">
                                        <span class="admin-bell-item__cat">{{ $alertItem['category_label'] }}</span>
                                        <span class="admin-bell-item__time">{{ $alertItem['created_at']->diffForHumans() }}</span>
                                    </div>
                                    <strong>{{ $alertItem['title'] }}</strong>
                                    <p>{{ $alertItem['summary'] }}</p>
                                </div>
                            </a>
                        @empty
                            <div class="admin-bell-menu__empty">
                                لا توجد تنبيهات معلقة حالياً — جميع العمليات تسير بشكل سليم.
                            </div>
                        @endforelse
                    </div>

                    <div class="admin-bell-menu__foot">
                        <a href="{{ route('admin.alerts.index') }}">فتح مركز إشعارات الإدارة</a>
                    </div>
                </div>
            </div>

            <a href="{{ route('admin.profile.edit') }}" class="admin-user-chip" title="إدارة الحساب">
                <div class="admin-user-chip__avatar">
                    {{ mb_substr(auth('admin')->user()?->display_name ?? 'م', 0, 1) }}
                </div>
                <div class="admin-user-chip__text">
                    <strong>{{ auth('admin')->user()?->display_name }}</strong>
                    <span>{{ auth('admin')->user()?->email }}</span>
                </div>
            </a>
        </header>

        <main class="admin-content">
            @if (session('status'))
                <div class="alert alert-success">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul style="margin:0;padding-inline-start:18px">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
