{{-- Strategy Analyzer Section --}}
<section id="analyzer" class="ldp-section py-5">
  <div class="container">
    {{-- Section Header --}}
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-4">
      <div>
        <div class="d-flex align-items-center gap-2 mb-2">
          <span class="ldp-chip">New</span>
          <span class="ldp-chip">Strategy Analyzer</span>
        </div>
        <h2 class="ldp-section-title mb-1">Analyze a Marketplace bot with your settings</h2>
        <p class="ldp-section-sub mb-0">
          Pick a public Marketplace bot, set your <strong>order size</strong> and <strong>leverage</strong>, then preview key TradingView-style metrics.
          <span class="ldp-tiny d-block mt-2">Note: Metrics use the bot's public Marketplace history for preview. Always validate in TradingView Strategy Tester.</span>
        </p>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <span class="ldp-an-pill">✅ Fast preview</span>
        <span class="ldp-an-pill">✅ Clean KPI cards</span>
        <span class="ldp-an-pill">✅ Exportable summary</span>
      </div>
    </div>

    {{-- Analyzer Container --}}
    <div class="ldp-glass p-4 p-md-5 ldp-analyzer-wrap">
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
                  <button class="btn ldp-btn-gradient ldp-btn-gradient btn-lg" id="anAnalyzeBtn" type="button" disabled title="Please select a Marketplace bot">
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
  </div>
</section>

