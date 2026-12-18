<?php
    $displayAllTimeHighProfit = (float) ($metrics['profit_at_new_peak_total'] ?? 0);
    $displayAllTimeHighDate = $metrics['all_time_high_date'] ?? null;

    if (!empty($metrics['trade_breakdown'])) {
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

    $avgRawPnlPerMonth = (float) ($metrics['avg_raw_pnl_per_month'] ?? 0);
    $totalMonths = (int) ($metrics['total_months'] ?? 0);

    $formatAmount = function ($value): string {
        return number_format((float) ($value ?? 0), 2);
    };

    $metricTone = function ($value, string $zeroTone = ''): string {
        $numeric = (float) ($value ?? 0);

        if ($numeric > 0) {
            return 'text-success';
        }

        if ($numeric < 0) {
            return 'text-danger';
        }

        return $zeroTone;
    };

    $worstYearTone = (float) ($metrics['worst_year_total'] ?? 0) >= 0 ? 'text-warning' : 'text-danger';
?>

<?php if($compactMetrics ?? false): ?>
    <?php
        $totalDays = (int) ($metrics['total_days'] ?? 0);
        $compactStatistics = [
            ['daily', 'Daily Avg.', $metrics['avg_raw_pnl_per_day'] ?? 0, number_format($totalDays) . ($totalDays === 1 ? ' day' : ' days')],
            ['monthly', 'Monthly Avg.', $avgRawPnlPerMonth, number_format($totalMonths) . ($totalMonths === 1 ? ' month' : ' months')],
            ['peak', 'All-Time High', $displayAllTimeHighProfit, $displayAllTimeHighDate ? $formatBotDate($displayAllTimeHighDate) : null],
            ['best-trade', 'Best Trade', $metrics['best_trade'] ?? null, !empty($metrics['best_trade_date']) ? $formatBotDate($metrics['best_trade_date']) : null],
            ['worst-trade', 'Worst Trade', $metrics['worst_trade'] ?? null, !empty($metrics['worst_trade_date']) ? $formatBotDate($metrics['worst_trade_date']) : null],
            ['peak-day', 'Highest Profit at New Peak (day)', $metrics['highest_profit_at_new_peak'] ?? 0, !empty($metrics['highest_profit_at_new_peak_date']) ? $formatBotDate($metrics['highest_profit_at_new_peak_date']) : null],
            ['best-year', 'Best Year', $metrics['best_year_total'] ?? null, $metrics['best_year'] ?? null],
            ['worst-year', 'Worst Year', $metrics['worst_year_total'] ?? null, $metrics['worst_year'] ?? null],
        ];
    ?>
    <div class="bot-list-secondary-metrics mb-4" role="group" aria-label="Additional trading statistics">
        <?php $__currentLoopData = $compactStatistics; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as [$key, $label, $value, $context]): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <div class="bot-list-stat" data-metric-key="<?php echo e($key); ?>">
                <span class="bot-list-stat-label"><?php echo e($label); ?></span>
                <strong class="<?php echo e($key === 'worst-year' ? $worstYearTone : $metricTone($value)); ?>"><?php echo e($value === null ? '—' : $formatAmount($value)); ?> <small>USDT</small></strong>
                <?php if($context !== null): ?><small class="bot-list-stat-context">(<?php echo e($context); ?>)</small><?php endif; ?>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>
