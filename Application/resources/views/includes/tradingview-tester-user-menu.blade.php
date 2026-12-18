@php
    $authenticatedIdentity = $authenticatedIdentity ?? null;
    $hasAuthenticatedIdentity = is_array($authenticatedIdentity) && !empty($authenticatedIdentity['name']);
    $profileName = $authenticatedIdentity['name'] ?? '';
    $profileAvatar = $authenticatedIdentity['avatar_url'] ?? asset($settings->media->dark_logo);
    $dashboardUrl = $authenticatedIdentity['dashboard_url'] ?? '#';
    $settingsUrl = $authenticatedIdentity['settings_url'] ?? '';
    $logoutUrl = $authenticatedIdentity['logout_url'] ?? '';
    $logoutMethod = strtoupper($authenticatedIdentity['logout_method'] ?? 'POST');
@endphp

<div id="testerNavbarProfileMenu"
    class="drop-down user-menu ms-3 {{ $hasAuthenticatedIdentity ? '' : 'd-none' }}"
    data-dropdown=""
    data-dropdown-position="top">
    <div class="drop-down-btn">
        <img id="testerNavbarProfileAvatar" src="{{ $profileAvatar }}" alt="{{ $profileName }}" class="user-img">
        <span id="testerNavbarProfileName" class="user-name">{{ $profileName }}</span>
        <i class="fa fa-angle-down ms-2"></i>
    </div>
    <div class="drop-down-menu">
        <a id="testerNavbarProfileDashboardLink" href="{{ $dashboardUrl }}" class="drop-down-item">
            <i class="fa-regular fa-images"></i>
            <span>{{ lang('Dashboard', 'dashboard') }}</span>
        </a>
        <a id="testerNavbarProfileSettingsLink"
            href="{{ $settingsUrl ?: '#' }}"
            class="drop-down-item {{ $settingsUrl ? '' : 'd-none' }}">
            <i class="fa fa-cog"></i>
            <span>{{ lang('Settings', 'account') }}</span>
        </a>
        <a href="{{ $logoutUrl ?: '#' }}"
            id="testerNavbarProfileLogoutLink"
            data-logout-method="{{ $logoutMethod }}"
            onclick="event.preventDefault(); const method = (this.dataset.logoutMethod || 'POST').toUpperCase(); if (method === 'GET') { window.location.assign(this.getAttribute('href')); return; } document.getElementById('testerNavbarLogoutForm').submit();"
            class="drop-down-item text-danger">
            <i class="fa fa-power-off"></i>
            <span>{{ lang('Logout', 'auth') }}</span>
        </a>
    </div>
</div>
<form id="testerNavbarLogoutForm"
    class="d-inline"
    action="{{ $logoutUrl }}"
    method="{{ $logoutMethod === 'GET' ? 'GET' : 'POST' }}">
    <input type="hidden"
        id="testerNavbarLogoutToken"
        name="_token"
        value="{{ csrf_token() }}"
        {{ $logoutMethod === 'GET' ? 'disabled' : '' }}>
</form>
