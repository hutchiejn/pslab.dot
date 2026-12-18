<?php
    $yearlyBreakdown = $metrics['yearly_breakdown'] ?? [];
    $tableData = [];
    $cumulativePnl = 0.0;
    $highWaterMark = 0.0;

    foreach ($yearlyBreakdown as $item) {
        $profit = (float) ($item['profit'] ?? 0);
        $cumulativePnl += $profit;

        $profitAtNewPeakForYear = 0.0;
        if ($cumulativePnl > $highWaterMark) {
            $profitAtNewPeakForYear = $cumulativePnl - $highWaterMark;
            $highWaterMark = $cumulativePnl;
        }

        $tableData[] = [
            'year' => (int) ($item['year'] ?? 0),
            'trades' => (int) ($item['trades'] ?? 0),
            'wins' => (int) ($item['wins'] ?? 0),
            'losses' => (int) ($item['losses'] ?? 0),
            'win_rate' => (float) ($item['win_rate'] ?? 0),
            'profit' => round($profit, 6),
            'cumulative_drawdown' => round($cumulativePnl - $highWaterMark, 6),
            'profit_at_new_peak' => round($profitAtNewPeakForYear, 6),
            'cumulative_pnl' => round($cumulativePnl, 6),
            'has_trades' => ($item['trades'] ?? 0) > 0,
        ];
    }

    $tableData = array_reverse($tableData);
?>

<div class="mb-3">
    <div class="form-check">
        <input class="form-check-input" type="checkbox" id="<?php echo e($tablePrefix ?? ''); ?>hideNoTradesYearly" checked>
        <label class="form-check-label text-dark" for="<?php echo e($tablePrefix ?? ''); ?>hideNoTradesYearly">
            <?php echo e(lang('Hide years with no trades')); ?>

        </label>
    </div>
</div>

<div class="alert alert-purple mb-3 text-dark" style="background-color: rgba(139, 92, 246, 0.1); border-color: rgba(139, 92, 246, 0.3);">
    <h6 class="mb-2"><strong><?php echo e(lang('Legend')); ?></strong></h6>
    <ul class="mb-0">
        <li><strong><?php echo e(lang('Profit:')); ?></strong> <?php echo e(lang('your profit/loss for that year only (not cumulative).')); ?></li>
        <li><strong><?php echo e(lang('Cumulative P&L:')); ?></strong> <?php echo e(lang('running total of yearly profit over time.')); ?></li>
        <li><strong><?php echo e(lang('Cumulative Drawdown:')); ?></strong> <?php echo e(lang('how far the cumulative P&L is below its previous best (peak). 0 means you are at a new peak; negative values mean you are in drawdown.')); ?></li>
        <li><strong><?php echo e(lang('Profit at New Peak:')); ?></strong> <?php echo e(lang('counts profit only when your cumulative P&L reaches a new all-time high (new peak). During drawdown periods, this stays 0 until losses are recovered.')); ?></li>
    </ul>
</div>

<div class="performance-table-scroll">
    <table id="<?php echo e($tablePrefix ?? ''); ?>yearlyTable"
           class="performance-datatable"
           data-table-type="yearly"
           data-load-more-label="<?php echo e(lang('Load more')); ?>"
           data-table-data='<?php echo json_encode($tableData, 15, 512) ?>'>
    </table>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\performance\yearly-table.blade.php ENDPATH**/ ?>