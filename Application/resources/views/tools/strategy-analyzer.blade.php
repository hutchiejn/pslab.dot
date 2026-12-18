@extends('layouts.front')
@section('canonical', route('tools.strategy-analyzer'))
@push('scripts')
<script>
    (() => {
        const search = document.getElementById('anFilter');
        const select = document.getElementById('anStrategy');
        const options = [...select.options];
        search.addEventListener('input', () => {
            const term = search.value.trim().toLowerCase();
            const selected = select.value;
            const matches = options.filter(o => o.value && o.text.toLowerCase().includes(term));
            select.replaceChildren(...options.filter(o => !o.value || o.value === selected || matches.includes(o)));
            select.value = selected;
            document.getElementById('anFilterCount').textContent = matches.length + ' matching bots';
        });
    })();
</script>
@endpush
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/landing/css/crypto-tools.css') }}">
@endpush
@section('title', 'Strategy Analyzer - Analyze Trading Strategies with Custom Settings')
@section('description', 'Analyze trading strategies with custom order size and leverage settings. View TradingView-style performance metrics including profit factor, max drawdown, win rate, and capital requirements for informed trading decisions.')
@section('keywords', 'strategy analyzer, trading strategy analysis, backtest analyzer, profit factor calculator, max drawdown, win rate calculator, trading performance metrics, position size calculator, leverage calculator')

@push('head')
<x-seo.structured-data type="software" :data="[
    'name' => 'Strategy Analyzer',
    'description' => 'Analyze trading strategies with custom order size and leverage settings. Calculate profit factor, max drawdown, win rate, and other key performance metrics.',
    'features' => [
        'Custom order size and leverage settings',
        'TradingView-style performance metrics',
        'Profit factor calculation',
        'Max drawdown analysis',
        'Win rate statistics',
        'Capital requirement estimation',
        'Position size calculator',
        'Exportable summary reports'
    ],
    'url' => route('tools.strategy-analyzer')
]" />
<x-seo.structured-data type="breadcrumb" :data="[
    ['name' => 'Home', 'url' => route('home')],
    ['name' => 'Tools', 'url' => route('tools')],
    ['name' => 'Strategy Analyzer', 'url' => route('tools.strategy-analyzer')]
]" />
@endpush

