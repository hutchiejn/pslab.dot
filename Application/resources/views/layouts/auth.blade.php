<!DOCTYPE html>
<html lang="{{ getLang() }}" class="psl-modal-stable psl-public-modal-theme">

<head>
    @include('global.head')
    @push('styles')
        @vite('resources/css/auth.css')
    @endpush
    @include('global.styles')
    {!! head_code() !!}
</head>

<body class="{{ request()->routeIs('login', 'register', 'register.success') ? 'auth-entry-page' : '' }}">
    @php
        $authReturnTo = old('return_to', $returnTo ?? request()->query('return_to'));
        $loginLink = route('login') . ($authReturnTo ? '?return_to=' . urlencode($authReturnTo) : '');
        $registerLink = route('register') . ($authReturnTo ? '?return_to=' . urlencode($authReturnTo) : '');
        $siteName = data_get($settings ?? null, 'general.site_name', config('app.name', 'Tradeless'));
        $darkLogo = asset(data_get($settings ?? null, 'media.dark_logo', 'images/logo-dark.png'));
        $lightLogo = asset(data_get($settings ?? null, 'media.light_logo', 'images/logo-light.png'));
        $languageMenuEnabled = (bool) data_get($settings ?? null, 'actions.language_menu_status', false)
            && count($languages ?? []) > 1;
        $registrationEnabled = (bool) data_get($settings ?? null, 'actions.registration_status', true);
    @endphp
    <div class="sign">
        <nav class="sign-nav">
            <div class="container h-100">
                <div class="row row-cols-auto justify-content-between align-items-center flex-nowrap h-100">
                    <div class="col sign-nav-brand">
                        <a class="logo" href="{{ route('home') }}">
                            <img class="logo-dark" src="{{ $darkLogo }}"
                                alt="{{ $siteName }}" />
                            <img class="logo-light d-none" src="{{ $lightLogo }}"
                                alt="{{ $siteName }}" />
                        </a>
                    </div>
                    <div class="col">
                        <div class="row row-cols-auto g-2 align-items-center flex-nowrap">
                            <div class="col">
                                @include('includes.theme-toggle')
                            </div>
                            @if ($languageMenuEnabled)
                                <div class="col">
                                    <div class="auth-dropdown lang me-2" data-dropdown>
                                        <div class="auth-dropdown-btn">
                                            <img src="{{ getLangFlag() }}" alt="{{ getLangName() }}" />
                                            <span>{{ getLangName() }}</span>
                                            <i class="fa fa-chevron-down fa-sm"></i>
                                        </div>
                                        <div class="auth-dropdown-menu">
                                            @foreach ($languages as $language)
                                                <a href="{{ langURL($language->code) }}"
                                                    class="auth-dropdown-item {{ getLang() == $language->code ? 'active' : '' }}">
                                                    <img src="{{ asset($language->flag) }}"
                                                        alt="{{ $language->name }}" />
                                                    <span>{{ $language->name }}</span>
                                                </a>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            @endif
                            <div class="col">
                                @auth
                                    <form class="d-inline" action="{{ route('logout') }}" method="POST">
                                        @csrf
                                        <button class="sign-btn"><i class="fas fa-sign-out-alt"></i><span
                                                class="ms-2 d-none d-sm-inline-block">{{ lang('Logout', 'auth') }}</span></button>
                                    </form>
                                @else
                                    @if (request()->routeIs('register'))
                                        <a href="{{ $loginLink }}" class="btn btn-outline-primary ldp-btn-gradient">
                                            <i class="fa fa-sign-in"></i>
                                            <span
                                                class="ms-1 d-none d-sm-inline-block">{{ lang('Sign In', 'auth') }}</span>
                                        </a>
                                    @elseif(request()->routeIs('login'))
                                        @if ($registrationEnabled)
                                            <a href="{{ $registerLink }}" class="btn btn-outline-primary ldp-btn-gradient">
                                                <i class="fas fa-user-plus"></i>
                                                <span
                                                    class="ms-1 d-none d-sm-inline-block">{{ lang('Sign Up', 'auth') }}</span>
                                            </a>
                                        @endif
                                    @else
                                        <a href="{{ $loginLink }}" class="btn btn-outline-primary ldp-btn-gradient">
                                            <i class="fa fa-sign-in"></i>
                                            <span
                                                class="ms-1 d-none d-sm-inline-block">{{ lang('Sign In', 'auth') }}</span>
                                        </a>
                                    @endif
                                @endauth
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </nav>
        <div class="sign-body my-auto">
            <div class="container">
                @if (request()->routeIs('login', 'register'))
                    <div class="auth-entry-layout">
                        <aside class="auth-entry-story" aria-label="{{ __('Platform highlights') }}">
                            <span class="auth-entry-eyebrow"><i class="fas fa-bolt" aria-hidden="true"></i> {{ $siteName }}</span>
                            <h2>{{ __('Automate your strategy.') }} <span>{{ __('Stay in control.') }}</span></h2>
                            <p>{{ __('Connect your exchange, set your own bot rules, and manage your trading workflow in one place.') }}</p>
                            <ul class="auth-entry-highlights">
                                <li><span class="auth-entry-icon"><i class="fas fa-chart-line" aria-hidden="true"></i></span><div><strong>{{ __('Connect your signals') }}</strong><small>{{ __('Turn TradingView alerts into bot actions.') }}</small></div></li>
                                <li><span class="auth-entry-icon"><i class="fas fa-sliders-h" aria-hidden="true"></i></span><div><strong>{{ __('Define your rules') }}</strong><small>{{ __('Set position size and risk controls.') }}</small></div></li>
                                <li><span class="auth-entry-icon"><i class="fas fa-shield-alt" aria-hidden="true"></i></span><div><strong>{{ __('Your exchange account') }}</strong><small>{{ __('Your credentials and capital stay under your control.') }}</small></div></li>
                            </ul>
                        </aside>
                        @yield('content')
                    </div>
                @else
                    @yield('content')
                @endif
            </div>
        </div>
        <footer class="sign-footer mt-auto">
            <div class="container">
                <div class="text-center">
                    <p class="text-muted mb-3 mb-md-0">&copy; <span data-year></span>
                        {{ $siteName }} - {{ lang('All rights reserved') }}.</p>
                </div>
            </div>
        </footer>
    </div>
    @push('scripts')
        {{-- Auth bundle includes: auth/app.js --}}
        @vite('resources/js/auth.js')
    @endpush
    @include('configurations.config')
    @include('configurations.widgets')
    @include('global.scripts')
    <script>
        window.addEventListener('pageshow', function(event) {
            if (event.persisted) {
                window.location.reload();
            }
        });
    </script>
    @if ($errors->any())
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                @foreach ($errors->all() as $error)
                    toastr.error('{{ $error }}')
                @endforeach
            });
        </script>
    @elseif(session('status'))
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                toastr.success('{{ session('status') }}')
            });
        </script>
    @elseif(session('resent'))
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                toastr.success('{{ lang('Link has been resend Successfully', 'auth') }}')
            });
        </script>
    @endif
</body>

</html>
