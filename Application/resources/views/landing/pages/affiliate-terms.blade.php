@extends('layouts.single')
@section('html_class', 'psl-automation-home psl-affiliates-page')
@section('title', 'Affiliate Program Terms')
@section('default_theme', 'light')
@section('canonical', route('affiliates.terms'))
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/landing/css/home.css') }}?v={{ filemtime(public_path('assets/landing/css/home.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/landing/css/affiliate-program.css') }}?v={{ filemtime(public_path('assets/landing/css/affiliate-program.css')) }}">
@endpush
@section('content')
    @php
        $siteName = data_get($settings ?? null, 'general.site_name', 'Tradeless');
        $rate = rtrim(rtrim(number_format($affiliateProgram['default_commission_percentage'], 2, '.', ''), '0'), '.');
        $recurring = $affiliateProgram['commission_duration_model'] === \App\Services\AffiliateSettingsService::COMMISSION_MODEL_RECURRING;
        $earningWindow = match ($affiliateProgram['commission_duration_model']) {
            \App\Services\AffiliateSettingsService::COMMISSION_MODEL_FIRST_WEEK => 'Qualifying payments within one week of the referred customer’s first paid transaction.',
            \App\Services\AffiliateSettingsService::COMMISSION_MODEL_FIRST_MONTH => 'The referred customer’s first qualifying paid transaction only.',
            \App\Services\AffiliateSettingsService::COMMISSION_MODEL_FIRST_THREE_MONTHS => 'Qualifying payments within three months of the referred customer’s first paid transaction.',
            \App\Services\AffiliateSettingsService::COMMISSION_MODEL_FIRST_YEAR => 'Qualifying payments within one year of the referred customer’s first paid transaction.',
            default => 'Qualifying subscription payments for as long as your referred customer keeps making them. There is no fixed earning window.',
        };
        $registrationEnabled = (bool) data_get($settings ?? null, 'actions.registration_status', false);
        $joinUrl = auth()->check() ? route('user.settings.affiliate') : ($registrationEnabled ? route('register') : route('login'));
        $joinLabel = auth()->check() ? 'Go to Affiliate Center' : ($registrationEnabled ? 'Become an Affiliate' : 'Sign In to Get Started');
        $methodNames = collect($payoutMethodLabels)->only($affiliateProgram['allowed_payout_methods'])->values();
    @endphp
    <main id="main-content" class="tl-home" data-affiliate-landing>
        <header class="legal-page-header"><span class="af-program-label">{{ $siteName }} Affiliate Program</span><h1 class="legal-page-title">Affiliate Program Terms & Conditions</h1><p class="legal-page-subtitle">The current commission, attribution, payout and responsible-promotion conditions.</p></header>
        <section class="tl-section af-terms-summary"><h2>Current program settings</h2><p>{{ $rate }}% public default commission. {{ $earningWindow }} Individual assigned rates may differ.</p><p>Referral cookie: {{ $affiliateProgram['referral_cookie_duration_days'] }} days. Minimum payout request: {{ priceCode($affiliateProgram['minimum_payout_request_amount']) }}. Requests are manually reviewed; there is no fixed automatic payout date.</p></section>
        @include('landing.partials.affiliate-conditions')
        <p class="tl-disclaimer">Trading involves risk. Commission eligibility is separate from trading performance. These program conditions apply alongside the <a href="{{ route('terms') }}">Terms of Service</a> and <a href="{{ route('privacy') }}">Privacy Policy</a>.</p>
        <a class="tl-button ldp-btn-outline" href="{{ route('affiliates') }}">Back to Affiliate Program</a>
    </main>
@endsection
