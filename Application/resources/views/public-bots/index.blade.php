@extends('layouts.front')

@php
    $siteName = data_get($settings ?? null, 'general.site_name') ?: config('app.name', 'Tradeless');
    $marketplaceSeoDescription = 'Browse automated trading bots for copy trading, compare strategies and connect Marketplace bots through your own exchange account.';
    $marketplaceSeoKeywords = 'trading bots, copy trading bots, automated trading, crypto trading bots, algorithmic trading, ' . $siteName . ' marketplace';
    $marketplaceCanonicalUrl = route('public-bots.index');
    $marketplaceSeoItems = collect($bots->items())
        ->map(function ($bot) {
            $description = trim((string) ($bot->public_short_description ?: ''));

            if ($description === '') {
                $description = \Illuminate\Support\Str::limit(
                    trim(strip_tags((string) ($bot->public_description ?: 'Copy this Marketplace bot with your own exchange account.'))),
                    160
                );
            }

            return [
                'name' => $bot->public_title ?: $bot->name,
                'description' => $description,
                'category' => 'FinanceApplication',
                'url' => route('public-bots.show', $bot->public_slug),
                'screenshot' => $bot->getPreviewImageUrl(),
            ];
        })
        ->values()
        ->all();
@endphp

@section('title', 'Trading Bots Marketplace')
@section('description', $marketplaceSeoDescription)
@section('keywords', $marketplaceSeoKeywords)
@section('canonical', $marketplaceCanonicalUrl)
@section('twitter_card', 'summary_large_image')

@push('head')
    <x-seo.structured-data type="webpage-list" :data="[
        'name' => 'Trading Bots Marketplace',
        'description' => $marketplaceSeoDescription,
        'url' => $marketplaceCanonicalUrl,
        'items' => $marketplaceSeoItems,
    ]" />
    <x-seo.structured-data type="breadcrumb" :data="[
        ['name' => 'Home', 'url' => route('home')],
        ['name' => 'Marketplace', 'url' => $marketplaceCanonicalUrl],
    ]" />
@endpush

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/extra/css/public-bots.css') }}?v={{ filemtime(public_path('assets/extra/css/public-bots.css')) }}">
@endpush

