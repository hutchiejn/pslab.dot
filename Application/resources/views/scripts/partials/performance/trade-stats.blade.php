@php
    $hasAvgDuration = isset($metrics['avg_trade_duration']) && $metrics['avg_trade_duration'] !== null;
    $hasLongestHolding = isset($metrics['longest_holding_duration']) && $metrics['longest_holding_duration'] !== null;
    $hasShortestHolding = isset($metrics['shortest_holding_duration']) && $metrics['shortest_holding_duration'] !== null;
    $hasProfitFactor = isset($metrics['profit_factor']) && $metrics['profit_factor'] !== null;
    $totalTrades = $metrics['total_trades'] ?? 0;
    $winRate = $metrics['win_rate'] ?? 0;
    
    // Round to 2 decimals
    $winRateRounded = round($winRate, 2);
    $avgDurationRounded = $hasAvgDuration ? round($metrics['avg_trade_duration'] ?? 0, 2) : 0;
    $longestHoldingRounded = $hasLongestHolding ? round($metrics['longest_holding_duration'] ?? 0, 2) : 0;
    $shortestHoldingRounded = $hasShortestHolding ? round($metrics['shortest_holding_duration'] ?? 0, 2) : 0;
    
    // Profit Factor with 4 decimals
    $profitFactorRounded = $hasProfitFactor ? round($metrics['profit_factor'] ?? 0, 4) : 0;
@endphp

<div class="performance-section mb-4">
    <div class="section-head">
        <div class="section-icon">
            <i class="fa-solid fa-chart-bar fw-bold"></i>
        </div>
        <div>
            <p class="section-title">{{ lang('Trade Statistics') }}</p>
            <p class="section-sub">{{ lang('Win/loss and holding behavior') }}</p>
        </div>
    </div>
    
    {{-- First Row: Total Trades, Wins, Losses, Win Rate --}}
    <div class="row row-cols-1 row-cols-md-2 row-cols-lg-4 g-3 mb-3 mt-3">
        <div class="col">
            <div class="metric-card" data-tone="info">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Total Trades') }}</div>
                    <span class="metric-value color-info">{{ number_format($totalTrades) }}</span>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="good">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Wins') }}</div>
                    <span class="metric-value color-good">{{ number_format($metrics['winning_trades'] ?? 0) }}</span>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="bad">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Losses') }}</div>
                    <span class="metric-value color-bad">{{ number_format($metrics['losing_trades'] ?? 0) }}</span>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="warn">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Win Rate') }}</div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-warn">{{ $totalTrades === 0 ? '-' : number_format($winRateRounded, 2, '.', '') }}</span>
                        <span class="metric-unit">%</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    {{-- Second Row: Duration Cards (3 columns, wider) --}}
    @if($hasAvgDuration || $hasLongestHolding || $hasShortestHolding)
    <div class="row g-3">
        @if($hasAvgDuration)
        <div class="col-12 col-md-4">
            <div class="metric-card" data-tone="info">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Avg. Trade Duration') }}</div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-info">{{ number_format($avgDurationRounded, 2, '.', '') }}</span>
                        <span class="metric-unit">{{ $avgDurationRounded < 2 ? lang('DAY') : lang('DAYS') }}</span>
                    </div>
                </div>
            </div>
        </div>
        @endif
        @if($hasLongestHolding)
        <div class="col-12 col-md-4">
            <div class="metric-card" data-tone="warn">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Highest Holding Position') }}</div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-warn">{{ number_format($longestHoldingRounded, 2, '.', '') }}</span>
                        <span class="metric-unit">{{ $longestHoldingRounded < 2 ? lang('DAY') : lang('DAYS') }}</span>
                    </div>
                    @if(isset($metrics['longest_holding_duration_range']))
                    <div class="metric-footer">{{ $metrics['longest_holding_duration_range'] }}</div>
                    @endif
                </div>
            </div>
        </div>
        @endif
        @if($hasShortestHolding)
        <div class="col-12 col-md-4">
            <div class="metric-card" data-tone="info">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Lowest Holding Position') }}</div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-info">{{ number_format($shortestHoldingRounded, 2, '.', '') }}</span>
                        <span class="metric-unit">{{ $shortestHoldingRounded < 2 ? lang('DAY') : lang('DAYS') }}</span>
                    </div>
                    @if(isset($metrics['shortest_holding_duration_range']))
                    <div class="metric-footer">{{ $metrics['shortest_holding_duration_range'] }}</div>
                    @endif
                </div>
            </div>
        </div>
        @endif
    </div>
    @endif
</div>
















