@php
    $perms = $adminPermissions ?? [];
    $can = fn (string $code) => in_array('system.super', $perms, true) || in_array($code, $perms, true);
    $ordersBadge = $navBadges['orders'] ?? 0;
    $captainsBadge = $navBadges['captains'] ?? 0;
    $disputesBadge = $navBadges['disputes'] ?? 0;
    $withdrawalsBadge = $navBadges['withdrawals'] ?? 0;
@endphp
<aside class="admin-sidebar" id="admin-sidebar">
    <img class="admin-sidebar__deco admin-sidebar__deco--1" src="{{ asset('images/admin/deco-1.svg') }}" alt="" width="220" height="220">
    <img class="admin-sidebar__deco admin-sidebar__deco--2" src="{{ asset('images/admin/deco-2.svg') }}" alt="" width="160" height="160">

    <button type="button" class="admin-sidebar__close" id="admin-sidebar-close" aria-label="إغلاق القائمة">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
        </svg>
    </button>

    <div class="admin-brand">
        <a href="{{ route('admin.dashboard') }}">
            <img src="{{ asset('images/admin/logo-full.svg') }}" alt="زهاب" width="132">
        </a>
    </div>

    <div class="admin-nav-group">{{ __('admin.nav.group_main') }}</div>
    <ul class="admin-nav">
        @if ($can('dashboard.overview.read'))
            <li>
                <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}">
                    <img src="{{ asset('images/admin/icon-home.svg') }}" alt="">
                    <span class="nav-label">{{ __('admin.nav.dashboard') }}</span>
                </a>
            </li>
        @endif
        @if ($can('orders.read'))
            <li>
                <a href="{{ route('admin.orders.index') }}" class="{{ request()->routeIs('admin.orders.*') ? 'is-active' : '' }}">
                    <img src="{{ asset('images/admin/icon-orders.svg') }}" alt="">
                    <span class="nav-label">{{ __('admin.nav.orders') }}</span>
                    @if ($ordersBadge > 0)
                        <span class="nav-badge">{{ $ordersBadge }}</span>
                    @endif
                </a>
            </li>
        @endif
        @if ($can('captains.read'))
            <li>
                <a href="{{ route('admin.captains.index') }}" class="{{ request()->routeIs('admin.captains.*') ? 'is-active' : '' }}">
                    <img src="{{ asset('images/admin/icon-bike.svg') }}" alt="">
                    <span class="nav-label">{{ __('admin.nav.drivers') }}</span>
                    @if ($captainsBadge > 0)
                        <span class="nav-badge">{{ $captainsBadge }}</span>
                    @endif
                </a>
            </li>
        @endif
        @if ($can('customers.read'))
            <li>
                <a href="{{ route('admin.customers.index') }}" class="{{ request()->routeIs('admin.customers.*') ? 'is-active' : '' }}">
                    <img src="{{ asset('images/admin/icon-users.svg') }}" alt="">
                    <span class="nav-label">{{ __('admin.nav.customers') }}</span>
                </a>
            </li>
        @endif
        @if ($can('areas.read'))
            <li>
                <a href="{{ route('admin.areas.index') }}" class="{{ request()->routeIs('admin.areas.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.areas') }}</span>
                </a>
            </li>
        @endif
    </ul>

    <div class="admin-nav-group">{{ __('admin.nav.group_finance') }}</div>
    <ul class="admin-nav">
        @if ($can('finance.ledger.read'))
            <li>
                <a href="{{ route('admin.finance.index') }}" class="{{ request()->routeIs('admin.finance.*') ? 'is-active' : '' }}">
                    <img src="{{ asset('images/admin/icon-wallet.svg') }}" alt="">
                    <span class="nav-label">{{ __('admin.nav.finance') }}</span>
                </a>
            </li>
        @endif
        @if ($can('rewards.read'))
            <li>
                <a href="{{ route('admin.rewards.index') }}" class="{{ request()->routeIs('admin.rewards.*') ? 'is-active' : '' }}">
                    <img src="{{ asset('images/admin/icon-gift.svg') }}" alt="">
                    <span class="nav-label">{{ __('admin.nav.rewards') }}</span>
                </a>
            </li>
        @endif
        @if ($can('pricing.read'))
            <li>
                <a href="{{ route('admin.pricing.index') }}" class="{{ request()->routeIs('admin.pricing.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.pricing') }}</span>
                </a>
            </li>
        @endif
        @if ($can('wallets.read'))
            <li>
                <a href="{{ route('admin.wallets.index') }}" class="{{ request()->routeIs('admin.wallets.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.wallets') }}</span>
                </a>
            </li>
        @endif
        @if ($can('withdrawals.read'))
            <li>
                <a href="{{ route('admin.withdrawals.index') }}" class="{{ request()->routeIs('admin.withdrawals.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.withdrawals') }}</span>
                    @if ($withdrawalsBadge > 0)
                        <span class="nav-badge">{{ $withdrawalsBadge }}</span>
                    @endif
                </a>
            </li>
        @endif
    </ul>

    <div class="admin-nav-group">{{ __('admin.nav.group_growth') }}</div>
    <ul class="admin-nav">
        @if ($can('content.coupons.write'))
            <li>
                <a href="{{ route('admin.coupons.index') }}" class="{{ request()->routeIs('admin.coupons.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.coupons') }}</span>
                </a>
            </li>
        @endif
        @if ($can('subscriptions.read'))
            <li>
                <a href="{{ route('admin.subscriptions.index') }}" class="{{ request()->routeIs('admin.subscriptions.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.subscriptions') }}</span>
                </a>
            </li>
        @endif
        @if ($can('notifications.read'))
            <li>
                <a href="{{ route('admin.notifications.index') }}" class="{{ request()->routeIs('admin.notifications.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.notifications') }}</span>
                </a>
            </li>
        @endif
        @if ($can('disputes.read'))
            <li>
                <a href="{{ route('admin.disputes.index') }}" class="{{ request()->routeIs('admin.disputes.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.disputes') }}</span>
                    @if ($disputesBadge > 0)
                        <span class="nav-badge">{{ $disputesBadge }}</span>
                    @endif
                </a>
            </li>
        @endif
        @if ($can('tickets.read'))
            <li>
                <a href="{{ route('admin.tickets.index') }}" class="{{ request()->routeIs('admin.tickets.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.tickets') }}</span>
                </a>
            </li>
        @endif
    </ul>

    <div class="admin-nav-group">{{ __('admin.nav.group_governance') }}</div>
    <ul class="admin-nav">
        @if ($can('reports.commercial.read') || $can('reports.finance.read'))
            <li>
                <a href="{{ route('admin.reports.index') }}" class="{{ request()->routeIs('admin.reports.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.reports') }}</span>
                </a>
            </li>
        @endif
        @if ($can('policies.read'))
            <li>
                <a href="{{ route('admin.policies.index') }}" class="{{ request()->routeIs('admin.policies.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.policies') }}</span>
                </a>
            </li>
        @endif
        @if ($can('roles.read') || $can('admin_users.read'))
            <li>
                <a href="{{ route('admin.rbac.index') }}" class="{{ request()->routeIs('admin.rbac.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.rbac') }}</span>
                </a>
            </li>
        @endif
        @if ($can('audit.read'))
            <li>
                <a href="{{ route('admin.audit.index') }}" class="{{ request()->routeIs('admin.audit.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.audit') }}</span>
                </a>
            </li>
        @endif
        @if ($can('content.banners.write'))
            <li>
                <a href="{{ route('admin.banners.index') }}" class="{{ request()->routeIs('admin.banners.*') ? 'is-active' : '' }}">
                    <span class="nav-icon-dot"></span>
                    <span class="nav-label">{{ __('admin.nav.banners') }}</span>
                </a>
            </li>
        @endif
        @if ($can('settings.read'))
            <li>
                <a href="{{ route('admin.settings.index') }}" class="{{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}">
                    <img src="{{ asset('images/admin/icon-settings.svg') }}" alt="">
                    <span class="nav-label">{{ __('admin.nav.settings') }}</span>
                </a>
            </li>
        @endif
    </ul>

    @if ($can('captains.read') && $captainsBadge > 0)
        <div class="admin-sidebar__help">
            <h3>{{ $captainsBadge }} سائقين بانتظار المراجعة</h3>
            <p>راجع بياناتهم وفعّل حساباتهم</p>
            <a class="btn-yellow" href="{{ route('admin.captains.index', ['kyc_status' => 'submitted']) }}">مراجعة الآن</a>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.logout') }}" style="margin-top: 14px;">
        @csrf
        <button type="submit" class="admin-sidebar__logout">
            <img src="{{ asset('images/admin/icon-logout.svg') }}" alt="">
            <span>{{ __('admin.logout') }}</span>
        </button>
    </form>
</aside>
