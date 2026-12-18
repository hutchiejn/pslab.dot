@extends('layouts.auth')
@section('title', lang('Registration successful', 'auth'))

@section('content')
    @php
        $metaPixelEventKey = data_get($metaPixelCompleteRegistration ?? [], 'event_key', 'registration_' . now()->timestamp);
        $metaPixelPayload  = data_get($metaPixelCompleteRegistration ?? [], 'payload', []);
    @endphp

    <div class="sign-box text-center">
        <div class="success-icon mb-4" aria-hidden="true">
            <svg class="success-check" viewBox="0 0 24 24">
                <path d="M5 13l4 4L19 7"/>
            </svg>
        </div>

        <h4>{{ lang('Registration successful', 'auth') }}</h4>
        <p class="text-muted fw-light mb-4">
            {{ lang('Your account is ready. Head to your dashboard to get started.', 'auth') }}
        </p>

        <a href="{{ route('user.dashboard.index') }}" class="btn btn-primary ldp-btn-gradient btn-md w-100">
            {{ lang('Go to Dashboard', 'dashboard') }}
        </a>
    </div>
@endsection

@push('scripts')
    @if (!empty($metaPixelCompleteRegistration))
        <script>
            (function () {
                if (typeof window.trackMetaPixelEvent !== 'function') return;

                const eventKey = @json($metaPixelEventKey);
                const payload  = @json($metaPixelPayload);

                try {
                    if (sessionStorage.getItem(eventKey)) return;
                    window.trackMetaPixelEvent('CompleteRegistration', payload || {});
                    sessionStorage.setItem(eventKey, 'true');
                } catch {
                    window.trackMetaPixelEvent('CompleteRegistration', payload || {});
                }
            })();
        </script>
    @endif
@endpush
