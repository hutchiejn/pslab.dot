<div class="performance-section mb-4">
    <div class="section-head">
        <div class="section-icon">
            <i class="fa-solid fa-fire fw-bold"></i>
        </div>
        <div>
            <p class="section-title">{{ lang('Streak Information') }}</p>
            <p class="section-sub">{{ lang('Winning and losing patterns') }}</p>
        </div>
    </div>
    <div class="row row-cols-1 row-cols-md-2 g-3 mt-3">
        <div class="col">
            <div class="metric-card" data-tone="bad">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Longest No-Profit Streak (HWM)') }}</div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-bad">{{ number_format($metrics['longest_no_profit_streak'] ?? 0) }}</span>
                        <span class="metric-unit">{{ lang('days') }}</span>
                    </div>
                    @if(isset($metrics['longest_no_profit_streak_range']))
                    <div class="metric-footer">{{ $metrics['longest_no_profit_streak_range'] }}</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="good">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Longest Profitable Streak') }}</div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-good">{{ number_format($metrics['longest_profit_streak'] ?? 0) }}</span>
                        <span class="metric-unit">{{ ($metrics['longest_profit_streak'] ?? 0) == 1 ? lang('day') : lang('days') }}</span>
                    </div>
                    @if(isset($metrics['longest_profit_streak_range']))
                    <div class="metric-footer">{{ $metrics['longest_profit_streak_range'] }}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

















