@php

    $workspaceNavbar = $navigationContext === 'workspace';
    $sharedSettings = $settings ?? null;
    $navbarMenuLinks = $navbarMenuLinks ?? collect();
    $marketplaceAvailable = (bool) ($marketplaceAvailable ?? false);
    $siteName = data_get($sharedSettings, 'general.site_name', config('app.name', 'Tradeless'));
    $registrationEnabled = (bool) data_get($sharedSettings, 'actions.registration_status', false);
    $toolOnlyNavbar = !$workspaceNavbar && !empty($toolOnlyNavbar);
    $affiliateNavbar = !$workspaceNavbar && !$toolOnlyNavbar && request()->routeIs('affiliates', 'affiliates.terms');
    $modernNavigation = !$toolOnlyNavbar && !$affiliateNavbar;
    $logoUrl = $toolOnlyNavbar ? ($mainHomeUrl ?? route('home')) : route('home');
    $homeUrl = $mainHomeUrl ?? route('home');
    $loginUrl = $toolOnlyNavbar ? ($mainLoginUrl ?? route('login')) : route('login');
    $registerUrl = $toolOnlyNavbar ? ($mainRegisterUrl ?? route('register')) : route('register');
    $toolOnlyAuthenticatedIdentity = $toolOnlyNavbar
        ? ($authenticatedIdentity ?? app(\App\Services\ToolAuthenticationService::class)->authenticatedIdentity())
        : null;
@endphp
<div class="nav-bar {{ $workspaceNavbar ? 'is-fixed' : 'public-site-navbar' }} {{ !$workspaceNavbar && !empty($navbarScrolling) ? 'scrolling' : '' }} {{ $affiliateNavbar ? 'affiliate-navbar' : '' }}" @if ($modernNavigation) data-nav-design="026c" data-nav-mobile="026d" @endif data-shared-navigation="{{ $workspaceNavbar ? 'workspace' : ($toolOnlyNavbar ? 'tester' : 'public') }}">
    <div class="container">
        <div class="nav-bar-container">
            <a href="{{ $logoUrl }}" class="logo" aria-label="{{ $siteName }} home">
                @include('includes.brand')
            </a>
            <div class="nav-bar-menu" id="navbarMenu">
                <div class="overlay"></div>
                <div class="nav-bar-links" @if ($modernNavigation) id="navbar-drawer-panel" @endif>
                    <div class="nav-bar-menu-header">
                        @if ($modernNavigation)
                            <span class="nav-mobile-heading">{{ $siteName }}<small>{{ lang('Navigation') }}</small></span>
                        @endif
                        <button class="nav-bar-menu-close ms-auto"
                                type="button"
                                aria-label="Close navigation menu">
                            <i class="fa fa-times"></i>
                        </button>
                    </div>
                    <nav class="nav-bar-primary" aria-label="Primary navigation">
                    @if ($toolOnlyNavbar)
                        <a href="{{ $homeUrl }}" class="link">
                            <div class="link-title">
                                <span>{{ lang('Back to Homepage') }}</span>
                            </div>
                        </a>
                    @elseif($affiliateNavbar)
                        @foreach(['how-it-works' => 'How It Works', 'commission' => 'Commission', 'benefits' => 'Benefits', 'affiliate-faq' => 'FAQ'] as $anchor => $label)
                            <a href="{{ route('affiliates') }}#{{ $anchor }}" class="link"><div class="link-title"><span>{{ $label }}</span></div></a>
                        @endforeach
                    @else
                        @include('includes.navigation.primary', [
                            'includePublicExtras' => true,
                        ])
                    @endif
                    </nav>
                    @if ($modernNavigation && auth()->check())
                        <div class="nav-mobile-account" data-nav-account-slot></div>
                    @endif
                    <div class="nav-bar-utilities" aria-label="Display and language preferences">
                        @if ($modernNavigation)<div class="nav-mobile-section-label">{{ lang('Preferences') }}</div>@endif
                        @unless ($toolOnlyNavbar)
                            @include('global.language-menu')
                        @endunless
                        <div class="nav-bar-theme">
                            @include('includes.theme-toggle')
                        </div>
                    </div>
                    @unless ($workspaceNavbar)
                    <div class="nav-bar-auth">
                    @if ($toolOnlyNavbar)
                        <a href="{{ $loginUrl }}"
                            class="link-btn {{ empty($toolOnlyAuthenticatedIdentity) ? '' : 'd-none' }}"
                            id="testerNavbarLoginLink">
                            <span class="btn ldp-btn-outline btn-md ldp-signin-btn">{{ lang('Sign In', 'auth') }}</span>
                        </a>
                        @if ($registrationEnabled)
                            <a href="{{ $registerUrl }}"
                                class="link-btn {{ empty($toolOnlyAuthenticatedIdentity) ? '' : 'd-none' }}"
                                id="testerNavbarRegisterLink">
                                <span class="btn ldp-btn-gradient btn-md">{{ lang('Sign Up', 'auth') }}</span>
                            </a>
                        @endif
                    @else
                        @guest
                            @if($affiliateNavbar)
                                <a href="{{ $loginUrl }}" class="btn ldp-btn-outline btn-md ldp-signin-btn affiliate-nav-login">Login</a>
                                @if($registrationEnabled)<a href="{{ $registerUrl }}" class="btn ldp-btn-gradient btn-md affiliate-nav-cta">Become an Affiliate <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>@endif
                            @else
                            <a href="{{ $loginUrl }}" class="link-btn">
                                <span class="btn ldp-btn-outline btn-md ldp-signin-btn">{{ lang('Sign In', 'auth') }}</span>
                            </a>
                            @if ($registrationEnabled)
                                <a href="{{ $registerUrl }}" class="link-btn">
                                    <span class="btn ldp-btn-gradient btn-md">{{ lang('Sign Up', 'auth') }}</span>
                                </a>
                            @endif
                            @endif
                        @endguest
                        @if(auth()->check() && $affiliateNavbar)
                            <a href="{{ route('user.settings.affiliate') }}" class="btn ldp-btn-gradient btn-md affiliate-nav-cta">Affiliate Center <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                        @endif
                    @endif
                    </div>
                    @endunless
                </div>
            </div>
            <div class="nav-bar-actions">
                @if ($toolOnlyNavbar)
                    <span id="testerSignedInBadge"
                        class="btn ldp-btn-outline btn-md d-none"
                        aria-live="polite">
                        {{ lang('Signed In', 'auth') }}
                    </span>
                    @include('includes.tradingview-tester-user-menu', [
                        'authenticatedIdentity' => $toolOnlyAuthenticatedIdentity,
                    ])
                @else
                    @auth
                        @include('global.user-menu')
                    @endauth
                @endif
                <button class="nav-bar-menu-btn"
                        type="button"
                        aria-label="Toggle navigation menu"
                        aria-expanded="false"
                        aria-controls="navbarMenu">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <rect x="3" y="6" width="18" height="2" rx="1" fill="currentColor"/>
                        <rect x="3" y="11" width="18" height="2" rx="1" fill="currentColor"/>
                        <rect x="3" y="16" width="18" height="2" rx="1" fill="currentColor"/>
                    </svg>
                </button>
            </div>
        </div>
    </div>
</div>