<?php else: ?>
<div class="bot-metric-grid bot-more-metrics-grid">
    <div class="bot-metric">
        <span class="bot-metric-label">All-Time High Profit</span>
        <span class="bot-metric-value <?php echo e($metricTone($displayAllTimeHighProfit)); ?>">
            <?php echo e($formatAmount($displayAllTimeHighProfit)); ?> USDT
        </span>
        <?php if($displayAllTimeHighDate): ?>
            <span class="bot-row-meta d-block mt-2"><?php echo e($formatBotDate($displayAllTimeHighDate)); ?></span>
        <?php endif; ?>
    </div>
    <div class="bot-metric">
        <span class="bot-metric-label">Highest Profit at New Peak (day)</span>
        <span class="bot-metric-value <?php echo e($metricTone($metrics['highest_profit_at_new_peak'] ?? 0)); ?>">
            <?php echo e($formatAmount($metrics['highest_profit_at_new_peak'] ?? 0)); ?> USDT
        </span>
        <?php if(!empty($metrics['highest_profit_at_new_peak_date'])): ?>
            <span class="bot-row-meta d-block mt-2"><?php echo e($formatBotDate($metrics['highest_profit_at_new_peak_date'])); ?></span>
        <?php endif; ?>
    </div>
    <div class="bot-metric">
        <span class="bot-metric-label">Highest Cumulative Drawdown</span>
        <span class="bot-metric-value <?php echo e($metricTone(-1 * (float) ($metrics['max_drawdown'] ?? 0))); ?>">
            <?php echo e($formatAmount(-1 * (float) ($metrics['max_drawdown'] ?? 0))); ?> USDT
        </span>
        <?php if(!empty($metrics['max_drawdown_date'])): ?>
            <span class="bot-row-meta d-block mt-2"><?php echo e($formatBotDate($metrics['max_drawdown_date'])); ?></span>
        <?php endif; ?>
    </div>
    <div class="bot-metric">
        <span class="bot-metric-label">Average Daily P&amp;L</span>
        <span class="bot-metric-value <?php echo e($metricTone($metrics['avg_raw_pnl_per_day'] ?? 0)); ?>">
            <?php echo e($formatAmount($metrics['avg_raw_pnl_per_day'] ?? 0)); ?> USDT
        </span>
        <?php if(!is_null($metrics['total_months'] ?? null)): ?>
            <span class="bot-row-meta d-block mt-2"><?php echo e(number_format($totalMonths)); ?> <?php echo e($totalMonths === 1 ? 'month' : 'months'); ?></span>
        <?php endif; ?>
    </div>
    <div class="bot-metric">
        <span class="bot-metric-label">Average Monthly P&amp;L</span>
        <span class="bot-metric-value <?php echo e($metricTone($avgRawPnlPerMonth)); ?>">
            <?php echo e($formatAmount($avgRawPnlPerMonth)); ?> USDT
        </span>
        <?php if(!is_null($metrics['total_days'] ?? null)): ?>
            <span class="bot-row-meta d-block mt-2"><?php echo e(number_format((int) ($metrics['total_days'] ?? 0))); ?> days</span>
        <?php endif; ?>
    </div>
    <div class="bot-metric">
        <span class="bot-metric-label">Best Year (Raw P&amp;L)</span>
        <span class="bot-metric-value <?php echo e($metricTone($metrics['best_year_total'] ?? 0)); ?>">
            <?php echo e($formatAmount($metrics['best_year_total'] ?? 0)); ?> USDT
        </span>
        <?php if(!empty($metrics['best_year'])): ?>
            <span class="bot-row-meta d-block mt-2"><?php echo e($metrics['best_year']); ?></span>
        <?php endif; ?>
    </div>
    <div class="bot-metric">
        <span class="bot-metric-label">Worst Year (Raw P&amp;L)</span>
        <span class="bot-metric-value <?php echo e($worstYearTone); ?>">
            <?php echo e($formatAmount($metrics['worst_year_total'] ?? 0)); ?> USDT
        </span>
        <?php if(!empty($metrics['worst_year'])): ?>
            <span class="bot-row-meta d-block mt-2"><?php echo e($metrics['worst_year']); ?></span>
        <?php endif; ?>
    </div>
    <div class="bot-metric">
        <span class="bot-metric-label">Highest Profit (1 trade, Raw P&amp;L)</span>
        <span class="bot-metric-value <?php echo e($metricTone($metrics['best_trade'] ?? 0)); ?>">
            <?php echo e($formatAmount($metrics['best_trade'] ?? 0)); ?> USDT
        </span>
        <?php if(!empty($metrics['best_trade_date'])): ?>
            <span class="bot-row-meta d-block mt-2"><?php echo e($formatBotDate($metrics['best_trade_date'])); ?></span>
        <?php endif; ?>
    </div>
    <div class="bot-metric">
        <span class="bot-metric-label">Highest Loss (1 trade)</span>
        <span class="bot-metric-value <?php echo e($metricTone($metrics['worst_trade'] ?? 0)); ?>">
            <?php echo e($formatAmount($metrics['worst_trade'] ?? 0)); ?> USDT
        </span>
        <?php if(!empty($metrics['worst_trade_date'])): ?>
            <span class="bot-row-meta d-block mt-2"><?php echo e($formatBotDate($metrics['worst_trade_date'])); ?></span>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\extra-metrics.blade.php ENDPATH**/ ?>