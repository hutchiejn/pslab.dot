@extends('layouts.front')
@section('title', $tool['name'].' | Free Crypto Tools')
@section('description', $tool['description'])
@section('canonical', route('tools.crypto', $slug))
@push('head')
<x-seo.structured-data type="software" :data="['name' => $tool['name'], 'description' => $tool['description'], 'url' => route('tools.crypto', $slug)]" />
<x-seo.structured-data type="breadcrumb" :data="[['name' => 'Home', 'url' => route('home')], ['name' => 'Tools', 'url' => route('tools')], ['name' => $tool['name'], 'url' => route('tools.crypto', $slug)]]" />
@endpush
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/landing/css/crypto-tools.css') }}">
@endpush
@push('scripts')
<script type="module" src="{{ asset('assets/extra/js/crypto-tools.js') }}?v=pass016"></script>
@endpush
@section('content')
<main id="main-content" class="ct-page ct-detail container py-5" data-crypto-tool="{{ $slug }}" data-analytics-url="{{ route('tools.analytics', [], false) }}" data-analytics-token="{{ csrf_token() }}">
    @include('tools.partials.breadcrumb', ['current' => $tool['name']])
    <header class="ct-hero ct-detail-hero">
        <span class="ct-eyebrow">{{ $tool['group'] }}</span>
        <h1>{{ $tool['name'] }}</h1>
        <p>{{ $tool['description'] }}</p>
        <a class="ct-back-link" href="{{ route('tools') }}">← All tools</a>
    </header>
    <div class="ct-workspace">
        <form class="ct-panel" id="crypto-form">
            <div class="ct-panel-head">
                <span class="ct-step" aria-hidden="true">01</span>
                <div><h2>{{ str_ends_with($slug, 'tracker') ? 'Data settings' : 'Your inputs' }}</h2>
                <p>{{ $slug === 'market-sentiment-tracker' ? 'Select a reading window.' : 'Enter values to explore a scenario.' }}</p></div>
            </div>
            <div class="ct-fields">
                @foreach (($tool['field_groups'] ?? ['' => array_keys($tool['fields'])]) as $legend => $keys)
                    @if ($legend)
                        <fieldset class="ct-input-group"><legend>{{ $legend }}</legend><div class="ct-fields">
                    @endif
                    @include('tools.partials.fields', ['fields' => \Illuminate\Support\Arr::only($tool['fields'], $keys)])
                    @if ($legend)
                        </div></fieldset>
                    @endif
                @endforeach
            </div>
            @if ($slug === 'crypto-converter')
                <button class="btn btn-link" type="button" id="ct-swap">Swap currencies ⇄</button>
            @endif
            <div class="ct-actions">
                <button class="btn btn-primary" type="submit">{{ $slug === 'market-sentiment-tracker' ? 'Load readings' : ($slug === 'strategy-backtester' ? 'Run backtest' : 'Calculate') }}</button>
                @if ($slug === 'crypto-converter' || $slug === 'bitcoin-halving-tracker')
                    <button class="btn btn-outline-secondary" id="ct-fetch" type="button">{{ $slug === 'crypto-converter' ? 'Fetch reference rate' : 'Fetch latest height' }}</button>
                @endif
                <button class="btn btn-link ct-reset" type="reset">Reset</button>
            </div>
            <p id="ct-status" role="status" class="ct-status"></p>
            <noscript>Enable JavaScript to use this tool.</noscript>
        </form>
        <section class="ct-panel ct-result" aria-labelledby="ct-result-heading">
            <div class="ct-panel-head">
                <span class="ct-step" aria-hidden="true">02</span>
                <div><h2 id="ct-result-heading">Results</h2><p>Review the output and supporting metrics.</p></div>
            </div>
            <div id="ct-results" aria-live="polite">Waiting for inputs…</div>
            <div id="ct-visuals"></div>
            <p id="ct-freshness" class="ct-scale"></p>
            @if ($slug === 'market-sentiment-tracker')
                <a href="https://alternative.me/crypto/fear-and-greed-index/">Data from Alternative.me’s Crypto Fear &amp; Greed Index</a>
            @elseif ($slug === 'bitcoin-halving-tracker')
                <a href="https://mempool.space/">Block height from mempool.space</a>
            @elseif ($slug === 'crypto-converter')
                <a href="https://www.coinbase.com/converter">Reference rates from Coinbase</a>
            @endif
        </section>
    </div>
    <section class="ct-notes ct-help-layout">
        <div class="ct-help-panel">
        <details open><summary><h2>How it works</h2></summary><p>{{ $tool['method'] }}</p>
        @if ($slug === 'liquidation-calculator')
            <p><a href="https://www.bybit.com/en/help-center/article/Liquidation-Price-USDT-Contract">See how Bybit calculates liquidation for USDT contracts</a>.</p>
        @elseif ($slug === 'bitcoin-halving-tracker')
            <p><a href="https://developer.bitcoin.org/devguide/block_chain.html">Read about Bitcoin block rewards and consensus rules</a>.</p>
        @endif
        @if ($slug === 'exchange-comparison-tool')
            <div class="ct-scroll" tabindex="0" role="region" aria-label="Exchange features"><table class="table"><caption>Exchange features and fee schedules</caption><thead><tr><th>Exchange</th><th>Markets covered</th><th>Account details to check</th></tr></thead><tbody>
                <tr><th><a href="{{ route('crypto-exchanges.show', 'binance') }}">Binance</a></th><td>Spot and USDⓈ-M futures</td><td><a href="https://www.binance.com/en/fee/trading">Maker/taker tier and discounts</a></td></tr>
                <tr><th><a href="{{ route('crypto-exchanges.show', 'bybit') }}">Bybit</a></th><td>Spot and perpetual contracts</td><td><a href="https://www.bybit.com/en/fee/">Fee tier and product schedule</a></td></tr>
            </tbody></table></div>
        @elseif ($slug === 'strategy-backtester')
            <p>Already have a TradingView report? <a href="{{ app(\App\Services\TradingviewToolDomainService::class)->getPublicTesterUrl() }}">Analyze your TradingView backtest</a>.</p>
        @endif
        </details>
        <details><summary>{{ $tool['faq'][0] }}</summary><p>{{ $tool['faq'][1] }}</p></details>
        </div>
        <aside class="ct-help-panel ct-related">
        <nav aria-label="Related tools"><h2>Related tools</h2>
            @foreach (collect(config('crypto-tools'))->where('group', $tool['group'])->except($slug)->take(3) as $otherSlug => $other)
                <a href="{{ route('tools.crypto', $otherSlug) }}"><span><strong>{{ $other['name'] }}</strong><small>{{ $other['description'] }}</small></span><span aria-hidden="true">→</span></a>
            @endforeach
        </nav>
        <a href="{{ route($tool['guide'].'.index') }}">{{ config('guide-clusters')[$tool['guide']]['heading'] }}</a>
        <a class="ct-back-link" href="{{ route('tools') }}">Browse all crypto tools →</a>
        </aside>
    </section>
</main>
@endsection
