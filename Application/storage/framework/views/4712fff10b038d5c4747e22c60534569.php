<?php
    $hasBestYear = isset($metrics['best_year']) && $metrics['best_year'] !== null;
    $hasWorstYear = isset($metrics['worst_year']) && $metrics['worst_year'] !== null;
    $tradeBreakdownUsesSourceValues = !empty($config['trade_breakdown_uses_source_values']);
    $displayAllTimeHighProfit = (float) ($metrics['profit_at_new_peak_total'] ?? 0);
    $displayAllTimeHighDate = $metrics['all_time_high_date'] ?? null;

    $displayTotalProfit = (float) ($metrics['total_profit'] ?? 0);

    // The trade breakdown is stored newest-first, so the first row holds the
    // latest cumulative value users see in the detailed table. Only trust
    // that row for the summary card when the breakdown itself was recalculated
    // for the active order size / leverage.
    if (!$tradeBreakdownUsesSourceValues && (!empty($metrics['trade_breakdown'][0]['cumulative_pnl_usdt']) || array_key_exists('cumulative_pnl_usdt', $metrics['trade_breakdown'][0] ?? []))) {
        $latestTradeCumulative = $metrics['trade_breakdown'][0]['cumulative_pnl_usdt'] ?? null;
        if (is_numeric($latestTradeCumulative)) {
            $displayTotalProfit = (float) $latestTradeCumulative;
        }
    } elseif (!empty($metrics['cumulative_pnl'])) {
        $cumulativeSeries = $metrics['cumulative_pnl'];
        $lastCumulativePoint = end($cumulativeSeries);
        if (is_array($lastCumulativePoint) && is_numeric($lastCumulativePoint['value'] ?? null)) {
            $displayTotalProfit = (float) $lastCumulativePoint['value'];
        }
    }

    // Daily aggregates can miss an intra-day peak when a later trade on the
    // same day gives some profit back. Prefer the recalculated trade stream so
    // the ATH summary matches the detailed trade breakdown shown to the user.
    if (!$tradeBreakdownUsesSourceValues && !empty($metrics['trade_breakdown'])) {
        $maxTradeCumulative = 0.0;
        $maxTradeCumulativeDate = null;

        foreach ($metrics['trade_breakdown'] as $trade) {
            $tradeCumulative = $trade['cumulative_pnl_usdt'] ?? null;
            if (!is_numeric($tradeCumulative)) {
                continue;
            }

            $tradeCumulative = (float) $tradeCumulative;
            if ($tradeCumulative > $maxTradeCumulative) {
                $maxTradeCumulative = $tradeCumulative;
                $maxTradeCumulativeDate = $trade['exit']['date'] ?? $trade['entry']['date'] ?? null;
            }
        }

        if ($maxTradeCumulative > 0 || $maxTradeCumulativeDate !== null) {
            $displayAllTimeHighProfit = $maxTradeCumulative;
            $displayAllTimeHighDate = $maxTradeCumulativeDate;
        }
    }

    $displayReturnOnInitialCapital = $metrics['return_on_initial_capital'] ?? null;
    if (isset($config['order_size']) && is_numeric($config['order_size']) && (float) $config['order_size'] > 0) {
        $displayReturnOnInitialCapital = ($displayTotalProfit / (float) $config['order_size']) * 100;
    }
    
    // Calculate Avg Raw P&L / Month
    $totalDays = $metrics['total_days'] ?? 0;
    $avgRawPnlPerDay = $metrics['avg_raw_pnl_per_day'] ?? 0;
    // Use exact average: 365 days / 12 months = 30.4167 days per month
    $avgRawPnlPerMonth = $totalDays > 0 ? ($avgRawPnlPerDay * 30.4167) : 0;
    
    // Determine dynamic colors
    $totalProfitColor = $displayTotalProfit >= 0 ? 'good' : 'bad';
    $avgDailyColor = ($metrics['avg_raw_pnl_per_day'] ?? 0) >= 0 ? 'good' : 'bad';
    $avgMonthlyColor = $avgRawPnlPerMonth >= 0 ? 'good' : 'bad';
    $worstYearColor = ($metrics['worst_year_total'] ?? 0) >= 0 ? 'orange' : 'bad';
?>

