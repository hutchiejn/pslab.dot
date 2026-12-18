{{-- How It Works Section --}}
@php
    $variant = $variant ?? 'light'; // Default to light variant
    $sectionClass = $variant === 'dark' ? 'how-it-works-dark-section' : 'how-it-works-section';
    $cardClass = $variant === 'dark' ? 'how-it-works-dark-card' : 'how-it-works-card';
    $badgeClass = $variant === 'dark' ? 'dark-step-number-badge' : 'step-number-badge';
    $numberClass = $variant === 'dark' ? 'dark-step-number' : 'step-number';
    $iconClass = $variant === 'dark' ? 'dark-step-icon' : 'step-icon';
    $iconWrapperClass = $variant === 'dark' ? 'dark-icon-circle' : 'icon-wrapper';
    $titleClass = $variant === 'dark' ? 'dark-step-title' : 'step-title';
    $descriptionClass = $variant === 'dark' ? 'dark-step-description' : 'step-description';
    $showHeader = $showHeader ?? ($variant === 'light'); // Show header only for light variant by default
@endphp

<div class="{{ $sectionClass }}">
    <div class="container">
        @if($showHeader)
        <div class="text-center mb-5">
            <h2 class="section-title mb-3">{{ lang('How it works') }}</h2>
            <p class="section-subtitle text-muted">
                {{ lang('It was never so easy to get access to professional, backtested trading strategies:') }}
            </p>
        </div>
        @endif

        <div class="row g-4">
            {{-- Step 1 --}}
            <div class="col-12 col-md-4">
                <div class="{{ $cardClass }} text-center">
                    <div class="{{ $badgeClass }} mb-3">
                        <span class="{{ $numberClass }}">01</span>
                    </div>
                    <div class="{{ $iconClass }} mb-3">
                        <div class="{{ $iconWrapperClass }}">
                            <i class="fa-solid fa-shopping-cart fa-2x"></i>
                        </div>
                    </div>
                    <h4 class="{{ $titleClass }} mb-3">{{ lang('Test it 30 days risk free') }}</h4>
                    <p class="{{ $descriptionClass }}">
                        {{ lang('Subscribe to an indicator/strategy and test it risk-free with 30-day money-back guarantee (cancel anytime)') }}
                    </p>
                </div>
            </div>

            {{-- Step 2 --}}
            <div class="col-12 col-md-4">
                <div class="{{ $cardClass }} text-center">
                    <div class="{{ $badgeClass }} mb-3">
                        <span class="{{ $numberClass }}">02</span>
                    </div>
                    <div class="{{ $iconClass }} mb-3">
                        <div class="{{ $iconWrapperClass }}">
                            <i class="fa-solid fa-chart-line fa-2x"></i>
                        </div>
                    </div>
                    <h4 class="{{ $titleClass }} mb-3">{{ lang('Add it to your chart') }}</h4>
                    <p class="{{ $descriptionClass }}">
                        {{ lang('Go to TradingView') }} 
                        <a href="{{ tradingviewAffiliateUrl('https://www.tradingview.com') }}" target="_blank" rel="noopener" class="text-primary">({{ lang('open an account') }})</a> 
                        {{ lang('and add the strategy/indicator to your chart') }}
                    </p>
                </div>
            </div>

            {{-- Step 3 --}}
            <div class="col-12 col-md-4">
                <div class="{{ $cardClass }} text-center">
                    <div class="{{ $badgeClass }} mb-3">
                        <span class="{{ $numberClass }}">03</span>
                    </div>
                    <div class="{{ $iconClass }} mb-3">
                        <div class="{{ $iconWrapperClass }}">
                            <i class="fa-solid fa-rocket fa-2x"></i>
                        </div>
                    </div>
                    <h4 class="{{ $titleClass }} mb-3">{{ lang('Grow your account!') }}</h4>
                    <p class="{{ $descriptionClass }}">
                        {{ lang('Set up alerts and/or automate your strategy with our own strategy automation service.') }}
                    </p>
                </div>
            </div>
        </div>

        {{-- CTA Button --}}
        <div class="text-center mt-5">
            <a href="{{ route('pricing') }}" class="btn btn-primary ldp-btn-gradient btn-lg px-5">
                <i class="fa-solid fa-rocket me-2"></i>
                {{ lang('Get Started Now') }}
            </a>
        </div>
    </div>
</div>
