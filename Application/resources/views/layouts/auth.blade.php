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
        $isAuthEntry = request()->routeIs('login', 'register');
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
        <nav class="sign-nav{{ $isAuthEntry ? ' sign-nav-entry' : '' }}" aria-label="{{ __('Account navigation') }}">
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
                        <div class="row row-cols-auto g-2 align-items-center flex-nowrap auth-nav-actions">
                            @if ($isAuthEntry)
                                <div class="col d-none d-md-block">
                                    <a class="auth-nav-home" href="{{ route('home') }}">{{ __('Back to home') }}</a>
                                </div>
                            @endif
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
                                        <a href="{{ $loginLink }}" class="auth-nav-action auth-nav-outline">
                                            {{ lang('Sign In', 'auth') }}
                                        </a>
                                    @elseif(request()->routeIs('login'))
                                        @if ($registrationEnabled)
                                            <a href="{{ $registerLink }}" class="auth-nav-action ldp-btn-gradient">
                                                {{ lang('Sign Up', 'auth') }}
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
        <main class="sign-body my-auto{{ $isAuthEntry ? ' sign-body-entry' : '' }}">
            <div class="container">
                @if ($isAuthEntry)
                    <div class="auth-entry-brand">
                        <img class="logo-dark" src="{{ $darkLogo }}" alt="{{ $siteName }}">
                        <img class="logo-light d-none" src="{{ $lightLogo }}" alt="{{ $siteName }}">
                    </div>
                @endif
                @yield('content')
            </div>
        </main>
        <footer class="sign-footer mt-auto">
            <div class="container">
                <div class="text-center">
                    <p class="text-muted mb-3 mb-md-0">&copy; <span data-year></span>
                        {{ $siteName }} - {{ lang('All rights reserved') }}.</p>
                    @if ($isAuthEntry)
                        <a class="auth-entry-terms" href="{{ data_get($settings ?? null, 'general.terms_of_service_link') ?: route('terms') }}">
                            {{ __('Terms and Conditions') }}
                        </a>
                    @endif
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
        document.querySelectorAll('[data-auth-password-toggle]').forEach(function(button) {
            const input = document.getElementById(button.getAttribute('aria-controls'));
            if (!input || input.type !== 'password') return;
            button.hidden = false;
            button.addEventListener('click', function() {
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                button.setAttribute('aria-pressed', String(show));
                button.querySelector('i').classList.toggle('fa-eye-slash', show);
                button.querySelector('i').classList.toggle('fa-eye', !show);
            });
        });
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
