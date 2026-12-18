@php
    $hasProfitAtNewPeak = isset($metrics['profit_at_new_peak']) && count($metrics['profit_at_new_peak']) > 0;
    $hasTradeBreakdown = isset($metrics['trade_breakdown']) && count($metrics['trade_breakdown']) > 0;
    $hasDrawdownChart = $hasTradeBreakdown || (isset($metrics['drawdown_series']) && count($metrics['drawdown_series']) > 0);
@endphp

<div class="performance-section mb-4">
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2 mb-3">
        <h5 class="mb-0 text-dark">
            <i class="fa-solid fa-chart-area text-purple me-2"></i>{{ lang('Peak & Drawdown Charts') }}
        </h5>
        <div class="performance-chart-hint">
            <i class="fa-solid fa-arrows-left-right-to-line me-2"></i>{{ lang('Scroll horizontally to inspect dense backtests trade by trade.') }}
        </div>
    </div>
    
    {{-- Charts Tab Navigation --}}
    <ul class="nav nav-tabs nav-tabs-purple mb-3" id="chartsTabNav" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="raw-pnl-tab" data-bs-toggle="tab" data-bs-target="#raw-pnl-content" type="button" role="tab" aria-controls="raw-pnl-content" aria-selected="true">
                <i class="fa-solid fa-chart-bar me-2"></i>{{ lang('Raw P&L') }}
            </button>
        </li>
        @if($hasDrawdownChart)
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="drawdown-tab" data-bs-toggle="tab" data-bs-target="#drawdown-content" type="button" role="tab" aria-controls="drawdown-content" aria-selected="false">
                <i class="fa-solid fa-arrow-trend-down me-2"></i>{{ lang('Cumulative Drawdown') }}
            </button>
        </li>
        @endif
        @if($hasProfitAtNewPeak)
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="profit-peak-tab" data-bs-toggle="tab" data-bs-target="#profit-peak-content" type="button" role="tab" aria-controls="profit-peak-content" aria-selected="false">
                <i class="fa-solid fa-mountain me-2"></i>{{ lang('Profit at New Peak') }}
            </button>
        </li>
        @endif
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="cumulative-pnl-tab" data-bs-toggle="tab" data-bs-target="#cumulative-pnl-content" type="button" role="tab" aria-controls="cumulative-pnl-content" aria-selected="false">
                <i class="fa-solid fa-chart-line me-2"></i>{{ lang('Cumulative P&L') }}
            </button>
        </li>
    </ul>

    {{-- Charts Tab Content --}}
    <div class="tab-content" id="chartsTabContent">
        {{-- Raw P&L Chart --}}
        <div class="tab-pane fade show active" id="raw-pnl-content" role="tabpanel" aria-labelledby="raw-pnl-tab">
            <div class="chart-container performance-chart-shell">
                <div class="performance-chart-scroll">
                    <div class="performance-chart-stage" data-chart-stage="raw">
                        <canvas id="rawPnlChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        @if($hasDrawdownChart)
        {{-- Cumulative Drawdown Chart --}}
        <div class="tab-pane fade" id="drawdown-content" role="tabpanel" aria-labelledby="drawdown-tab">
            <div class="chart-container performance-chart-shell">
                <div class="performance-chart-scroll">
                    <div class="performance-chart-stage" data-chart-stage="drawdown">
                        <canvas id="drawdownChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if($hasProfitAtNewPeak)
        {{-- Profit at New Peak Chart --}}
        <div class="tab-pane fade" id="profit-peak-content" role="tabpanel" aria-labelledby="profit-peak-tab">
            <div class="chart-container performance-chart-shell">
                <div class="performance-chart-scroll">
                    <div class="performance-chart-stage" data-chart-stage="peak">
                        <canvas id="profitAtPeakChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
        @endif

        {{-- Cumulative P&L Chart --}}
        <div class="tab-pane fade" id="cumulative-pnl-content" role="tabpanel" aria-labelledby="cumulative-pnl-tab">
            <div class="chart-container performance-chart-shell">
                <div class="performance-chart-scroll">
                    <div class="performance-chart-stage" data-chart-stage="cumulative">
                        <canvas id="cumulativePnlChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
