@php
    $metrics = $performance ?? [];
    $canViewPublicMetrics = $bot->canShowPublicMetricsTo(request()->user());

    $summaryCumulativePnl = (float) ($metrics['summary_cumulative_pnl'] ?? 0);
    $summaryTotalTrades = (int) ($metrics['summary_total_trades'] ?? 0);
    $summaryTotalWins = (int) ($metrics['summary_total_wins'] ?? 0);
    $summaryTotalLosses = (int) ($metrics['summary_total_losses'] ?? 0);
    $summaryWinRate = array_key_exists('summary_win_rate', $metrics)
        ? $metrics['summary_win_rate']
        : null;

    $publicTrades = $metrics['trade_breakdown'] ?? [];
    $activePosition = $metrics['active_position'] ?? null;

    $formatBotDate = function ($value): string {
        if (empty($value)) {
            return '--';
        }

        try {
            $date = \Carbon\Carbon::parse((string) $value);

            return $date->format(
                $date->format('H:i:s') === '00:00:00'
                    ? 'M d, Y'
                    : 'M d, Y H:i'
            );
        } catch (\Throwable $e) {
            return '--';
        }
    };

    $formatMarketplacePrice = function ($value): string {
        if ($value === null || $value === '') {
            return '-';
        }

        return rtrim(
            rtrim(
                number_format((float) $value, 6, '.', ','),
                '0'
            ),
            '.'
        );
    };

    $features = collect($features ?? $bot->public_features ?? [])
        ->filter(fn ($feature) => is_string($feature) || is_numeric($feature) || is_array($feature) || is_object($feature))
        ->values()
        ->all();
    $overviewDescription = trim((string) ($bot->public_description ?: $bot->description ?: ''));
    $overviewType = ucfirst(str_replace('_', ' ', (string) $bot->bot_type));
    $overviewCategory = $bot->exchangeApiKey?->exchange?->displayLabel() ?: 'Not specified';
    $overviewInstrument = strtoupper((string) $bot->symbol);
    $copierTotalPnl = (float) ($copierSummary['total_copier_pnl'] ?? 0);
@endphp

