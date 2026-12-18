{{-- Status data provided by AccessStatusComposer --}}
@php
    $compactNavigation = (bool) ($modernNavigation ?? false);
    $isImpersonatingSession = app(\App\Services\Impersonation\ImpersonationService::class)->isImpersonating(request());
@endphp
{{-- User Profile Dropdown --}}
<div class="drop-down user-menu ms-3" data-dropdown="" data-dropdown-position="top">
    <button type="button" class="drop-down-btn" aria-expanded="false" aria-controls="navbar-account-menu" aria-label="{{ lang('Account', 'account') }}">
        <img src="{{ asset(authUser()->avatar) }}" alt="" class="user-img">
        <span class="user-name">{{ $compactNavigation ? lang('Account', 'account') : authUser()->name }}</span>
        @if ($compactNavigation)<span class="nav-mobile-account-name">{{ authUser()->name }}</span>@endif
        <i class="fa fa-angle-down ms-2 nav-account-chevron" aria-hidden="true"></i>
    </button>
    <div class="drop-down-menu{{ $compactNavigation ? ' nav-account-panel' : '' }}" id="navbar-account-menu">
        @if ($compactNavigation)
            <div class="nav-account-identity">
                <img src="{{ asset(authUser()->avatar) }}" alt="" width="40" height="40" class="nav-account-avatar">
                <div class="nav-account-name"><strong>{{ authUser()->name }}</strong><span>{{ lang('My account', 'account') }}</span></div>
            </div>
            <div class="nav-section-label">{{ lang('Workspace') }}</div>
        @endif
        <a href="{{ route('user.dashboard.index') }}" class="drop-down-item" @if (request()->routeIs('user.dashboard.index')) aria-current="page" @endif>
            <i class="fa-solid fa-gauge" aria-hidden="true"></i>
            <span>{{ lang('Dashboard', 'dashboard') }}</span>
        </a>
        <a href="{{ route('user.bots.index') }}" class="drop-down-item" @if (request()->routeIs('user.bots.*')) aria-current="page" @endif>
            <i class="fas fa-robot" aria-hidden="true"></i>
            <span>{{ $compactNavigation ? lang('Bot List') : lang('Trading Bots') }}</span>
        </a>
        <a href="{{ route('user.operations.index') }}" class="drop-down-item">
            <i class="fas fa-tasks"></i>
            <span>Operations</span>
        </a>
        @if (!isset($exchangeAccessAllowed) || $exchangeAccessAllowed)
            <a href="{{ route('user.exchange-accounts.index') }}" class="drop-down-item">
                <i class="fas fa-plug"></i>
                <span>Exchange</span>
            </a>
        @endif
        @if ($compactNavigation)
            <div class="nav-section-label nav-account-separator">{{ lang('Account', 'account') }}</div>
        <a href="{{ route('user.settings.index') }}" class="drop-down-item" @if (request()->routeIs('user.settings.index')) aria-current="page" @endif>
            <i class="fa-solid fa-user" aria-hidden="true"></i>
            <span>{{ lang('Profile', 'account') }} <span class="nav-profile-settings">&amp; {{ lang('Settings', 'account') }}</span></span>
        </a>
            <a href="{{ route('user.settings.billing') }}" class="drop-down-item"><i class="fa fa-credit-card" aria-hidden="true"></i><span>{{ lang('Subscription & Billing') }}</span></a>
        @endif
        <a href="{{ route('user.settings.affiliate') }}" class="drop-down-item">
            <i class="fa-solid fa-link"></i>
            <span>Affiliate</span>
        </a>
        @unless ($compactNavigation)
        <a href="{{ route('user.settings.index') }}" class="drop-down-item">
            <i class="fa fa-cog"></i>
            <span>{{ lang('Settings', 'account') }}</span>
        </a>
        @endunless
        @if ($compactNavigation)<div class="nav-account-signout-separator" aria-hidden="true"></div>@endif
        @if ($isImpersonatingSession)
            <a href="#"
                onclick="event.preventDefault(); document.getElementById('leave-impersonation-form').submit();"
                class="drop-down-item text-danger nav-account-signout">
                <i class="fa fa-user-secret"></i>
                <span>Leave impersonation</span>
            </a>
        @else
            <a href="#" onclick="event.preventDefault(); document.getElementById('logout-form').submit();"
                class="drop-down-item text-danger nav-account-signout">
                <i class="fa fa-power-off"></i>
                <span>{{ lang('Logout', 'auth') }}</span>
            </a>
        @endif
    </div>
</div>
<form id="logout-form" class="d-inline" action="{{ route('logout') }}" method="POST">
    @csrf
</form>
<form id="leave-impersonation-form" class="d-inline" action="{{ route('user.impersonation.leave') }}" method="POST">
    @csrf
</form>
