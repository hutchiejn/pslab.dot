@extends('layouts.front')
@section('title', $script->name)
@section('og_image', $script->getPreviewImageUrl() ?: $script->getThumbnailUrl())

@push('styles_libs')
    <link rel="stylesheet" href="{{ asset('assets/vendor/libs/swiper/swiper-bundle.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/libs/jquery/fancybox/jquery.fancybox.min.css') }}">
@endpush

@section('content')
<section class="section forced-start pt-5 pb-3 script-detail-section">
    <div class="container">
        @php
            $scriptAccessState = $scriptAccessState ?? [
                'state' => 'guest',
                'label' => 'Sign in to continue',
                'description' => 'Log in to connect your plan, TradingView username, and script access.',
                'url' => route('login'),
                'icon' => 'fa-solid fa-right-to-bracket',
                'button_class' => 'btn btn-purple ldp-btn-gradient btn-sm w-100',
                'target' => null,
                'rel' => null,
                'badge_class' => 'badge-soft',
            ];
            $scriptTypeLabel = strtolower($script->getTypeLabel());
            $publicTradingviewButtonType = in_array($scriptTypeLabel, ['strategy', 'indicator'], true) ? ucfirst($scriptTypeLabel) : 'Script';
            $publicTradingviewLabel = "View {$publicTradingviewButtonType} on TradingView";
            $publicTradingviewUrl = $scriptAccessState['additional_urls']['tradingview_script_url'] ?? null;
            $publicChartUrl = $scriptAccessState['additional_urls']['chart_url'] ?? ($script->chart_url ? tradingviewAffiliateUrl($script->chart_url) : null);
        @endphp
        <div class="section-header mb-4">
            {{-- Breadcrumbs --}}
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}">{{ lang('Home') }}</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('scripts.index') }}">{{ lang('Scripts') }}</a></li>
                    @if($script->category && strtolower($script->category->name) !== 'general')
                    <li class="breadcrumb-item"><a href="{{ route('scripts.index', ['category' => $script->category->id]) }}">{{ $script->category->name }}</a></li>
                    @endif
                    <li class="breadcrumb-item active" aria-current="page">{{ $script->name }}</li>
                </ol>
            </nav>

            {{-- Title and Meta --}}
            <div class="row g-3 align-items-center">
                <div class="col-12 col-lg">
                    <h1 class="item-single-title h2 mb-2">{{ $script->name }}</h1>
                    <div class="row row-cols-auto g-2 mb-2">
                        <div class="col">
                            {{-- Market Badge --}}
                            @if($script->market)
                            <span class="badge {{ $script->getMarketBadgeClass() }}">{{ $script->market->name }}</span>
                            @endif
                            
                            {{-- Category Badge --}}
                            @if($script->category && strtolower($script->category->name) !== 'general')
                            <span class="badge bg-secondary">{{ $script->category->name }}</span>
                            @endif
                            
                            {{-- Type Badge --}}
                            <span class="badge {{ $script->getTypeBadgeClass() }}">{{ $script->getTypeLabel() }}</span>
                        </div>
                    </div>

                </div>
                <div class="col-12 col-lg-auto">
                    <div class="row g-3">
                        @if($publicTradingviewUrl)
                        <div class="col-auto">
                            <a href="{{ $publicTradingviewUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-purple ldp-btn-gradient btn-md px-3" aria-label="{{ $publicTradingviewLabel }} {{ $script->name }}">
                                <i class="fas fa-chart-line" aria-hidden="true" style="color: #ffffff !important;"></i>
                                <span class="ms-1">{{ $publicTradingviewLabel }}</span>
                            </a>
                        </div>
                        @endif
                        @if($publicChartUrl)
                        <div class="col-auto">
                            <a href="{{ $publicChartUrl }}" target="_blank" class="btn btn-purple ldp-btn-gradient btn-md px-3" aria-label="{{ lang('view_chart', 'general') }} {{ $script->name }}">
                                <i class="fas fa-chart-line" aria-hidden="true" style="color: #ffffff !important;"></i>
                                <span class="ms-1">{{ lang('view_chart', 'general') }}</span>
                            </a>
                        </div>
                        @endif
                        @auth('admin')
                        <div class="col-auto">
                            <a href="{{ route('admin.scripts.edit', $script->id) }}" class="btn btn-warning btn-md px-3" aria-label="{{ lang('edit', 'general') }} {{ $script->name }}">
                                <i class="fa-solid fa-edit" aria-hidden="true"></i>
                                <span class="ms-1">{{ lang('edit', 'general') }}</span>
                            </a>
                        </div>
                        @endauth
                    </div>
                </div>
            </div>
        </div>

        <div class="section-body">
            <div class="row g-4">
                {{-- Main Content --}}
                <div class="col-12 col-lg-8 col-xl-8 col-xxl-8">
                    {{-- Preview Image --}}
                    <div class="card-v border p-4 mb-4 card-no-hover">
                        <div class="item-single-preview">
                            @if($script->preview_image)
                            <div class="item-single-img">
                                <img src="{{ $script->getPreviewImageUrl() }}" alt="{{ $script->name }} - Preview Image" loading="eager" />
                            </div>
                            @elseif($script->thumbnail)
                            <div class="item-single-img">
                                <img src="{{ $script->getThumbnailUrl() }}" alt="{{ $script->name }} - Thumbnail" loading="eager" />
                            </div>
                            @else
                            {{-- Task 3.5: Fallback placeholder image --}}
                            <div class="item-single-img placeholder">
                                <div class="text-center">
                                    <i class="fa-regular fa-image" aria-hidden="true"></i>
                                    <div class="placeholder-text">{{ lang('No preview image available') }}</div>
                                </div>
                            </div>
                            @endif

                            {{-- Screenshots Gallery --}}
                            @if($script->hasScreenshots())
                            <div class="item-swiper mt-3 mb-4">
                                <div class="swiper-actions">
                                    <button type="button" id="itemSwiperPrev" aria-label="Previous screenshot">
                                        <i class="fa fa-chevron-left" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="swiper">
                                    <div class="swiper-wrapper">
                                        @foreach($script->getScreenshotUrls() as $index => $screenshot)
                                        <div class="swiper-slide">
                                            <a href="{{ $screenshot }}" data-fancybox="itemSlide" aria-label="View screenshot {{ $index + 1 }} in full size">
                                                <img src="{{ $screenshot }}" alt="{{ $script->name }} - Screenshot {{ $index + 1 }}" loading="lazy" />
                                            </a>
                                        </div>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="swiper-actions">
                                    <button type="button" id="itemSwiperNext" aria-label="Next screenshot">
                                        <i class="fa fa-chevron-right" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                            @endif

                            {{-- Status Badge --}}
                            @if($script->isPaid())
                            <div class="item-badge item-badge-sale" role="status" aria-label="Premium script">
                                <i class="fa-solid fa-tag me-1" aria-hidden="true"></i>
                                {{ lang('Premium') }}
                            </div>
                            @else
                            <div class="item-badge item-badge-free" role="status" aria-label="Free script">
                                <i class="fa-regular fa-heart me-1" aria-hidden="true"></i>
                                {{ lang('Free') }}
                            </div>
                            @endif
                        </div>
                    </div>
                    <div class="card-v border p-4 card-no-hover script-tabs-card">
                        {{-- Tab Navigation --}}
                        <ul class="nav nav-tabs nav-tabs-purple mb-4" id="scriptTabs" role="tablist" aria-label="Script information tabs">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="overview-tab" data-bs-toggle="tab" data-bs-target="#overview" type="button" role="tab" aria-controls="overview" aria-selected="true" aria-label="Overview tab">
                                    <i class="fa-solid fa-info-circle me-2" aria-hidden="true"></i>{{ lang('Overview') }}
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="features-tab" data-bs-toggle="tab" data-bs-target="#features" type="button" role="tab" aria-controls="features" aria-selected="false" aria-label="Features tab">
                                    <i class="fa-solid fa-star me-2" aria-hidden="true"></i>{{ lang('Features') }}
                                </button>
                            </li>
                            @if($script->upload_path)
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="performance-tab" data-bs-toggle="tab" data-bs-target="#performance" type="button" role="tab" aria-controls="performance" aria-selected="false" aria-label="Performance tab">
                                    <i class="fa-solid fa-chart-line me-2" aria-hidden="true"></i>{{ lang('Performance') }}
                                </button>
                            </li>
                            @endif
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="settings-tab" data-bs-toggle="tab" data-bs-target="#settings" type="button" role="tab" aria-controls="settings" aria-selected="false" aria-label="Settings tab">
                                    <i class="fa-solid fa-cog me-2" aria-hidden="true"></i>{{ lang('Settings') }}
                                </button>
                            </li>
                        </ul>

                        {{-- Tab Content --}}
                        <div class="tab-content" id="scriptTabsContent">
                            <div class="tab-pane fade show active" id="overview" role="tabpanel" aria-labelledby="overview-tab">
                                {{-- Quick Info Section (Task 6.2) --}}
                                <div class="quick-info-section mb-4">
                                    <h5 class="mb-3">
                                        <i class="fa-solid fa-info-circle text-purple me-2"></i>{{ lang('Quick Info') }}
                                    </h5>
                                    <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
                                        <div class="col">
                                            <div class="quick-info-card">
                                                <i class="fa-solid fa-tag text-purple"></i>
                                                <div class="quick-info-content">
                                                    <div class="quick-info-label">{{ lang('Type') }}</div>
                                                    <div class="quick-info-value">{{ $script->getTypeLabel() }}</div>
                                                </div>
                                            </div>
                                        </div>
                                        @if($script->category && strtolower($script->category->name) !== 'general')
                                        <div class="col">
                                            <div class="quick-info-card">
                                                <i class="fa-solid fa-folder text-purple"></i>
                                                <div class="quick-info-content">
                                                    <div class="quick-info-label">{{ lang('Category') }}</div>
                                                    <div class="quick-info-value">{{ $script->category->name }}</div>
                                                </div>
                                            </div>
                                        </div>
                                        @endif
                                        @if($script->instrument)
                                        <div class="col">
                                            <div class="quick-info-card">
                                                <i class="fa-solid fa-coins text-purple"></i>
                                                <div class="quick-info-content">
                                                    <div class="quick-info-label">{{ lang('Instrument') }}</div>
                                                    <div class="quick-info-value">{{ $script->instrument }}</div>
                                                </div>
                                            </div>
                                        </div>
                                        @endif
                                    </div>
                                </div>

                                {{-- Description (Task 6.1 & 6.3) --}}
                                @if($script->description)
                                <div class="description-section">
                                    <h5 class="mb-3">
                                        <i class="fa-solid fa-file-lines text-purple me-2"></i>{{ lang('Description') }}
                                    </h5>
                                    <div class="item-single-paragraph">
                                        {!! $script->description !!}
                                    </div>
                                </div>
                                @endif

                                {{-- Backtesting Info --}}
                                @if($script->backtesting_info || ($script->win_rate || $script->profit_factor || $script->total_trades))
                                <div class="backtesting-section mt-4">
                                    <div class="performance-metrics">
                                        <div class="performance-section">
                                            <div class="section-head">
                                                <div class="section-icon">
                                                    <i class="fa-solid fa-flask fw-bold"></i>
                                                </div>
                                                <div>
                                                    <p class="section-title">{{ lang('Backtesting Information') }}</p>
                                                    <p class="section-sub">{{ lang('Historical performance metrics') }}</p>
                                                </div>
                                            </div>
                                            
                                            {{-- Display structured metrics if available --}}
                                            @if($script->win_rate || $script->profit_factor || $script->total_trades)
                                            <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3 mt-3">
                                                @if($script->win_rate)
                                                <div class="col">
                                                    <div class="metric-card" data-tone="good">
                                                        <div class="metric-card-content">
                                                            <div class="metric-label">{{ lang('Win Rate') }}</div>
                                                            <div class="d-flex align-items-baseline">
                                                                <span class="metric-value color-good">{{ number_format($script->win_rate, 2) }}</span>
                                                                <span class="metric-unit">%</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                                @endif
                                                
                                                @if($script->profit_factor)
                                                <div class="col">
                                                    <div class="metric-card" data-tone="violet">
                                                        <div class="metric-card-content">
                                                            <div class="metric-label">{{ lang('Profit Factor') }}</div>
                                                            <span class="metric-value color-violet">{{ number_format($script->profit_factor, 3) }}</span>
                                                        </div>
                                                    </div>
                                                </div>
                                                @endif
                                                
                                                @if($script->return_on_initial_capital)
                                                <div class="col">
                                                    <div class="metric-card" data-tone="good">
                                                        <div class="metric-card-content">
                                                            <div class="metric-label">{{ lang('Total Return') }}</div>
                                                            <div class="d-flex align-items-baseline">
                                                                <span class="metric-value color-good">{{ number_format($script->return_on_initial_capital, 2) }}</span>
                                                                <span class="metric-unit">%</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                                @endif
                                                
                                                @if($script->max_equity_dd_pct)
                                                <div class="col">
                                                    <div class="metric-card" data-tone="bad">
                                                        <div class="metric-card-content">
                                                            <div class="metric-label">{{ lang('Max Drawdown') }}</div>
                                                            <div class="d-flex align-items-baseline">
                                                                <span class="metric-value color-bad">{{ number_format($script->max_equity_dd_pct, 2) }}</span>
                                                                <span class="metric-unit">%</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                                @endif
                                                
                                                @if($script->total_trades)
                                                <div class="col">
                                                    <div class="metric-card" data-tone="info">
                                                        <div class="metric-card-content">
                                                            <div class="metric-label">{{ lang('Total Trades') }}</div>
                                                            <span class="metric-value color-info">{{ number_format($script->total_trades) }}</span>
                                                        </div>
                                                    </div>
                                                </div>
                                                @endif
                                                
                                                @if($script->timeframe)
                                                <div class="col">
                                                    <div class="metric-card" data-tone="warn">
                                                        <div class="metric-card-content">
                                                            <div class="metric-label">{{ lang('Timeframe') }}</div>
                                                            <span class="metric-value color-warn">{{ $script->timeframe }}</span>
                                                        </div>
                                                    </div>
                                                </div>
                                                @endif
                                            </div>
                                            @endif
                                            
                                            {{-- Display additional text info if available --}}
                                            @if($script->backtesting_info)
                                            <div class="backtesting-content mt-4 p-3 border rounded" style="background: rgba(139, 92, 246, 0.05); border-color: rgba(139, 92, 246, 0.2) !important;">
                                                {!! nl2br(e($script->backtesting_info ?? '')) !!}
                                            </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                @endif

                                {{-- Dynamic Marketplace Metadata Section --}}
                                @php
                                    $prosCons = $script->getProsCons();
                                    $whoItsFor = $script->getWhoItsFor();
                                    $notFor = $script->getNotFor();
                                    $ctaCopy = $script->getMarketplaceCta();
                                    $warningLevel = $script->getWarningLevel();
                                @endphp

                                @if((count($prosCons['pros']) > 0) || (count($prosCons['cons']) > 0) || (count($whoItsFor) > 0) || (count($notFor) > 0) || $ctaCopy || $script->important_note)
                                <div class="pros-cons-section mt-4">
                                    {{-- Pros & Cons Grid (Dynamically Generated) --}}
                                    @if(count($prosCons['pros']) > 0 || count($prosCons['cons']) > 0)
                                    <div class="row g-4 mb-4">
                                        {{-- Pros --}}
                                        @if(count($prosCons['pros']) > 0)
                                        <div class="col-12 col-md-6">
                                            <div class="pros-card">
                                                <h5 class="mb-3">
                                                    <i class="fa-solid fa-thumbs-up text-success me-2" aria-hidden="true"></i>{{ lang('Pros') }}
                                                </h5>
                                                <ul class="pros-list">
                                                    @foreach($prosCons['pros'] as $pro)
                                                    <li>
                                                        <i class="fa-solid fa-check-circle text-success me-2" aria-hidden="true"></i>
                                                        <span>{{ $pro }}</span>
                                                    </li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        </div>
                                        @endif

                                        {{-- Cons --}}
                                        @if(count($prosCons['cons']) > 0)
                                        <div class="col-12 col-md-6">
                                            <div class="cons-card">
                                                <h5 class="mb-3">
                                                    <i class="fa-solid fa-thumbs-down text-danger me-2" aria-hidden="true"></i>{{ lang('Cons') }}
                                                </h5>
                                                <ul class="cons-list">
                                                    @foreach($prosCons['cons'] as $con)
                                                    <li>
                                                        <i class="fa-solid fa-times-circle text-danger me-2" aria-hidden="true"></i>
                                                        <span>{{ $con }}</span>
                                                    </li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        </div>
                                        @endif
                                    </div>
                                    @endif

                                    {{-- Best for who --}}
                                    @if(count($whoItsFor) > 0)
                                    <div class="who-its-for-section mb-4">
                                        <h5 class="mb-3">
                                            <i class="fa-solid fa-user-check text-primary me-2" aria-hidden="true"></i>{{ lang('Best for who') }}
                                        </h5>
                                        <ul class="who-its-for-list">
                                            @foreach($whoItsFor as $item)
                                            <li>
                                                <i class="fa-solid fa-arrow-right text-primary me-2" aria-hidden="true"></i>
                                                <span>{{ $item }}</span>
                                            </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                    @endif

                                    {{-- Not For (Dynamically Generated) --}}
                                    @if(count($notFor) > 0)
                                    <div class="not-for-section mb-4">
                                        <h5 class="mb-3">
                                            <i class="fa-solid fa-user-xmark text-warning me-2" aria-hidden="true"></i>{{ lang('Not For') }}
                                        </h5>
                                        <ul class="not-for-list">
                                            @foreach($notFor as $item)
                                            <li>
                                                <i class="fa-solid fa-exclamation-triangle text-warning me-2" aria-hidden="true"></i>
                                                <span>{{ $item }}</span>
                                            </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                    @endif

                                    {{-- Marketplace CTA (Dynamically Generated) --}}
                                    @if($ctaCopy)
                                    <div class="marketplace-cta-section mb-4">
                                        <div class="alert alert-{{ $warningLevel === 'high' ? 'danger' : ($warningLevel === 'medium' ? 'warning' : 'info') }} d-flex align-items-start">
                                            <i class="fa-solid fa-{{ $warningLevel === 'high' ? 'exclamation-triangle' : 'info-circle' }} me-3 mt-1" aria-hidden="true"></i>
                                            <div>
                                                <strong>{{ lang('Strategy Profile:') }}</strong>
                                                <p class="mb-0 mt-2">{{ $ctaCopy }}</p>
                                            </div>
                                        </div>
                                    </div>
                                    @endif

                                    {{-- Important Note (Manual Override) --}}
                                    @if($script->important_note)
                                    <div class="important-note-section">
                                        <div class="alert alert-info d-flex align-items-start">
                                            <i class="fa-solid fa-info-circle me-3 mt-1" aria-hidden="true"></i>
                                            <div>
                                                <strong>{{ lang('Important Note:') }}</strong>
                                                <p class="mb-0 mt-2">{{ $script->important_note }}</p>
                                            </div>
                                        </div>
                                    </div>
                                    @endif
                                </div>
                                @endif
                            </div>

                            <div class="tab-pane fade" id="features" role="tabpanel" aria-labelledby="features-tab">
                                @if($script->features && count((array)$script->features) > 0)
                                <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
                                    @php
                                        // Extended icon pool to prevent repetition
                                        $featureIcons = [
                                            'fa-check-circle', 'fa-star', 'fa-bolt', 'fa-shield-alt', 'fa-rocket', 'fa-gem',
                                            'fa-chart-line', 'fa-bullseye', 'fa-trophy', 'fa-fire', 'fa-crown', 'fa-medal',
                                            'fa-lightbulb', 'fa-magic', 'fa-cog', 'fa-sliders', 'fa-gauge-high', 'fa-crosshairs',
                                            'fa-brain', 'fa-atom', 'fa-fingerprint', 'fa-microchip', 'fa-network-wired', 'fa-cube'
                                        ];
                                        $usedIcons = [];
                                        $iconIndex = 0;
                                    @endphp
                                    @foreach((array)$script->features as $feature)
                                    <div class="col">
                                        <div class="feature-card">
                                            <div class="feature-icon">
                                                @php
                                                    // Get next unused icon, or use a unique one if all are used
                                                    if ($iconIndex < count($featureIcons)) {
                                                        $currentIcon = $featureIcons[$iconIndex];
                                                    } else {
                                                        // Fallback to default icon if we run out
                                                        $currentIcon = 'fa-circle-check';
                                                    }
                                                @endphp
                                                <i class="fa-solid {{ $currentIcon }}"></i>
                                            </div>
                                            <div class="feature-text">
                                                @if(is_string($feature))
                                                    {{ $feature }}
                                                @elseif(is_numeric($feature))
                                                    {{ $feature }}
                                                @elseif(is_array($feature))
                                                    {{ implode(', ', array_filter($feature, fn($v) => is_string($v) || is_numeric($v))) }}
                                                @elseif(is_object($feature))
                                                    {{ $feature->title ?? $feature->label ?? $feature->name ?? $feature->value ?? '' }}
                                                @else
                                                    {{-- Skip invalid feature types --}}
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                    @php $iconIndex++; @endphp
                                    @endforeach
                                </div>
                                @else
                                <div class="empty-state">
                                    <i class="fa-regular fa-star"></i>
                                    <p>{{ lang('No features available for this script.') }}</p>
                                </div>
                                @endif
                            </div>
                            <div class="tab-pane fade" id="performance" role="tabpanel" aria-labelledby="performance-tab">
                                @include('scripts.partials.performance-tab')
                            </div>

                            <div class="tab-pane fade" id="settings" role="tabpanel" aria-labelledby="settings-tab">
                                @if($script->settings && isset($script->settings->name) && is_array($script->settings->name) && count($script->settings->name) > 0)
                                    <div class="settings-metrics-wrapper">
                                        @foreach($script->settings->name as $index => $settingName)
                                            @php
                                                $settingValue = $script->settings->value[$index] ?? '';
                                            @endphp
                                            <div class="settings-metric-item">
                                                <div class="metric-content">
                                                    <div class="metric-label">
                                                        <i class="fa-solid fa-cog me-2"></i>
                                                        <span>{{ $settingName }}</span>
                                                    </div>
                                                    <div class="metric-value">
                                                        {{ $settingValue }}
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                <div class="empty-state">
                                    <i class="fa-regular fa-cog"></i>
                                    <p>{{ lang('No settings available for this script.') }}</p>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Sidebar --}}
                <div class="col-12 col-lg-4 col-xl-4 col-xxl-4 sidebar-sticky">
                    <div class="card-v border p-4 mb-4 card-no-hover">
                        <h5 class="mb-3">{{ lang('Script Information') }}</h5>
                        <div class="script-info-list">
                            {{-- Type (Task 10.1 & 10.2) --}}
                            <div class="script-info-item">
                                <div class="script-info-label">
                                    <i class="fa-solid fa-tag text-purple"></i>
                                    <span>{{ lang('Type') }}</span>
                                </div>
                                <div class="script-info-value">
                                    <span class="badge {{ $script->getTypeBadgeClass() }}">{{ $script->getTypeLabel() }}</span>
                                </div>
                            </div>
                            
                            {{-- Category (Task 10.1, 10.2 & 10.4) --}}
                            @if($script->category && strtolower($script->category->name) !== 'general')
                            <div class="script-info-item">
                                <div class="script-info-label">
                                    <i class="fa-solid fa-folder text-purple"></i>
                                    <span>{{ lang('Category') }}</span>
                                </div>
                                <div class="script-info-value">
                                    <a href="{{ $script->category->getLink() }}" class="category-link">{{ $script->category->name }}</a>
                                </div>
                            </div>
                            @endif
                            
                            {{-- Market --}}
                            @if($script->market)
                            <div class="script-info-item">
                                <div class="script-info-label">
                                    <i class="fa-solid fa-chart-line text-purple"></i>
                                    <span>{{ lang('Market') }}</span>
                                </div>
                                <div class="script-info-value">
                                    <span class="badge {{ $script->getMarketBadgeClass() }}">{{ $script->market->name }}</span>
                                </div>
                            </div>
                            @endif
                            
                            {{-- Instrument (Task 10.1 & 10.2) --}}
                            @if($script->instrument)
                            <div class="script-info-item">
                                <div class="script-info-label">
                                    <i class="fa-solid fa-coins text-purple"></i>
                                    <span>{{ lang('Instrument') }}</span>
                                </div>
                                <div class="script-info-value">
                                    {{ $script->instrument }}
                                </div>
                            </div>
                            @endif
                            
                            {{-- Coins (Task 10.1, 10.2 & 10.3) --}}
                            @if($script->coins && count($script->getCoinsList()) > 0)
                            <div class="script-info-item">
                                <div class="script-info-label">
                                    <i class="fa-solid fa-coins text-purple"></i>
                                    <span>{{ lang('Coins') }}</span>
                                </div>
                                <div class="script-info-value">
                                    <div class="coin-badges">
                                        @foreach($script->getCoinsList() as $coin)
                                            <span class="coin-badge">{{ $coin }}</span>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            @endif
                            
                            @if(($availablePlans ?? collect())->isNotEmpty())
                            <div class="script-info-item script-info-item-plans">
                                <div class="script-info-label">
                                    <i class="fa-solid fa-layer-group text-purple"></i>
                                    <span>{{ lang('Available In Plans') }}</span>
                                </div>
                                <div class="script-info-value script-info-value-plans">
                                    <div class="coin-badges">
                                        @foreach($availablePlans as $availablePlan)
                                            <span class="coin-badge">{{ $availablePlan->name }}</span>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            @endif
                        </div>

                        {{-- Action Buttons --}}
                        <div class="script-action-buttons mt-4">
                            @if($publicTradingviewUrl)
                            <a href="{{ $publicTradingviewUrl }}"
                               class="btn btn-purple ldp-btn-gradient btn-sm w-100 script-action-btn"
                               target="_blank"
                               rel="noopener noreferrer">
                                <i class="fa-solid fa-chart-line me-2"></i>{{ $publicTradingviewLabel }}
                            </a>
                            @else
                            {{-- State-aware access button --}}
                            <a href="{{ tradingviewAffiliateUrl($scriptAccessState['url']) }}"
                               class="{{ $scriptAccessState['button_class'] }} script-action-btn"
                               @if(!empty($scriptAccessState['target'])) target="{{ $scriptAccessState['target'] }}" @endif
                               @if(!empty($scriptAccessState['rel'])) rel="{{ $scriptAccessState['rel'] }}" @endif>
                                <i class="{{ $scriptAccessState['icon'] }} me-2"></i>{{ $scriptAccessState['label'] }}
                            </a>
                            @endif

                            {{-- Live Chart Button --}}
                            @if($publicChartUrl)
                            <a href="{{ $publicChartUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-purple btn-sm w-100 script-action-btn {{ $scriptAccessState['state'] === 'open' ? '' : 'mt-2' }}">
                                <i class="fa-solid fa-chart-line me-2"></i>View Live Chart on TradingView
                            </a>
                            @endif
                            <p class="script-access-note mb-0 mt-2">{{ $scriptAccessState['description'] }}</p>
                        </div>
                    </div>

                    <div class="card-v border p-4 card-no-hover">
                        <h5 class="mb-3">
                            <i class="fa-solid fa-share-nodes text-purple me-2"></i>{{ lang('Share') }}
                        </h5>
                        @include('partials.share-buttons', ['link' => $script->getUrl()])
                        
                        {{-- Copy to Clipboard Button (Task 11.3) --}}
                        <div class="mt-3">
                            <button type="button" class="btn btn-outline-purple ldp-btn-gradient btn-sm w-100 copy-link-btn" data-link="{{ url($script->getUrl()) }}">
                                <i class="fa-solid fa-copy me-2"></i>{{ lang('Copy Link') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- Related Scripts --}}
