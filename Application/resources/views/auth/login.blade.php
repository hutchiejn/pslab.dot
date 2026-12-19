@extends('layouts.auth')
@section('title', lang('Sign In', 'auth'))
@section('content')
    @php
        $resolvedReturnTo = old('return_to', $returnTo ?? request()->query('return_to'));
    @endphp
    <div class="sign-box auth-entry-card">
        @if (data_get($settings ?? null, 'actions.registration_status', true))
            <nav class="auth-entry-switch" aria-label="{{ __('Account access') }}">
                <span aria-current="page">{{ lang('Sign In', 'auth') }}</span>
                <a href="{{ route('register', $resolvedReturnTo ? ['return_to' => $resolvedReturnTo] : []) }}">{{ lang('Sign Up', 'auth') }}</a>
            </nav>
        @endif
        <div class="auth-entry-heading">
            <h1>{{ lang('Sign In', 'auth') }}</h1>
            <p>{{ lang('Sign in to your account to continue', 'auth') }}</p>
        </div>
        <form action="{{ route('login') }}" method="POST">
            @csrf
            @if (!empty($resolvedReturnTo))
                <input type="hidden" name="return_to" value="{{ $resolvedReturnTo }}">
            @endif
            <div class="mb-3">
                <label class="form-label" for="login-email">{{ lang('Email address', 'forms') }}</label>
                <input id="login-email" type="email" name="email" class="form-control form-control-md"
                    autocomplete="email" placeholder="{{ lang('Email address', 'forms') }}" value="{{ old('email') }}"
                    @error('email') aria-invalid="true" aria-describedby="login-email-error" @enderror required />
                @error('email') <p id="login-email-error" class="auth-entry-error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="mb-3">
                <div class="row row-cols-auto justify-content-between flex-nowrap g-2">
                    <div class="col">
                        <label class="form-label" for="login-password">{{ lang('Password', 'forms') }}</label>
                    </div>
                    <div class="col">
                        <a href="{{ route('password.request') }}" class="link link-primary">
                            {{ lang('Forgot Your Password?', 'auth') }}
                        </a>
                    </div>
                </div>
                <div class="auth-password-field">
                    <input id="login-password" type="password" name="password" class="form-control form-control-md"
                        autocomplete="current-password" placeholder="{{ lang('Password', 'forms') }}"
                        @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror required />
                    <button type="button" class="auth-password-toggle" data-auth-password-toggle aria-controls="login-password"
                        aria-label="{{ __('Show password') }}" aria-pressed="false" hidden>
                        <i class="fas fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
                @error('password') <p id="login-password-error" class="auth-entry-error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="mb-3">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember"
                        {{ old('remember') ? 'checked' : '' }}>
                    <label class="form-check-label" for="remember">{{ lang('Remember Me', 'auth') }}</label>
                </div>
            </div>
            {{-- Temporarily disabled while the CAPTCHA site key is updated for the new domain. --}}
            <x-captcha />
            <button class="btn btn-primary ldp-btn-gradient btn-md w-100">{{ lang('Sign In', 'auth') }}</button>
        </form>
        <x-oauth-buttons />
    </div>
@endsection