@section('content')
<main id="main-content" class="ct-legacy">
    {{-- Strategy Analyzer Section --}}
    <section id="analyzer" class="ldp-section py-5">
      <div class="container">
        {{-- Breadcrumb Navigation --}}
        @include('tools.partials.breadcrumb', ['current' => 'Strategy Analyzer'])

        {{-- Section Header --}}
        <header class="ct-hero ct-detail-hero">
                <span class="ct-eyebrow">Strategy analysis</span>
          <h1>Strategy Analyzer</h1>
          <p>Choose a Marketplace bot and set your order size and leverage to explore its historical drawdown, profit factor and win rate.</p>
          <a href="{{ route('tools.crypto', 'strategy-backtester') }}">Backtest a moving-average rule on your own prices</a>
        </header>

        {{-- Analyzer Container --}}
        <div class="ldp-glass p-3 p-md-4 ldp-analyzer-wrap ct-legacy-workspace">
          <div class="ldp-analyzer-inner">
            <div class="row g-4">

              {{-- Left Column: Inputs --}}
              <div class="col-lg-5">
                <div class="ldp-soft p-4 h-100 d-flex flex-column">
                  <div>
                    <div class="d-flex justify-content-between align-items-start gap-2">
                      <div>
                        <div class="fw-semibold">Inputs</div>
                        <div class="ldp-tiny">These values update the estimate instantly.</div>
                      </div>
                      <span class="ldp-tag ldp-mono">Preview</span>
                    </div>
                    <div class="ldp-divider my-3"></div>
                  </div>

                  <div class="flex-grow-1">

                  {{-- Marketplace Bot Selector --}}
                  <div class="mb-3">
                    <label for="anFilter" class="form-label ldp-tiny">Filter by bot, symbol or market</label>
                    <input id="anFilter" type="search" class="form-control mb-2" autocomplete="off" aria-controls="anStrategy">
                    <span id="anFilterCount" class="ct-scale" role="status"></span>
                    <label class="form-label ldp-tiny mb-1" for="anStrategy">Select Marketplace bot</label>
                    <select class="form-select form-select-lg ldp-an-input" id="anStrategy" aria-label="Select Marketplace bot">
                      <option value="">Choose a Marketplace bot...</option>
                      @foreach($marketplaceBots as $bot)
                        @php
                          $botName = $bot->public_title ?: $bot->name;
                          $botSubtitle = collect([$bot->symbol, $bot->bot_type ? ucfirst($bot->bot_type) : null])
                              ->filter()
                              ->implode(' • ');
                        @endphp
                        <option value="{{ $bot->id }}"
                                data-name="{{ $botName }}"
                                data-url="{{ route('public-bots.show', $bot->public_slug) }}">
                          {{ $botName }}@if($botSubtitle) — {{ $botSubtitle }}@endif
                        </option>
                      @endforeach
                    </select>
                    <div class="ldp-an-help mt-2">Uses the public performance history of bots currently available in the Marketplace.</div>
                  </div>

                  {{-- Order Size Input --}}
                  <div class="row g-2 mb-3">
                    <div class="col-12">
                      <label class="form-label ldp-tiny mb-1" for="anOrder">Order size (USDT)</label>
                      <div class="input-group input-group-lg">
                        <span class="input-group-text ldp-input-addon">USDT</span>
                        <input 
                          type="number" 
                          min="10" 
                          step="10" 
                          value="1000" 
                          class="form-control ldp-an-input" 
                          id="anOrder" 
                          inputmode="numeric"
                          aria-label="Order size in USDT"
                        />
                        <button class="btn ldp-btn-outline ldp-btn-gradient" type="button" id="anMinus" aria-label="Decrease order size">−</button>
                        <button class="btn ldp-btn-outline ldp-btn-gradient" type="button" id="anPlus" aria-label="Increase order size">+</button>
                      </div>
                      <div class="ldp-an-help mt-2">We treat order size as <strong>margin</strong>. Estimated position size = margin × leverage.</div>
                    </div>
                  </div>

                  {{-- Leverage Slider --}}
                  <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                      <label class="form-label ldp-tiny mb-1" for="anLev">Leverage</label>
                      <span class="ldp-chip" id="anLevBadge">10×</span>
                    </div>
                    <div class="leverage-slider-container">
                      <input 
                        type="range" 
                        class="leverage-range" 
                        min="1" 
                        max="50" 
                        step="1" 
                        value="10" 
                        id="anLev"
                        aria-label="Leverage multiplier"
                      />
                      <div class="leverage-labels" aria-hidden="true">
                        <span class="leverage-label">1×</span>
                        <span class="leverage-label">50×</span>
                      </div>
                    </div>
                  </div>

                  {{-- Position Size Display --}}
                  <div class="ldp-soft p-5 mt-4">
                    <div class="row g-3">
                      <div class="col-12">
                        <div class="d-flex justify-content-between align-items-center">
                          <div class="ldp-tiny">Estimated position size</div>
                          <div class="fw-semibold ldp-mono" id="anPosSize" style="font-size: 1.1rem;">—</div>
                        </div>
                      </div>
                      <div class="col-12">
                        <div class="ldp-divider my-2"></div>
                      </div>
                      <div class="col-12">
                        <div class="ldp-tiny fw-semibold mb-1">Estimated liquidation sensitivity</div>
                        <div class="ldp-tiny" style="color:var(--ldp-muted)">Higher leverage = tighter margin for error</div>
                      </div>
                    </div>
                  </div>

                  </div>

                  {{-- Action Buttons --}}
                  <div class="mt-auto">
                    <div class="d-grid gap-2 mt-3">
                      <button class="btn ldp-btn-gradient btn-lg" id="anAnalyzeBtn" type="button" disabled title="Please select a Marketplace bot">
                        <i class="fas fa-spinner fa-spin me-2 d-none" id="anSpin" aria-hidden="true"></i>
                        Analyze
                      </button>
                      <button class="btn ldp-btn-outline ldp-btn-gradient" id="anCopyBtn" type="button">Copy summary</button>
                    </div>

                    <p class="ldp-tiny mt-3 mb-0">
                      <strong>Note:</strong> Select a Marketplace bot with closed public performance history to begin analysis. Estimates are educational previews. Always validate in TradingView Strategy Tester.
                    </p>
                  </div>
                </div>
              </div>

              {{-- Right Column: Results --}}
              <div class="col-lg-7">
                <div class="ldp-soft p-4 h-100 d-flex flex-column">
                  <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                      <div class="fw-semibold">TradingView-style KPI snapshot</div>
                      <div class="ldp-tiny">A clean dashboard-style summary for quick comparison.</div>
                      <div class="ldp-tiny mt-1" id="anBacktestPeriod" style="display: none;">
                        <span style="color: var(--ldp-muted);">Based on backtests from </span>
                        <span id="anBacktestStart" style="color: var(--ldp-good);">—</span>
                        <span style="color: var(--ldp-muted);"> to </span>
                        <span id="anBacktestEnd" style="color: var(--ldp-good);">—</span>
                      </div>
                    </div>
                    <span class="ldp-tag" id="anStatus" aria-live="polite">Waiting…</span>
                  </div>
                  <div class="ldp-divider my-3"></div>

                  {{-- KPI Grid --}}
                  <div class="row g-2" id="anKpiGrid">
                    {{-- KPI cards will be injected by JavaScript --}}
                    <div class="col-md-6">
                      <div class="ldp-kpi">
                        <div class="ldp-kpi-label">Net Profit</div>
                        <div class="ldp-kpi-value">—</div>
                        <div class="ldp-kpi-desc">Based on position size</div>
                      </div>
                    </div>
                    <div class="col-md-6">
                      <div class="ldp-kpi">
                        <div class="ldp-kpi-label">Max Drawdown</div>
                        <div class="ldp-kpi-value">—</div>
                        <div class="ldp-kpi-desc">Peak-to-valley estimate</div>
                      </div>
                    </div>
                    <div class="col-md-6">
                      <div class="ldp-kpi">
                        <div class="ldp-kpi-label">Profit Factor</div>
                        <div class="ldp-kpi-value">—</div>
                        <div class="ldp-kpi-desc">Gross profit ÷ gross loss</div>
                      </div>
                    </div>
                    <div class="col-md-6">
                      <div class="ldp-kpi">
                        <div class="ldp-kpi-label">Win Rate</div>
                        <div class="ldp-kpi-value">—</div>
                        <div class="ldp-kpi-desc">Percent profitable trades</div>
                      </div>
                    </div>
                    <div class="col-md-6">
                      <div class="ldp-kpi">
                        <div class="ldp-kpi-label">Total Trades</div>
                        <div class="ldp-kpi-value">—</div>
                        <div class="ldp-kpi-desc">Historical sample count</div>
                      </div>
                    </div>
                    <div class="col-md-6">
                      <div class="ldp-kpi">
                        <div class="ldp-kpi-label">Avg Trade</div>
                        <div class="ldp-kpi-value">—</div>
                        <div class="ldp-kpi-desc">Average % per trade</div>
                      </div>
                    </div>
                  </div>

                  <div class="ldp-divider my-3"></div>

                  {{-- Additional Metrics Grid --}}
                  <div id="anHistorySummary" hidden>
                    <h3 class="h6">Historical results</h3>
                    <label for="anDrawdown">Maximum drawdown <output id="anDrawdownValue"></output></label>
                    <meter id="anDrawdown" min="0" max="100"></meter>
                    <table class="table table-sm"><caption>Closed trade outcomes</caption>
                      <thead><tr><th>Winning trades</th><th>Losing trades</th><th>Total trades</th></tr></thead>
                      <tbody><tr><td data-metric="winning_trades"></td><td data-metric="losing_trades"></td><td data-metric="total_trades"></td></tr></tbody>
                    </table>
                  </div>
                  <div class="row g-2" id="anAdditionalMetrics">
                    {{-- Additional metric cards will be injected by JavaScript --}}
                    <div class="col-md-6">
                      <div class="ldp-kpi">
                        <div class="ldp-kpi-label">Capital Needed</div>
                        <div class="ldp-kpi-value">—</div>
                        <div class="ldp-kpi-desc">Survival buffer for drawdown</div>
                      </div>
                    </div>
                    <div class="col-md-6">
                      <div class="ldp-kpi">
                        <div class="ldp-kpi-label">Highest Loss (1 trade)</div>
                        <div class="ldp-kpi-value">—</div>
                        <div class="ldp-kpi-desc">Largest single trade loss</div>
                      </div>
                    </div>
                  </div>

                  {{-- Interpretation Guide --}}
                  <div class="ldp-soft p-3 mt-4">
                    <div class="fw-semibold mb-1">Interpretation (quick)</div>
                    <ul class="ldp-tiny mb-0">
                      <li><strong>Profit factor</strong> &gt; 1.3 is generally healthier than "high win rate" alone.</li>
                      <li><strong>Max drawdown</strong> helps you choose position sizing that you can emotionally tolerate.</li>
                      <li><strong>Trade count</strong> tells you if this fits your lifestyle (Daily = fewer trades).</li>
                    </ul>
                  </div>

                  {{-- Detailed Metrics Info Alert --}}
                  <div class="ldp-soft p-3 mt-3" style="border-left: 3px solid var(--ldp-accent);">
                    <div class="d-flex align-items-start gap-2">
                      <i class="fas fa-info-circle" style="color: var(--ldp-accent); margin-top: 2px;"></i>
                      <div class="ldp-tiny" id="anDetailedMetricsInfo">
                        <strong>Want more detailed metrics?</strong> Select and analyze a Marketplace bot to view its complete performance data.
                      </div>
                    </div>
                  </div>

                </div>
              </div>

            </div>
          </div>
        </div>

        <div class="ldp-glass p-4 mt-4">
            <h2 class="h5 mb-3">Related Trading Tools</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <a href="{{ $tradingviewTesterUrl ?? route('tools.tradingview-strategy-tester') }}" class="text-decoration-none">
                        <div class="ldp-soft p-3 h-100">
                            <div class="d-flex align-items-start gap-3">
                                <i class="fas fa-chart-bar fa-2x" style="color: var(--ldp-accent);" aria-hidden="true"></i>
                                <div>
                                    <h3 class="h6 mb-1">TradingView Strategy Tester</h3>
                                    <p class="ldp-tiny mb-0" style="color: var(--ldp-muted);">Upload and analyze your TradingView backtest files</p>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-md-6">
                    <a href="{{ route('tools') }}" class="text-decoration-none">
                        <div class="ldp-soft p-3 h-100">
                            <div class="d-flex align-items-start gap-3">
                                <i class="fas fa-tools fa-2x" style="color: var(--ldp-accent);" aria-hidden="true"></i>
                                <div>
                                    <h3 class="h6 mb-1">All Trading Tools</h3>
                                    <p class="ldp-tiny mb-0" style="color: var(--ldp-muted);">Browse all available trading analysis tools</p>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
            </div>
        </div>
      </div>
    </section>
</main>
@endsection

@push('scripts')
{{-- App bundle already includes: fingerprint-tracker.js, tool-usage-handler.js, analyzer.js --}}
@endpush