@section('content')
    @php
        $activeSort = request('sort', 'newest');
    @endphp

    {{-- Same page header structure used by /scripts --}}
    <header class="header marketplace-header">
        <div class="wrapper">
            <div class="container">
                <div class="wrapper-content">
                    <div class="wrapper-container">
                        <div class="text-center">
                            <h1 class="title mb-3">Trading Bots Marketplace</h1>
                            <p class="mb-0 text-muted">
                                Browse, compare, and copy Marketplace bots through your own exchange account.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    {{-- Same filter card structure used by /scripts --}}
    <div class="section pt-4 pb-0">
        <div class="container">
            <div class="card-v border p-4 mb-4 card-no-hover">
                <form method="GET" action="{{ route('public-bots.index') }}">
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-md-4">
                            <label class="text-dark form-label">Search</label>
                            <input
                                type="search"
                                name="search"
                                class="form-control"
                                value="{{ request('search') }}"
                                placeholder="Search bots...">
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="text-dark form-label">Sort</label>
                            <select name="sort" class="form-select">
                                <option value="newest" {{ $activeSort === 'newest' ? 'selected' : '' }}>Newest</option>
                                <option value="top_performance" {{ $activeSort === 'top_performance' ? 'selected' : '' }}>Top Performance</option>
                                <option value="most_copied" {{ $activeSort === 'most_copied' ? 'selected' : '' }}>Most Copied</option>
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="text-dark form-label">Exchange</label>
                            <select name="exchange" class="form-select">
                                <option value="">All Exchanges</option>
                                @foreach ($exchanges as $exchange)
                                    <option
                                        value="{{ $exchange->id }}"
                                        {{ (string) request('exchange') === (string) $exchange->id ? 'selected' : '' }}>
                                        {{ $exchange->displayLabel() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="text-dark form-label">Type</label>
                            <select name="bot_type" class="form-select">
                                <option value="">All Types</option>
                                @foreach ($botTypes as $botType)
                                    <option
                                        value="{{ $botType }}"
                                        {{ request('bot_type') === $botType ? 'selected' : '' }}>
                                        {{ ucfirst($botType) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <button type="submit" class="btn btn-primary ldp-btn-gradient w-100">
                                <i class="fas fa-search me-1" aria-hidden="true"></i>
                                Filter
                            </button>
                        </div>
                    </div>

                    {{-- Same quick-filter treatment used by /scripts --}}
                    <div class="mt-3 d-flex flex-wrap gap-2">
                        <a
                            href="{{ route('public-bots.index', array_filter([
                                'search' => request('search'),
                                'sort' => 'top_performance',
                                'exchange' => request('exchange'),
                                'bot_type' => request('bot_type'),
                            ])) }}"
                            class="btn btn-sm ldp-btn-gradient {{ $activeSort === 'top_performance' ? 'btn-primary' : 'btn-outline-primary' }}">
                            <i class="fas fa-chart-line me-1" aria-hidden="true"></i>
                            Top Performance
                        </a>

                        <a
                            href="{{ route('public-bots.index', array_filter([
                                'search' => request('search'),
                                'sort' => 'most_copied',
                                'exchange' => request('exchange'),
                                'bot_type' => request('bot_type'),
                            ])) }}"
                            class="btn btn-sm ldp-btn-gradient {{ $activeSort === 'most_copied' ? 'btn-primary' : 'btn-outline-primary' }}">
                            <i class="fas fa-copy me-1" aria-hidden="true"></i>
                            Most Copied
                        </a>

                        @if (request()->hasAny(['search', 'sort', 'exchange', 'bot_type']))
                            <a
                                href="{{ route('public-bots.index') }}"
                                class="btn btn-sm btn-outline-secondary ldp-btn-gradient ms-auto">
                                <i class="fas fa-times me-1" aria-hidden="true"></i>
                                Clear Filters
                            </a>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Same grid/card system used by /scripts --}}
    <div class="section pt-0 marketplace-index-section">
        <div class="container">
            <div class="section-inner">
                @if ($bots->count() > 0)
                    <div class="section-body">
                        <div class="scripts-grid" id="marketplaceGrid">
                            @foreach ($bots as $bot)
                                @php
                                    $pnl = (float) ($bot->cumulative_pnl ?? 0)
                                        + (float) ($bot->tradingview_imported_pnl ?? 0);
                                    $trades = (int) ($bot->total_trades ?? 0)
                                        + (int) ($bot->tradingview_imported_trades_count ?? 0);
                                    $wins = (int) ($bot->total_wins ?? 0)
                                        + (int) ($bot->tradingview_imported_wins_count ?? 0);
                                    $winRate = $trades > 0 ? round(($wins / $trades) * 100, 1) : 0;
                                    $canViewMetrics = $bot->canShowPublicMetricsTo(request()->user());
                                    $previewUrl = $bot->getPreviewImageUrl();
                                    $cardFeatures = collect($bot->public_features ?? [])
                                        ->map(function ($feature) {
                                            if (is_string($feature) || is_numeric($feature)) {
                                                return trim((string) $feature);
                                            }

                                            if (is_array($feature)) {
                                                return trim(implode(', ', array_filter($feature, 'is_scalar')));
                                            }

                                            if (is_object($feature)) {
                                                return trim((string) ($feature->title
                                                    ?? $feature->label
                                                    ?? $feature->name
                                                    ?? $feature->value
                                                    ?? ''));
                                            }

                                            return '';
                                        })
                                        ->filter()
                                        ->take(3);
                                @endphp

                                <article class="public-bot-script-card marketplace-bot-card">
                                    <div class="marketplace-bot-media">
                                        <a
                                            href="{{ route('public-bots.show', $bot->public_slug) }}"
                                            class="marketplace-bot-media-link"
                                            aria-label="View {{ $bot->public_title ?: $bot->name }}">
                                            @if ($previewUrl)
                                                <img
                                                    src="{{ $previewUrl }}"
                                                    alt="Preview for {{ $bot->public_title ?: $bot->name }}"
                                                    loading="lazy">
                                            @else
                                                <span class="marketplace-bot-media-placeholder">
                                                    <i class="fas fa-robot" aria-hidden="true"></i>
                                                    <span>Strategy preview</span>
                                                </span>
                                            @endif
                                        </a>
                                    </div>

                                    <div class="marketplace-bot-identity">
                                        <div class="marketplace-bot-title-row">
                                            <h3 class="strategy-title">
                                                <a
                                                    href="{{ route('public-bots.show', $bot->public_slug) }}"
                                                    class="strategy-title-link">
                                                    {{ $bot->public_title ?: $bot->name }}
                                                </a>
                                            </h3>
                                            <span
                                                class="marketplace-bot-title-mark"
                                                aria-label="Marketplace listed"
                                                title="Marketplace listed">
                                                <i class="fas fa-check" aria-hidden="true"></i>
                                            </span>
                                        </div>
                                        @unless ($bot->isActive())
                                            <span class="badge bg-secondary mb-2">Not running · Copy unavailable</span>
                                        @endunless
                                        <p>
                                            {{ \Illuminate\Support\Str::limit(
                                                trim((string) ($bot->public_short_description
                                                    ?: strip_tags((string) ($bot->public_description ?: 'Copy this Marketplace bot with your own exchange account.')))),
                                                120
                                            ) }}
                                        </p>
                                    </div>

                                    @if ($cardFeatures->isNotEmpty())
                                        <ul class="marketplace-bot-features" aria-label="Strategy features">
                                            @foreach ($cardFeatures as $feature)
                                                <li>
                                                    <span class="marketplace-bot-feature-mark" aria-hidden="true">
                                                        <i class="fas fa-check"></i>
                                                    </span>
                                                    <span>{{ \Illuminate\Support\Str::limit($feature, 72) }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif

                                    <section class="marketplace-bot-performance" aria-label="Strategy performance">
                                        @if ($canViewMetrics)
                                            <div class="marketplace-bot-primary-metric">
                                                <span>All-time PnL</span>
                                                <div class="{{ $pnl < 0 ? 'is-negative' : 'is-positive' }}">
                                                    <strong>{{ $pnl > 0 ? '+' : '' }}{{ number_format($pnl, 2) }}</strong>
                                                    <small>USDT</small>
                                                </div>
                                            </div>

                                            <dl class="marketplace-bot-metrics">
                                                <div class="is-win-rate">
                                                    <dt>
                                                        <span>Win rate</span>
                                                        <i class="fas fa-percentage" aria-hidden="true"></i>
                                                    </dt>
                                                    <dd>{{ $winRate }}%</dd>
                                                </div>
                                                <div class="is-trades">
                                                    <dt>
                                                        <span>Trades</span>
                                                        <i class="fas fa-exchange-alt" aria-hidden="true"></i>
                                                    </dt>
                                                    <dd>{{ $trades }}</dd>
                                                </div>
                                                <div class="is-copiers">
                                                    <dt>
                                                        <span>Copiers</span>
                                                        <i class="fas fa-users" aria-hidden="true"></i>
                                                    </dt>
                                                    <dd>{{ (int) $bot->marketplace_copiers_count }}</dd>
                                                </div>
                                            </dl>
                                        @else
                                            <div class="marketplace-bot-locked">
                                                <span class="marketplace-bot-lock-icon" aria-hidden="true">
                                                    <i class="fas fa-lock"></i>
                                                </span>
                                                <div class="is-copiers">
                                                    <strong>Performance locked</strong>
                                                    <span>Sign in to view metrics and compare this strategy.</span>
                                                </div>
                                                <a href="{{ route('login') }}">Sign in</a>
                                            </div>

                                            <dl class="marketplace-bot-metrics is-locked">
                                                <div>
                                                    <dt>
                                                        <span>Copiers</span>
                                                        <i class="fas fa-users" aria-hidden="true"></i>
                                                    </dt>
                                                    <dd>{{ (int) $bot->marketplace_copiers_count }}</dd>
                                                </div>
                                            </dl>
                                        @endif
                                    </section>

                                    <footer class="marketplace-bot-card-footer">
                                        <a href="{{ route('public-bots.show', $bot->public_slug) }}" class="btn btn-primary marketplace-bot-cta w-100">
                                            View strategy <i class="fas fa-arrow-right" aria-hidden="true"></i>
                                        </a>
                                    </footer>
                                </article>
                            @endforeach
                        </div>

                        @if ($bots->hasPages())
                            <div class="d-flex justify-content-center mt-5">
                                {{ $bots->appends(request()->query())->links() }}
                            </div>
                        @endif
                    </div>
                @else
                    <div class="section-body">
                        <div class="card-v border p-5 text-center card-no-hover">
                            <i class="fas fa-robot fa-3x text-muted mb-3" aria-hidden="true"></i>
                            <h4>No Marketplace bots found</h4>
                            <p class="text-muted">
                                Try adjusting your filters or check back after more bots are listed.
                            </p>
                            <a
                                href="{{ route('public-bots.index') }}"
                                class="btn btn-primary ldp-btn-gradient mt-3">
                                View All Marketplace Bots
                            </a>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
