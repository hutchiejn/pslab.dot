{{-- Recorded-position overview and per-account execution controls. --}}
<section class="bot-target-overview mb-4" aria-labelledby="botOverviewHeading" data-bot-target-overview>
    <div class="bot-target-overview-heading">
        <div>
            <div class="bot-target-overview-kicker">ONE STRATEGY · {{ $overview['configured_count'] }} {{ $overview['configured_count'] === 1 ? 'EXCHANGE ACCOUNT' : 'EXCHANGE ACCOUNTS' }}</div>
            <h2 id="botOverviewHeading">Performance overview</h2>
            <p>Recorded closed trades and independent allocations across your exchange accounts.</p>
        </div>
        <div class="bot-target-overview-shortcuts" aria-label="Bot details shortcuts">
            @unless ($bot->is_child_bot)
                @if (($additionalExecutionAccounts ?? collect())->isNotEmpty())
                    <a href="#bot-add-exchange-account" data-bs-toggle="collapse" role="button"
                       aria-expanded="{{ $errors->any() ? 'true' : 'false' }}"
                       aria-controls="bot-add-exchange-account">
                        <i class="fas fa-plus-circle" aria-hidden="true"></i> Add Exchange Account
                    </a>
                @endif
            @endunless
            <a href="#botDetailTabs">Positions &amp; history <i class="fas fa-arrow-down" aria-hidden="true"></i></a>
            @unless ($bot->is_child_bot)
                <a href="#webhook-setup">TradingView setup <i class="fas fa-arrow-down" aria-hidden="true"></i></a>
            @endunless
        </div>
    </div>

    @unless ($bot->is_child_bot)
        @if (($additionalExecutionAccounts ?? collect())->isNotEmpty())
            <div id="bot-add-exchange-account" class="collapse {{ $errors->any() ? 'show' : '' }} mb-3">
                <div class="bot-panel p-3 rounded-3">
                    <h3 class="h6 mb-2">Add an exchange account to this bot</h3>
                    <p class="small text-muted mb-3">
                        The bot must be paused, with all positions and orders settled. The added account
                        starts with execution OFF and will not place an order until enabled separately.
                        Available: verified futures exchanges, matching live/demo environment and {{ $bot->symbol }} symbol.
                    </p>
                    @if ($bot->status)
                        <div class="bot-callout bot-callout-warning mb-3 py-2 small">Pause this bot and finish closing/reconciling its positions before adding an exchange.</div>
                    @endif
                    @if ($errors->any())
                        <div class="bot-callout bot-callout-danger mb-3 py-2" role="alert">
                            {{ $errors->first() }}
                        </div>
                    @endif
                    <form method="POST" action="{{ route('user.bots.execution-targets.store', $bot) }}">
                        @csrf
                        <div class="row g-3 align-items-end">
                            <div class="col-md-5">
                                <label class="form-label" for="botAdditionalExchangeAccount">Connected exchange account</label>
                                <select class="form-select" id="botAdditionalExchangeAccount" name="exchange_api_key_id" required>
                                    <option value="">Select account...</option>
                                    @foreach ($additionalExecutionAccounts as $additionalAccount)
                                        <option value="{{ $additionalAccount->id }}" @selected((int) old('exchange_api_key_id') === (int) $additionalAccount->id)>
                                            {{ $additionalAccount->exchange?->displayLabel() ?? $additionalAccount->exchange?->name }} — {{ $additionalAccount->name }} ({{ $additionalAccount->is_live ? 'Live' : 'Testnet' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="botAdditionalInvestmentType">Investment</label>
                                <select class="form-select" name="investment_type" id="botAdditionalInvestmentType" required>
                                    <option value="Fixed" @selected(old('investment_type', 'Fixed') === 'Fixed')>Fixed</option>
                                    <option value="Compounding" @selected(old('investment_type') === 'Compounding')>Compounding</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="botAdditionalMargin">Initial margin (USDT)</label>
                                <input class="form-control" type="number" name="investment_value" id="botAdditionalMargin"
                                       min="{{ $minParentMargin }}" step="0.01" value="{{ old('investment_value') }}" required>
                            </div>
                            <div class="col-md-1">
                                <label class="form-label" for="botAdditionalLeverage">Leverage</label>
                                <input class="form-control" type="number" name="leverage" id="botAdditionalLeverage"
                                       min="1" max="125" step="1" value="{{ old('leverage', 1) }}" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="botAdditionalCompound">Compound (%)</label>
                                <input class="form-control" type="number" name="compounding_percentage" id="botAdditionalCompound"
                                       min="0" max="100" step="0.01" value="{{ old('compounding_percentage', 100) }}">
                            </div>
                            <div class="col-12 d-flex gap-2 flex-wrap align-items-center">
                                <button type="submit" class="btn btn-primary btn-sm" @disabled($bot->status) data-processing-submit>
                                    Add Account (Execution OFF)
                                </button>
                                <span class="small text-muted">Maximum {{ $maxExecutionAccounts }} accounts on your plan. Existing allocations will not change.</span>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        @elseif (! $bot->is_child_bot)
            <p class="small text-muted mb-2">No additional compatible exchange account is available, or your plan's account limit has been reached.
                <a href="{{ route('user.exchange-accounts.index') }}">Manage exchange accounts</a>.
            </p>
        @endif
    @endunless

    <div class="bot-target-overview-nav" role="tablist" aria-label="Performance by exchange">
        <button type="button" class="bot-target-overview-tab is-active" role="tab" id="bot-overview-tab-overall" aria-controls="bot-overview-panel-overall" aria-selected="true" data-overview-tab="overall">
            <i class="fas fa-layer-group" aria-hidden="true"></i><span>Overall</span>
        </button>
        @foreach ($overview['targets'] as $target)
            <button type="button" class="bot-target-overview-tab" role="tab" id="bot-overview-tab-{{ $target['key'] }}" aria-controls="bot-overview-panel-{{ $target['key'] }}" aria-selected="false" data-overview-tab="{{ $target['key'] }}" tabindex="-1">
                @if ($target['logo_url'])
                    <img src="{{ $target['logo_url'] }}" alt="" width="21" height="21" loading="lazy">
                @else
                    <i class="fas fa-building-columns" aria-hidden="true"></i>
                @endif
                <span>
                    {{ $target['name'] }}
                    @if ($target['target_id'] !== null && !$target['enabled'])
                        <span class="bot-target-overview-off" aria-hidden="true">Off</span>
                        <span class="visually-hidden">Execution off</span>
                    @endif
                    <small>{{ $target['account'] }}</small>
                </span>
            </button>
        @endforeach
    </div>

    @foreach (array_merge([['key' => 'overall', 'statistics' => $overview['overall']]], $overview['targets']) as $item)
        @php
            $isOverall = $item['key'] === 'overall';
            $stats = $item['statistics'];
            $pnl = (float) $stats['closed_pnl'];
        @endphp
        <div class="bot-target-overview-pane" id="bot-overview-panel-{{ $item['key'] }}" role="tabpanel" aria-labelledby="bot-overview-tab-{{ $item['key'] }}" data-overview-panel="{{ $item['key'] }}" @if (!$isOverall) hidden @endif>
            <div class="bot-target-overview-context">
                <div>
                    <strong>{{ $isOverall ? 'All recorded exchange activity' : $item['name'] . ' — ' . $item['account'] }}</strong>
                    <span>{{ $isOverall ? 'One logical bot, independent execution histories' : ($item['market'] ? $item['market'] . ' · ' . $item['mode'] : 'Historical positions without a current execution target') }}</span>
                    @if (!$isOverall && $item['target_id'] !== null && !$bot->is_child_bot && $overview['configured_count'] > 1)
                        <span>This control applies to your account only. Copiers keep their own exchange settings.</span>
                    @endif
                </div>
                @if (!$isOverall && $item['target_id'] !== null)
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="bot-target-overview-state {{ $item['enabled'] ? 'is-enabled' : '' }}">{{ $item['enabled'] ? 'Execution on' : 'Execution off' }}</span>
                        @if (!$bot->is_child_bot && $overview['configured_count'] > 1)
                            <form id="botExchangeExecutionForm-{{ $item['target_id'] }}" action="{{ route('user.bots.execution-targets.update', [$bot, $item['target_id']]) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="enabled" value="{{ $item['enabled'] ? '0' : '1' }}">
                                @if ($item['enabled'])
                                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal"
                                        data-bs-target="#botExchangeExecutionOffModal-{{ $item['target_id'] }}"
                                        aria-label="Turn off execution for {{ $item['name'] }} {{ $item['account'] }}">
                                        Turn off
                                    </button>
                                @else
                                    <button type="submit" class="btn btn-outline-secondary btn-sm" data-processing-submit
                                        aria-label="Turn on execution for {{ $item['name'] }} {{ $item['account'] }}">
                                        Turn on
                                    </button>
                                @endif
                            </form>
                            @if ($item['enabled'])
                                @push('modals')
                                    <x-modal id="{{ 'botExchangeExecutionOffModal-' . $item['target_id'] }}"
                                        title="Turn off exchange execution?" theme="dark" :keyboard="true">
                                        <p class="mb-0">This bot will stop trading on <strong>{{ $item['name'] }} — {{ $item['account'] }}</strong> until you turn execution back on.</p>
                                        <x-slot:footer>
                                            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" form="botExchangeExecutionForm-{{ $item['target_id'] }}"
                                                class="btn btn-danger btn-sm px-4" data-processing-submit data-processing-text="Turning off...">
                                                Turn off
                                            </button>
                                        </x-slot:footer>
                                    </x-modal>
                                @endpush
                            @endif
                        @endif
                    </div>
                @endif
            </div>
            <div class="bot-target-overview-kpis">
                <div class="bot-target-overview-kpi">
                    <span>Recorded closed P&amp;L</span>
                    <strong class="{{ $pnl > 0 ? 'text-success' : ($pnl < 0 ? 'text-danger' : '') }}">{{ $stats['closed_trades'] ? ($pnl > 0 ? '+' : '') . number_format($pnl, 2) . ' USDT' : '—' }}</strong>
                </div>
                <div class="bot-target-overview-kpi">
                    <span>Win rate</span>
                    <strong>{{ $stats['win_rate'] !== null ? number_format($stats['win_rate'], 1) . '%' : '—' }}</strong>
                </div>
                <div class="bot-target-overview-kpi">
                    <span>Closed trades</span>
                    <strong>{{ $stats['closed_trades'] }} <small>{{ $stats['wins'] }}W / {{ $stats['losses'] }}L</small></strong>
                </div>
                <div class="bot-target-overview-kpi">
                    <span>Open / unresolved records</span>
                    <strong>{{ $stats['open_records'] }}</strong>
                </div>
            </div>
            <div class="bot-target-overview-bottom">
                <div class="bot-target-overview-chart">
                    <div class="bot-target-overview-chart-title">Recorded cumulative closed P&amp;L <small>Last 36 closes</small></div>
                    @if ($stats['closed_trades'] > 0)
                        {{-- Server-rendered read-only plot: visible even when Chart.js, Vite or a separate JS asset fails to load. --}}
                        @php
                            $plotData = collect($stats['chart'] ?? [])->filter(
                                fn ($point) => is_array($point) && isset($point['value']) && is_numeric($point['value'])
                            )->values();
                            $plotValues = $plotData->map(fn ($point) => (float) $point['value'])->all();
                            $plotMin = min(array_merge([0.0], $plotValues));
                            $plotMax = max(array_merge([0.0], $plotValues));
                            $plotSpan = max(0.01, $plotMax - $plotMin);
                            $plotLeft = 76;
                            $plotTop = 14;
                            $plotWidth = 630;
                            $plotHeight = 164;
                            $plotCount = count($plotValues);
                            $plotPoints = [];
                            foreach ($plotValues as $plotIndex => $plotValue) {
                                $plotX = $plotLeft + ($plotCount === 1 ? $plotWidth / 2 : $plotIndex * $plotWidth / ($plotCount - 1));
                                $plotY = $plotTop + ($plotMax - $plotValue) / $plotSpan * $plotHeight;
                                $plotPoints[] = ['x' => round($plotX, 2), 'y' => round($plotY, 2)];
                            }
                            $plotPolyline = collect($plotPoints)->map(fn ($point) => $point['x'] . ',' . $point['y'])->implode(' ');
                            $plotColor = ($plotValues[$plotCount - 1] ?? 0) < 0 ? '#f87171' : '#2dd4bf';
                            $plotZeroY = round($plotTop + $plotMax / $plotSpan * $plotHeight, 2);
                        @endphp
                        <div class="bot-target-overview-canvas">
                            <svg class="bot-target-overview-svg" width="100%" height="100%" viewBox="0 0 720 210" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Cumulative closed P&amp;L chart for {{ $isOverall ? 'all exchanges' : $item['name'] }}. Last recorded value {{ number_format($plotValues[$plotCount - 1] ?? 0, 2) }} USDT">
                                <title>Recorded cumulative closed P&amp;L — {{ $isOverall ? 'Overall' : $item['name'] }}</title>
                                @foreach ([0, 1, 2, 3, 4] as $gridIndex)
                                    @php
                                        $gridY = $plotTop + $gridIndex * $plotHeight / 4;
                                        $gridValue = $plotMax - $gridIndex * $plotSpan / 4;
                                    @endphp
                                    <line x1="{{ $plotLeft }}" y1="{{ $gridY }}" x2="{{ $plotLeft + $plotWidth }}" y2="{{ $gridY }}" stroke="rgba(148,163,184,.15)" stroke-width="1" />
                                    <text x="{{ $plotLeft - 8 }}" y="{{ $gridY + 3 }}" text-anchor="end" fill="#aab4c7" font-size="10">{{ number_format($gridValue, 2) }}</text>
                                @endforeach
                                <line x1="{{ $plotLeft }}" y1="{{ $plotZeroY }}" x2="{{ $plotLeft + $plotWidth }}" y2="{{ $plotZeroY }}" stroke="rgba(148,163,184,.4)" stroke-dasharray="4 5" />
                                @if ($plotCount > 1)
                                    <polyline points="{{ $plotPolyline }}" fill="none" stroke="{{ $plotColor }}" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                                @endif
                                @foreach ($plotPoints as $plotIndex => $plotPoint)
                                    @if ($plotCount <= 12 || $plotIndex === $plotCount - 1 || $plotIndex === 0)
                                        <circle cx="{{ $plotPoint['x'] }}" cy="{{ $plotPoint['y'] }}" r="3" fill="{{ $plotColor }}" />
                                    @endif
                                @endforeach
                                <text x="{{ $plotLeft }}" y="202" fill="#aab4c7" font-size="10">{{ $plotData->first()['label'] ?? 'First close' }}</text>
                                <text x="{{ $plotLeft + $plotWidth }}" y="202" text-anchor="end" fill="#aab4c7" font-size="10">{{ $plotData->last()['label'] ?? 'Last close' }}</text>
                            </svg>
                        </div>
                    @else
                        <div class="bot-target-overview-empty"><i class="fas fa-chart-line" aria-hidden="true"></i> No synchronized closed trades recorded yet.</div>
                    @endif
                </div>
                <dl class="bot-target-overview-allocation">
                    @if ($isOverall)
                        <div><dt>Configured exchange accounts</dt><dd>{{ $overview['configured_count'] }}</dd></div>
                        <div><dt>Combined initial margin / quote spend</dt><dd>{{ number_format((float) $overview['combined_initial_margin'], 2) }} USDT</dd></div>
                        <div><dt>Combined entry notional</dt><dd>{{ number_format((float) $overview['combined_entry_notional'], 2) }} USDT</dd></div>
                        <div><dt>Trading pair</dt><dd>{{ $bot->symbol }}</dd></div>
                    @elseif ($item['target_id'] !== null || $item['key'] === 'legacy')
                        <div><dt>Investment type</dt><dd>{{ $item['investment_type'] }}</dd></div>
                        <div><dt>{{ $item['market'] === 'Spot' ? 'Quote spend' : 'Initial margin' }}</dt><dd>{{ number_format((float) $item['initial_margin'], 2) }} USDT</dd></div>
                        <div><dt>Configured entry notional</dt><dd>{{ number_format((float) $item['entry_notional'], 2) }} USDT</dd></div>
                        @if ($item['leverage'] !== null)<div><dt>Leverage</dt><dd>{{ $item['leverage'] }}×</dd></div>@endif
                        @if (strtolower((string) $item['investment_type']) === 'compounding')
                            <div><dt>Compounding rate</dt><dd>{{ number_format((float) $item['compounding_percentage'], 2) }}%</dd></div>
                        @endif
                        @if ($item['sync_pending'])<div><dt>Position sync</dt><dd class="text-warning">Awaiting flat confirmation</dd></div>@endif
                    @else
                        <div class="bot-target-overview-historical-note">Some older trades do not have a saved execution target. They are included in Overall but never assigned to an exchange without evidence.</div>
                    @endif
                </dl>
            </div>
        </div>
    @endforeach
    <p class="bot-target-overview-footnote">Historical values use saved position P&amp;L, not exchange balances or live account-wide exposure. Open/unresolved records are excluded from closed-trade results. Combined allocations estimate one configured entry per account; they are not maximum risk or guaranteed fills.</p>
    @if ($overview['has_unattributed_history'])
        <p class="bot-target-overview-unattributed"><i class="fas fa-circle-info" aria-hidden="true"></i> Some historical positions have no current target association. Select <strong>Unattributed history</strong> to see them separately.</p>
    @endif
    {{-- Page-local behavior does not rely on @stack('scripts'), Vite, Chart.js or asset cache invalidation. --}}
    <script>
        (function () {
            'use strict';
            var root = document.currentScript && document.currentScript.closest('[data-bot-target-overview]');
            if (!root || root.dataset.overviewInitialized === 'true') return;
            var tabs = Array.from(root.querySelectorAll('[data-overview-tab]'));
            var panels = Array.from(root.querySelectorAll('[data-overview-panel]'));
            if (!tabs.length || panels.length !== tabs.length) return;
            root.dataset.overviewInitialized = 'true';

            function select(key, focus) {
                if (!tabs.some(function (tab) { return tab.dataset.overviewTab === key; })) return;
                tabs.forEach(function (tab) {
                    var active = tab.dataset.overviewTab === key;
                    tab.classList.toggle('is-active', active);
                    tab.setAttribute('aria-selected', String(active));
                    tab.tabIndex = active ? 0 : -1;
                    if (active && focus) tab.focus();
                });
                panels.forEach(function (panel) {
                    panel.hidden = panel.dataset.overviewPanel !== key;
                });
            }

            tabs.forEach(function (tab, index) {
                tab.addEventListener('click', function () { select(tab.dataset.overviewTab); });
                tab.addEventListener('keydown', function (event) {
                    if (!['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(event.key)) return;
                    event.preventDefault();
                    var next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1
                        : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
                    select(tabs[next].dataset.overviewTab, true);
                });
            });

            var selectedPanel = panels.find(function (panel) { return '#' + panel.id === window.location.hash; });
            select(selectedPanel ? selectedPanel.dataset.overviewPanel : 'overall');
        })();
    </script>
</section>