<div class="performance-section mb-4">
    <div class="section-head">
        <div class="section-icon">
            <i class="fa-solid fa-dollar-sign fw-bold"></i>
        </div>
        <div>
            <p class="section-title"><?php echo e(lang('Profit/Loss Summary')); ?></p>
            <p class="section-sub"><?php echo e(lang('Performance highlights and risk')); ?></p>
        </div>
    </div>
    <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3 mt-3">
        <div class="col">
            <div class="metric-card border-<?php echo e($totalProfitColor); ?>">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Total Cumulative Profit')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-<?php echo e($totalProfitColor); ?>"><?php echo e(number_format($displayTotalProfit, 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                    <?php if($displayReturnOnInitialCapital !== null): ?>
                    <div class="metric-footer"><?php echo e(number_format($displayReturnOnInitialCapital, 2)); ?>% <?php echo e(lang('Return on Order Size')); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="good">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('All-Time High Profit')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-good"><?php echo e(number_format($displayAllTimeHighProfit, 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                    <?php if($displayAllTimeHighDate): ?>
                    <div class="metric-footer"><?php echo e(date('M d, Y', strtotime($displayAllTimeHighDate))); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="good">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Highest Profit at New Peak (day)')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-good"><?php echo e(number_format($metrics['highest_profit_at_new_peak'] ?? 0, 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                    <?php if(isset($metrics['highest_profit_at_new_peak_date'])): ?>
                    <div class="metric-footer"><?php echo e(date('M d, Y', strtotime($metrics['highest_profit_at_new_peak_date']))); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="bad">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Highest Cumulative Drawdown')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-bad"><?php echo e(number_format(-($metrics['max_drawdown'] ?? 0), 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                    <?php if(isset($metrics['max_drawdown_date'])): ?>
                    <div class="metric-footer"><?php echo e(date('M d, Y', strtotime($metrics['max_drawdown_date']))); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card border-<?php echo e($avgDailyColor); ?>">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Average Daily P&L')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-<?php echo e($avgDailyColor); ?>"><?php echo e(number_format($metrics['avg_raw_pnl_per_day'] ?? 0, 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                    <?php if(isset($metrics['total_days'])): ?>
                    <div class="metric-footer"><?php echo e(number_format($metrics['total_days'])); ?> <?php echo e(lang('days')); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card border-<?php echo e($avgMonthlyColor); ?>">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Average Monthly P&L')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-<?php echo e($avgMonthlyColor); ?>"><?php echo e(number_format($avgRawPnlPerMonth, 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                    <?php if(isset($metrics['total_days'])): ?>
                    <div class="metric-footer"><?php echo e(number_format($metrics['total_days'])); ?> <?php echo e(lang('days')); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php if(isset($metrics['profit_factor']) && $metrics['profit_factor'] !== null): ?>
        <div class="col">
            <div class="metric-card" data-tone="info">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Profit Factor')); ?></div>
                    <span class="metric-value color-info"><?php echo e(number_format($metrics['profit_factor'], 4)); ?></span>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php if($hasBestYear): ?>
        <div class="col">
            <div class="metric-card" data-tone="good">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Best Year (Raw P&L)')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-good"><?php echo e(number_format($metrics['best_year_total'] ?? 0, 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                    <div class="metric-footer"><?php echo e($metrics['best_year']); ?></div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php if($hasWorstYear): ?>
        <div class="col">
            <div class="metric-card border-<?php echo e($worstYearColor); ?>">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Worst Year (Raw P&L)')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-<?php echo e($worstYearColor); ?>"><?php echo e(number_format($metrics['worst_year_total'] ?? 0, 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                    <div class="metric-footer"><?php echo e($metrics['worst_year']); ?></div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    
    <div class="row row-cols-1 row-cols-md-2 g-3 mt-3">
        <div class="col">
            <div class="metric-card" data-tone="good">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Highest Profit (1 trade, Raw P&L)')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-good"><?php echo e(number_format($metrics['best_trade'] ?? 0, 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                    <?php if(isset($metrics['best_trade_date'])): ?>
                    <div class="metric-footer"><?php echo e(date('M d, Y', strtotime($metrics['best_trade_date']))); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="bad">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Highest Loss (1 trade)')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-bad"><?php echo e(number_format($metrics['worst_trade'] ?? 0, 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                    <?php if(isset($metrics['worst_trade_date'])): ?>
                    <div class="metric-footer"><?php echo e(date('M d, Y', strtotime($metrics['worst_trade_date']))); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\performance\profit-loss.blade.php ENDPATH**/ ?>