@if($relatedScripts->count() > 0)
<section class="section section-start">
    <div class="container">
        <div class="card-v border p-4 card-no-hover">
            <div class="section-header mb-4">
                <div class="section-title mb-0">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fa-solid fa-layer-group section-title-icon text-purple"></i>
                        <h2 class="section-title-text">{{ lang('Related Scripts') }}</h2>
                    </div>
                    <div class="section-title-divider"></div>
                </div>
            </div>
            <div class="section-body">
                <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3" id="relatedScriptsGrid">
                    @foreach($relatedScripts as $relatedScript)
                    <div class="col">
                        @include('scripts.partials.script-card', ['script' => $relatedScript])
                    </div>
                    @endforeach
                </div>
                
                {{-- View All Scripts Button --}}
                <div class="text-center mt-4">
                    <a href="{{ route('scripts.index') }}" class="btn ldp-btn-gradient btn-lg px-5">
                        {{ lang('View All Scripts') }} <i class="fas fa-arrow-right ms-2"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>
@else
{{-- Empty State (Task 16.6) --}}
<section class="section section-start">
    <div class="container">
        <div class="card-v border p-4 card-no-hover">
            <div class="section-header mb-4">
                <div class="section-title mb-0">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fa-solid fa-layer-group section-title-icon text-purple"></i>
                        <h2 class="section-title-text">{{ lang('Related Scripts') }}</h2>
                    </div>
                    <div class="section-title-divider"></div>
                </div>
            </div>
            <div class="section-body">
                <div class="related-scripts-empty-state">
                    <i class="fa-regular fa-folder-open"></i>
                    <h4>{{ lang('No Related Scripts Found') }}</h4>
                    <p>{{ lang('There are currently no related scripts available for this item.') }}</p>
                </div>
            </div>
        </div>
    </div>
