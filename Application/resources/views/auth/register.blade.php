@extends('layouts.auth')
@section('title', lang('Sign Up', 'auth'))
@section('content')
    @php
        $resolvedReturnTo = old('return_to', $returnTo ?? request()->query('return_to'));
    @endphp
    <div class="sign-box auth-entry-card">
        <nav class="auth-entry-switch" aria-label="{{ __('Account access') }}">
            <a href="{{ route('login', $resolvedReturnTo ? ['return_to' => $resolvedReturnTo] : []) }}">{{ lang('Sign In', 'auth') }}</a>
            <span aria-current="page">{{ lang('Sign Up', 'auth') }}</span>
        </nav>
        <div class="auth-entry-heading">
            <h1>{{ lang('Sign Up', 'auth') }}</h1>
            <p>{{ lang('Enter your details to create an account.', 'auth') }}</p>
        </div>
        <form action="{{ route('register') }}" method="POST">
            @csrf
            @if (!empty($resolvedReturnTo))
                <input type="hidden" name="return_to" value="{{ $resolvedReturnTo }}">
            @endif
            <div class="mb-3">
                <label class="form-label" for="register-email">{{ lang('Email address', 'forms') }}</label>
                <input id="register-email" type="email" name="email" class="form-control form-control-md" value="{{ old('email') }}"
                    autocomplete="email" placeholder="{{ lang('Email address', 'forms') }}"
                    @error('email') aria-invalid="true" aria-describedby="register-email-error" @enderror required>
                @error('email') <p id="register-email-error" class="auth-entry-error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="mb-3">
                <label class="form-label" for="register-password">{{ lang('Password', 'forms') }}</label>
                <div class="auth-password-field">
                    <input id="register-password" type="password" name="password" class="form-control form-control-md"
                        autocomplete="new-password" placeholder="{{ lang('Password', 'forms') }}" minlength="8"
                        aria-describedby="register-password-hint @error('password') register-password-error @enderror"
                        @error('password') aria-invalid="true" @enderror required>
                    <button type="button" class="auth-password-toggle" data-auth-password-toggle aria-controls="register-password"
                        aria-label="{{ __('Show password') }}" aria-pressed="false" hidden>
                        <i class="fas fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
                <small id="register-password-hint" class="auth-entry-hint">{{ __('Use at least 8 characters.') }}</small>
                @error('password') <p id="register-password-error" class="auth-entry-error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="mb-3">
                <label class="form-label" for="register-confirmation">{{ lang('Confirm password', 'forms') }}</label>
                <div class="auth-password-field">
                    <input id="register-confirmation" type="password" name="password_confirmation" class="form-control form-control-md"
                        autocomplete="new-password" placeholder="{{ lang('Confirm password', 'forms') }}" minlength="8" required>
                    <button type="button" class="auth-password-toggle" data-auth-password-toggle aria-controls="register-confirmation"
                        aria-label="{{ __('Show confirmation password') }}" aria-pressed="false" hidden>
                        <i class="fas fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
            @if ($settings->general->terms_of_service_link)
                <div class="mb-3">
                    <div class="form-check">
                        <input id="terms" name="terms" class="form-check-input" type="checkbox"
                            {{ old('terms') ? 'checked' : '' }} required>
                        <label class="form-check-label" for="terms">
                            {{ lang('I agree to the', 'auth') }} <a href="{{ $settings->general->terms_of_service_link }}"
                                class="link link-primary" target="_blank">{{ lang('terms of service', 'auth') }}</a>
                        </label>
                    </div>
                </div>
            @endif
            <x-captcha />
            <button class="btn btn-primary ldp-btn-gradient btn-md w-100">{{ lang('Sign Up', 'auth') }}</button>
        </form>
        <x-oauth-buttons />
    </div>
@endsection
