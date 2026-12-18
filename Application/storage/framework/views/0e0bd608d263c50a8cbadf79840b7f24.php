<?php
    $tradeBreakdown = $metrics['trade_breakdown'] ?? [];

    $formatDateTime = function (?string $value): string {
        if (empty($value)) return '-';
        try {
            $dt = \Carbon\Carbon::parse($value);
            return $dt->format($dt->format('H:i:s') === '00:00:00' ? 'M d, Y' : 'M d, Y H:i');
        } catch (\Throwable $e) {
            return '-';
        }
    };

    $chronologicalTrades = $tradeBreakdown;
    usort($chronologicalTrades, function (array $left, array $right): int {
        $leftDate = $left['exit']['date'] ?? $left['entry']['date'] ?? null;
        $rightDate = $right['exit']['date'] ?? $right['entry']['date'] ?? null;
        $leftTs = $leftDate ? strtotime($leftDate) : 0;
        $rightTs = $rightDate ? strtotime($rightDate) : 0;
        if ($leftTs === $rightTs) {
            return ((int) ($left['trade_number'] ?? 0)) <=> ((int) ($right['trade_number'] ?? 0));
        }
        return $leftTs <=> $rightTs;
    });

    $tableData = [];
    $highWaterMark = 0.0;
    $runningCumulativePnl = 0.0;

    foreach ($chronologicalTrades as $trade) {
        $tradeNumber = $trade['trade_number'] ?? '';
        $direction = $trade['direction'] ?? '-';
        $netPnl = (float) ($trade['net_pnl_usdt'] ?? 0);
        $runningCumulativePnl = round($runningCumulativePnl + $netPnl, 2);

        $profitAtNewPeak = 0.0;
        if ($runningCumulativePnl > $highWaterMark) {
            $profitAtNewPeak = round($runningCumulativePnl - $highWaterMark, 2);
            $highWaterMark = $runningCumulativePnl;
        }
        $cumulativeDrawdown = round($runningCumulativePnl - $highWaterMark, 2);

        $entry = $trade['entry'] ?? [];
        $exit = $trade['exit'] ?? [];

        $positionQty = '';
        $positionValue = $trade['position_size_value'] ?? null;
        if ($trade['position_size_qty'] ?? null) {
            $qty = number_format((float) $trade['position_size_qty'], 8, '.', ',');
            $qty = rtrim(rtrim($qty, '0'), '.');
            $positionQty = $qty;
            if ($positionValue !== null && $positionValue !== '') {
                $positionQty .= ' (' . number_format((float) $positionValue, 2, '.', ',') . ' USDT)';
            }
        }

        // A trade with no exit date or an "Open" exit label is still open.
        // Render it as a single row instead of an Entry/Exit pair.
        $isOpenTrade = empty($exit['date'] ?? null)
            || strtolower(trim((string) ($exit['signal'] ?? ''))) === 'open';

        if ($isOpenTrade) {
            $openSignal = $direction !== '-' ? $direction : ($entry['signal'] ?? '-');

            $tableData[] = [
                'trade_number' => $tradeNumber,
                'type' => 'Open',
                'date_time' => $formatDateTime($entry['date'] ?? null),
                'signal' => $openSignal,
                'exchange' => $trade['execution_scope_label'] ?? null,
                'price' => $entry['price'] !== null && $entry['price'] !== '' ? (float) $entry['price'] : null,
                'position_size' => $positionQty,
                'net_pnl_usdt' => round((float) ($trade['net_pnl_usdt'] ?? 0), 6),
                'cumulative_drawdown_usdt' => $cumulativeDrawdown,
                'profit_at_new_peak_usdt' => $profitAtNewPeak,
                'cumulative_pnl_usdt' => $runningCumulativePnl,
                '_sort_date' => $entry['date'] ?? '',
                '_sort_price' => $entry['price'] !== null && $entry['price'] !== '' ? (float) $entry['price'] : null,
                '_sort_signal' => $openSignal,
                '_pair_order' => 1,
            ];

            continue;
        }

        $sortDate = $exit['date'] ?? ($entry['date'] ?? '');
        $sortPrice = $exit['price'] !== null && $exit['price'] !== '' ? (float) $exit['price'] : null;
        $sortSignal = $exit['signal'] ?? '-';

        $tableData[] = [
            'trade_number' => $tradeNumber,
            'type' => 'Exit',
            'date_time' => $formatDateTime($exit['date'] ?? null),
            'signal' => $exit['signal'] ?? '-',
            'exchange' => $trade['execution_scope_label'] ?? null,
            'price' => $exit['price'] !== null && $exit['price'] !== '' ? (float) $exit['price'] : null,
            'position_size' => $positionQty,
            'net_pnl_usdt' => round((float) ($trade['net_pnl_usdt'] ?? 0), 6),
            'cumulative_drawdown_usdt' => $cumulativeDrawdown,
            'profit_at_new_peak_usdt' => $profitAtNewPeak,
            'cumulative_pnl_usdt' => $runningCumulativePnl,
            '_sort_date' => $sortDate,
            '_sort_price' => $sortPrice,
            '_sort_signal' => $sortSignal,
            '_pair_order' => 0,
        ];

        $tableData[] = [
            'trade_number' => $tradeNumber,
            'type' => 'Entry',
            'date_time' => $formatDateTime($entry['date'] ?? null),
            'signal' => $entry['signal'] ?? '-',
            'exchange' => $trade['execution_scope_label'] ?? null,
            'price' => $entry['price'] !== null && $entry['price'] !== '' ? (float) $entry['price'] : null,
            'position_size' => $positionQty,
            'net_pnl_usdt' => round((float) ($trade['net_pnl_usdt'] ?? 0), 6),
            'cumulative_drawdown_usdt' => $cumulativeDrawdown,
            'profit_at_new_peak_usdt' => $profitAtNewPeak,
            'cumulative_pnl_usdt' => $runningCumulativePnl,
            '_sort_date' => $sortDate,
            '_sort_price' => $sortPrice,
            '_sort_signal' => $sortSignal,
            '_pair_order' => 1,
        ];
    }
?>

<div class="alert alert-purple mb-3 text-dark" style="background-color: rgba(139, 92, 246, 0.1); border-color: rgba(139, 92, 246, 0.3);">
    <h6 class="mb-2"><strong><?php echo e(lang('Legend')); ?></strong></h6>
    <ul class="mb-0">
        <li><strong><?php echo e(lang('Net P&L:')); ?></strong> <?php echo e(lang('your profit/loss for that trade.')); ?></li>
        <li><strong><?php echo e(lang('Cumulative P&L:')); ?></strong> <?php echo e(lang('running total of Net P&L over time.')); ?></li>
        <li><strong><?php echo e(lang('Cumulative Drawdown:')); ?></strong> <?php echo e(lang('how far the cumulative P&L is below its previous best (peak). 0 means you are at a new peak; negative values mean you are in drawdown.')); ?></li>
        <li><strong><?php echo e(lang('Profit at New Peak:')); ?></strong> <?php echo e(lang('counts profit only when your cumulative P&L reaches a new all-time high (new peak). During drawdown periods, this stays 0 until losses are recovered.')); ?></li>
    </ul>
</div>

<div class="performance-table-scroll">
    <table id="<?php echo e($tablePrefix ?? ''); ?>peakDrawdownTable"
           class="performance-datatable"
           data-table-type="peak-drawdown"
           data-load-more-label="<?php echo e(lang('Load more')); ?>"
           data-table-data='<?php echo json_encode($tableData, 15, 512) ?>'>
    </table>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\performance\peak-drawdown-table.blade.php ENDPATH**/ ?>