</section>
@endif

{{-- Setup in Minutes Section --}}
@include('scripts.partials.setup-section', ['hideInteractiveElements' => true])

{{-- Strategy CTA Section --}}
@include('scripts.partials.strategy-cta-section')

{{-- FAQ Section --}}
@include('landing.partials.faq')

<div class="copy-toast-container toast-container position-fixed top-0 end-0 p-3" style="z-index: 9999;">
    <div id="copyToast" class="toast align-items-center" role="alert" aria-live="polite" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fa-solid fa-check-circle me-2"></i>{{ lang('Link copied to clipboard!') }}
            </div>
            <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>

{{-- Guest User Modal for Performance Recalculation --}}
@guest
<div class="ldp-modal" id="guestPerformanceModal" role="dialog" aria-labelledby="guestModalTitle" aria-modal="true" style="display: none;">
  <div class="ldp-modal-backdrop"></div>
  <div class="ldp-modal-content ldp-glass" role="document" style="max-width: 500px;">
    <button type="button" class="ldp-modal-close" data-modal-close aria-label="Close modal">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <line x1="18" y1="6" x2="6" y2="18"></line>
        <line x1="6" y1="6" x2="18" y2="18"></line>
      </svg>
    </button>
    
    <div class="ldp-modal-header text-center">
      <div class="mb-3">
        <i class="fas fa-lock fa-3x text-primary"></i>
      </div>
      <h2 id="guestModalTitle" class="h4 fw-semibold mb-3">{{ lang('Unlock Custom Performance Metrics') }}</h2>
      <p class="text-muted mb-3">{{ lang('Sign up or log in to recalculate strategy performance using your own order size, leverage, and custom settings.') }}</p>
    </div>
    
    <div class="ldp-modal-body">
      <div class="d-grid gap-2">
        <a href="{{ route('register') }}" class="btn ldp-btn-gradient btn-lg">
          <i class="fas fa-user-plus me-2"></i>{{ lang('Create Free Account') }}
        </a>
        <a href="{{ route('login') }}" class="btn btn-outline-primary btn-lg">
          <i class="fas fa-sign-in-alt me-2"></i>{{ lang('Log In') }}
        </a>
      </div>
      
      <div class="text-center mt-3">
        <a href="javascript:void(0)" class="text-decoration-underline" data-modal-close style="cursor: pointer;">
          {{ lang('Continue Viewing Default') }}
        </a>
      </div>
      
      <div class="text-center mt-2">
        <small class="text-muted">{{ lang('You can still view the default performance metrics above.') }}</small>
      </div>
    </div>
  </div>
</div>
@endguest

@endsection

@push('scripts_libs')
    <script src="{{ asset('assets/vendor/libs/swiper/swiper-bundle.min.js') }}"></script>
    <script src="{{ asset('assets/vendor/libs/jquery/fancybox/jquery.fancybox.min.js') }}"></script>
    <script src="{{ asset('assets/vendor/libs/chartjs/chart.min.js') }}"></script>
@endpush

@push('scripts')
    {{-- User bundle includes: performance-calculator.js, performance-tables.js, script-view.js --}}
    @vite('resources/js/user.js')
    @php
        $metaPixelViewContentPayload = [
            'content_ids' => [$script->id],
            'content_name' => $script->name,
            'content_type' => 'product',
            'currency' => strtoupper((string) (settings('currency')->code ?? '')),
        ];
    @endphp
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof window.trackMetaPixelEvent !== 'function') {
                return;
            }

            window.trackMetaPixelEvent('ViewContent', @json($metaPixelViewContentPayload));
        });
    </script>
@endpush

