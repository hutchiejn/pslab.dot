@extends('layouts.single')
@section('html_class', 'psl-modal-stable pricing-page psl-automation-home')
@section('title', lang('Pricing', 'pages'))
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/landing/css/home.css') }}?v={{ filemtime(public_path('assets/landing/css/home.css')) }}">
@endpush
@section('content')
    {!! ads_other_pages_top() !!}
    <div class="tl-pricing">
        <div class="pricing-redesign pricing-static-cards">
            <div class="row justify-content-center">
                <div class="col-lg-10 col-xl-9">
                    <div class="legal-page-header mb-5">
                        <h1 class="legal-page-title mb-3">Choose the Right Plan for Your Trading Workflow</h1>
                        <p class="legal-page-subtitle">Access the tools, strategies, and features you need to trade with more structure and confidence. Start with the plan that fits your goals, and upgrade anytime as your trading needs grow.</p>
                    </div>
                </div>
            </div>

            @php
                $dailyPlanBucket = ($dailyPlans ?? collect())->values();
                $monthlyPlanBucket = ($monthlyPlans ?? collect())->values();
                $yearlyPlanBucket = ($yearlyPlans ?? collect())->values();

                $monthlyBucket = $monthlyPlanBucket->concat($dailyPlanBucket)->values();
                $yearlyBucket = $yearlyPlanBucket->values();

                $planGroups = collect([
                    ['key' => 'monthly', 'label' => 'Monthly', 'plans' => $monthlyBucket],
                    ['key' => 'yearly', 'label' => 'Yearly', 'plans' => $yearlyBucket],
                ])->filter(fn ($group) => $group['plans']->isNotEmpty())->values();
            @endphp

            @if ($planGroups->count() > 1)
                <div class="tl-plan-switch-wrap">
                    <div class="plan-switcher pricing-switcher" aria-label="Billing period">
                        @foreach ($planGroups as $group)
                            <button type="button" class="plan-switcher-item {{ $loop->first ? 'active' : '' }}">
                                <span class="pricing-switch-label">{{ $group['label'] }}</span>
                                @if ($group['key'] === 'yearly' && ($planSavings['badge_percentage'] ?? null))
                                    <span class="pricing-switch-save">
                                        Save {{ ($planSavings['badge_is_up_to'] ?? false) ? 'up to ' : '' }}{{ $planSavings['badge_percentage'] }}%
                                    </span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            @include('partials.pricing.plan-cards', ['planGroups' => $planGroups])
        </div>
    </div>

    <section class="tl-section tl-section-soft mt-5" aria-labelledby="pricing-setup-title">
        <div class="container">
            <div class="tl-section-head">
                <span class="tl-badge">Setup in minutes</span>
                <h2 id="pricing-setup-title">From plan to automated execution in four steps.</h2>
                <p>Choose your plan, connect an exchange, configure a bot, and route your TradingView alerts to it.</p>
            </div>

            <div class="tl-steps">
                <article class="tl-step-card">
                    <span class="tl-step-number">1</span>
                    <h3>Pick your plan</h3>
                    <p>Select the bot capacity, margin allowance, sharing, and exchange access that fit your workflow.</p>
                </article>
                <article class="tl-step-card">
                    <span class="tl-step-number">2</span>
                    <h3>Connect an exchange</h3>
                    <p>Add and verify a supported spot or futures account using your exchange API credentials.</p>
                </article>
                <article class="tl-step-card">
                    <span class="tl-step-number">3</span>
                    <h3>Create or copy a bot</h3>
                    <p>Set your symbol, position size, leverage, and risk rules, or copy a Public Bot.</p>
                </article>
                <article class="tl-step-card">
                    <span class="tl-step-number">4</span>
                    <h3>Add TradingView alerts</h3>
                    <p>Connect the secure bot webhook, then monitor executions, positions, SL/TP, and scheduled actions.</p>
                </article>
            </div>
        </div>
    </section>

    {!! ads_other_pages_bottom() !!}
@endsection