{{-- Task 490 v2: reuse existing bot performance partials --}}
<section class="public-bot-panel public-bot-tabs-panel">
    <ul
        class="nav nav-tabs nav-tabs-purple public-bot-tabs mb-4"
        id="marketplaceBotPerformanceTabs"
        role="tablist"
        aria-label="Marketplace bot detail tabs">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="marketplace-overview-tab" data-bs-toggle="tab" data-bs-target="#marketplace-overview-pane" type="button" role="tab" aria-controls="marketplace-overview-pane" aria-selected="true" aria-label="Overview tab">
                <i class="fa-solid fa-info-circle me-2" aria-hidden="true"></i>Overview
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="marketplace-features-tab" data-bs-toggle="tab" data-bs-target="#marketplace-features-pane" type="button" role="tab" aria-controls="marketplace-features-pane" aria-selected="false" aria-label="Features tab">
                <i class="fa-solid fa-star me-2" aria-hidden="true"></i>Features
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="marketplace-positions-tab" data-bs-toggle="tab" data-bs-target="#marketplace-positions-pane" type="button" role="tab" aria-controls="marketplace-positions-pane" aria-selected="false" aria-label="Positions tab">
                <i class="fa-solid fa-layer-group me-2" aria-hidden="true"></i>Positions
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="marketplace-breakdown-tab" data-bs-toggle="tab" data-bs-target="#marketplace-breakdown-pane" type="button" role="tab" aria-controls="marketplace-breakdown-pane" aria-selected="false" aria-label="Performance Breakdown tab">
                <i class="fa-solid fa-table-cells-large me-2" aria-hidden="true"></i>Performance Breakdown
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button
                class="nav-link"
                id="marketplace-copiers-tab"
                data-bs-toggle="tab"
                data-bs-target="#marketplace-copiers-pane"
                data-copiers-url="{{ route('public-bots.copiers', $bot->public_slug) }}"
                type="button"
                role="tab"
                aria-controls="marketplace-copiers-pane"
                aria-selected="false"
                aria-label="Copiers tab">
                <i class="fa-solid fa-users me-2" aria-hidden="true"></i>Copiers
            </button>
        </li>
    </ul>
    <div class="tab-content public-bot-tabs-content" id="marketplaceBotPerformanceTabContent">
        <div class="tab-pane fade show active" id="marketplace-overview-pane" role="tabpanel" aria-labelledby="marketplace-overview-tab">
            <div class="quick-info-section mb-4">
                <h5 class="mb-3">
                    <i class="fa-solid fa-info-circle text-purple me-2"></i>Quick Info
                </h5>
                <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
                    <div class="col">
                        <div class="quick-info-card">
                            <i class="fa-solid fa-tag text-purple"></i>
                            <div class="quick-info-content">
                                <div class="quick-info-label">Type</div>
                                <div class="quick-info-value">{{ $overviewType }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="col">
                        <div class="quick-info-card">
                            <i class="fa-solid fa-folder text-purple"></i>
                            <div class="quick-info-content">
                                <div class="quick-info-label">Category</div>
                                <div class="quick-info-value">{{ $overviewCategory }}</div>
                            </div>
                        </div>
                    </div>
                    @if ($overviewInstrument !== '')
                    <div class="col">
                        <div class="quick-info-card">
                            <i class="fa-solid fa-coins text-purple"></i>
                            <div class="quick-info-content">
                                <div class="quick-info-label">Instrument</div>
                                <div class="quick-info-value">{{ $overviewInstrument }}</div>
                            </div>
                        </div>
                    </div>
                    @endif
                </div>
            </div>

            @if ($overviewDescription !== '')
            <div class="description-section">
                <h5 class="mb-3">
                    <i class="fa-solid fa-file-lines text-purple me-2"></i>Description
                </h5>
                <div class="item-single-paragraph">
                    {!! $overviewDescription !!}
                </div>
            </div>
            @endif

            @if ($canViewPublicMetrics)
            <div class="marketplace-overview-performance mt-4">
                <div class="backtesting-section">
                    <div class="performance-metrics">
                        <div class="performance-section">
                            <div class="section-head">
                                <div class="section-icon">
                                    <i class="fa-solid fa-flask fw-bold"></i>
                                </div>
                                <div>
                                    <p class="section-title">Real Trades</p>
                                    <p class="section-sub">Historical performance metrics</p>
                                </div>
                            </div>
            {{-- Reuse the exact bot metric UI from the authenticated bot page. --}}
            <div class="bot-ui">
                <div class="bot-metric-grid">
                    <div class="bot-metric">
                        <span class="bot-metric-label">Cumulative P&amp;L</span>
                        <span class="bot-metric-value {{ $summaryCumulativePnl > 0 ? 'text-success' : ($summaryCumulativePnl < 0 ? 'text-danger' : '') }}">
                            {{ $summaryCumulativePnl > 0 ? '+' : '' }}{{ number_format($summaryCumulativePnl, 2) }} USDT
                        </span>
                    </div>

                    <div class="bot-metric">
                        <span class="bot-metric-label">Win Rate</span>
                        <span class="bot-metric-value">
                            @if (!is_null($summaryWinRate))
                                {{ number_format((float) $summaryWinRate, 1) }}%
                            @else
                                --
                            @endif
                        </span>
                    </div>

                    <div class="bot-metric">
                        <span class="bot-metric-label">Trades</span>
                        <span class="bot-metric-value">
                            {{ $summaryTotalTrades }} ({{ $summaryTotalWins }}W / {{ $summaryTotalLosses }}L)
                        </span>
                    </div>
                </div>

                @if (!empty($metrics['trade_breakdown']))
                    <div class="mt-3">
                        @include('user.bots.partials.extra-metrics', [
                            'metrics' => $metrics,
                            'formatBotDate' => $formatBotDate,
                        ])
                    </div>
                @else
                    <div class="bot-empty py-4">
                        <span class="bot-empty-icon"><i class="fas fa-chart-line"></i></span>
                        <h6 class="bot-card-title mb-2">No completed performance yet</h6>
                        <p class="bot-muted mb-0">
                            Performance metrics will appear after this bot closes and syncs completed trades.
                        </p>
                    </div>
                @endif
            </div>
                        </div>
                    </div>
                </div>
            </div>
            @else
                @include('public-bots.partials.performance-auth-lock')
            @endif
        </div>

        <div class="tab-pane fade" id="marketplace-features-pane" role="tabpanel" aria-labelledby="marketplace-features-tab">
            @if ($features && count((array) $features) > 0)
            <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
                @php
                    $featureIcons = [
                        'fa-check-circle', 'fa-star', 'fa-bolt', 'fa-shield-alt', 'fa-rocket', 'fa-gem',
                        'fa-chart-line', 'fa-bullseye', 'fa-trophy', 'fa-fire', 'fa-crown', 'fa-medal',
                        'fa-lightbulb', 'fa-magic', 'fa-cog', 'fa-sliders', 'fa-gauge-high', 'fa-crosshairs',
                        'fa-brain', 'fa-atom', 'fa-fingerprint', 'fa-microchip', 'fa-network-wired', 'fa-cube'
                    ];
                    $iconIndex = 0;
                @endphp
                @foreach ((array) $features as $feature)
                <div class="col">
                    <div class="feature-card">
                        <div class="feature-icon">
                            @php
                                $currentIcon = $iconIndex < count($featureIcons)
                                    ? $featureIcons[$iconIndex]
                                    : 'fa-circle-check';
                            @endphp
                            <i class="fa-solid {{ $currentIcon }}"></i>
                        </div>
                        <div class="feature-text">
                            @if (is_string($feature) || is_numeric($feature))
                                {{ $feature }}
                            @elseif (is_array($feature))
                                {{ implode(', ', array_filter($feature, fn ($value) => is_string($value) || is_numeric($value))) }}
                            @elseif (is_object($feature))
                                {{ $feature->title ?? $feature->label ?? $feature->name ?? $feature->value ?? '' }}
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
                <p>No features available for this Marketplace bot.</p>
            </div>
            @endif
        </div>
        <div
            class="tab-pane fade"
            id="marketplace-positions-pane"
            role="tabpanel"
            aria-labelledby="marketplace-positions-tab"
            tabindex="0">
            @if ($canViewPublicMetrics)
            @if ($activePosition)
                @php
                    $activeDirection = strtolower((string) ($activePosition['direction'] ?? 'long'));
                    $activePnl = $activePosition['unrealized_pnl'] ?? null;
                @endphp
                <div class="public-bot-tab-heading">
                    <div>
                        <h3>Current Open Position</h3>
                        <p>The bot's active position and latest tracked unrealized P&amp;L.</p>
                    </div>
                </div>

                <div class="public-bot-table-scroll mb-4">
                    <table class="public-bot-data-table marketplace-open-position-table">
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Price / Contracts</th>
                                <th>Status</th>
                                <th>Open/Close</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    <span class="public-bot-direction {{ $activeDirection === 'short' ? 'is-short' : 'is-long' }}">
                                        {{ ucfirst($activeDirection) }}
                                    </span>
                                </td>
                                <td>
                                    <strong>Entry: {{ $formatMarketplacePrice($activePosition['entry_price'] ?? null) }}</strong>
                                    <small>Contracts: {{ $formatMarketplacePrice($activePosition['contracts'] ?? null) }}</small>
                                </td>
                                <td class="{{ $activePnl > 0 ? 'is-profit' : ($activePnl < 0 ? 'is-loss' : '') }}">
                                    <strong>Open</strong>
                                    @if ($activePnl !== null)
                                        <small>{{ $activePnl > 0 ? '+' : '' }}{{ number_format($activePnl, 2) }} USDT</small>
                                    @endif
                                    <small>{{ $activePosition['pnl_status'] }}</small>
                                    @if (!empty($activePosition['refreshed_at']))
                                        <small>Last tracked {{ $formatBotDate($activePosition['refreshed_at']) }}</small>
                                    @endif
                                </td>
                                <td>
                                    <strong>Opened {{ $formatBotDate($activePosition['opened_at'] ?? null) }}</strong>
                                    <small>Close: Open</small>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @else
                <div class="bot-ui mb-4">
                    <div class="bot-empty py-4">
                        <span class="bot-empty-icon"><i class="fas fa-layer-group"></i></span>
                        <h6 class="bot-card-title mb-2">No open position</h6>
                        <p class="bot-muted mb-0">
                            This bot does not currently have an open position.
                        </p>
                    </div>
                </div>
            @endif

            @if (!empty($publicTrades))
                <div class="public-bot-tab-heading">
                    <div>
                        <h3>Closed Positions</h3>
                        <p>Completed trades used to calculate this Marketplace bot's public performance.</p>
                    </div>
                    <span>{{ count($publicTrades) }} trade(s)</span>
                </div>

                <div class="public-bot-table-scroll">
                    <table
                        id="marketplacePositionsTable"
                        class="public-bot-data-table performance-datatable marketplace-positions-datatable">
                        <thead>
                            <tr>
                                <th>Trade</th>
                                <th>Direction</th>
                                <th>Entry</th>
                                <th>Exit</th>
                                <th>Net P&amp;L</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($publicTrades as $trade)
                                @php
                                    $direction = strtolower((string) ($trade['direction'] ?? ''));
                                    $netPnl = (float) ($trade['net_pnl_usdt'] ?? 0);
                                @endphp
                                <tr>
                                    <td data-order="{{ (int) ($trade['trade_number'] ?? 0) }}">#{{ $trade['trade_number'] ?? '-' }}</td>
                                    <td>
                                        <span class="public-bot-direction {{ $direction === 'short' ? 'is-short' : 'is-long' }}">
                                            {{ $trade['direction'] ?? 'Trade' }}
                                        </span>
                                    </td>
                                    <td data-order="{{ strtotime((string) ($trade['entry']['date'] ?? '')) ?: 0 }}">
                                        <strong>{{ $formatMarketplacePrice($trade['entry']['price'] ?? null) }}</strong>
                                        <small>{{ $formatBotDate($trade['entry']['date'] ?? null) }}</small>
                                    </td>
                                    <td data-order="{{ strtotime((string) ($trade['exit']['date'] ?? '')) ?: 0 }}">
                                        <strong>{{ $formatMarketplacePrice($trade['exit']['price'] ?? null) }}</strong>
                                        <small>
                                            {{ $trade['exit']['signal'] ?? 'Close' }}
                                            &middot; {{ $formatBotDate($trade['exit']['date'] ?? null) }}
                                        </small>
                                    </td>
                                    <td data-order="{{ $netPnl }}" class="{{ $netPnl > 0 ? 'is-profit' : ($netPnl < 0 ? 'is-loss' : '') }}">
                                        {{ $netPnl > 0 ? '+' : '' }}{{ number_format($netPnl, 2) }} USDT
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                    {{-- Marketplace Positions Load More control --}}
                    <div
                        id="marketplacePositionsLoadMoreWrap"
                        class="marketplace-positions-load-more-wrap text-center mt-3">
                        <button
                            type="button"
                            id="marketplacePositionsLoadMore"
                            class="btn btn-outline-primary btn-sm marketplace-positions-load-more"
                            data-chunk-size="10"
                            hidden>
                            Load More
                        </button>
                    </div>
            @else
                <div class="bot-ui">
                    <div class="bot-empty py-4">
                        <span class="bot-empty-icon"><i class="fas fa-layer-group"></i></span>
                        <h6 class="bot-card-title mb-2">No closed positions yet</h6>
                        <p class="bot-muted mb-0">
                            Completed positions will appear here after the bot closes and syncs a trade.
                        </p>
                    </div>
                </div>
            @endif
            @else
                @include('public-bots.partials.performance-auth-lock')
            @endif
        </div>

        <div
            class="tab-pane fade"
            id="marketplace-breakdown-pane"
            role="tabpanel"
            aria-labelledby="marketplace-breakdown-tab"
            tabindex="0">
            @if ($canViewPublicMetrics)
            <div class="bot-ui performance-metrics">
                {{-- Reuse the existing bot breakdown wrapper and its shared tables unchanged. --}}
                @include('user.bots.partials.performance-breakdown', [
                    'metrics' => $metrics,
                ])
            </div>
            @else
                @include('public-bots.partials.performance-auth-lock')
            @endif
        </div>
        <div
            class="tab-pane fade"
            id="marketplace-copiers-pane"
            role="tabpanel"
            aria-labelledby="marketplace-copiers-tab"
            tabindex="0">
            <div class="public-bot-tab-heading">
                <div>
                    <h3>Copiers</h3>
                    <p>Active users currently copying this Marketplace bot.</p>
                </div>
                <div class="public-copiers-summary" aria-label="Copier summary">
                    <span class="public-copiers-summary-badge">
                        {{ (int) ($copierSummary['active_count'] ?? $bot->marketplace_copiers_count) }} active
                    </span>
                    @if ($canViewPublicMetrics)
                    <span class="public-copiers-summary-pnl">
                        <small>Total Copier PNL</small>
                        <strong class="{{ $copierTotalPnl > 0 ? 'is-profit' : ($copierTotalPnl < 0 ? 'is-loss' : '') }}">
                            {{ $copierTotalPnl > 0 ? '+' : '' }}{{ number_format($copierTotalPnl, 2) }} USDT
                        </strong>
                    </span>
                    @else
                    <span class="public-copiers-summary-pnl">
                        <small>Copier PNL</small>
                        <strong><i class="fas fa-lock me-1" aria-hidden="true"></i>Sign in to view</strong>
                    </span>
                    @endif
                </div>
            </div>

            <div
                class="public-copiers-list"
                data-public-copiers-list
                aria-live="polite"
                aria-busy="false">
                <div class="public-copiers-state">
                    <i class="fa-solid fa-circle-notch fa-spin" aria-hidden="true"></i>
                    <span>Loading copiers...</span>
                </div>
            </div>
        </div>
    </div>
</section>
