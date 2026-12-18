@php
    $monthlyBreakdown = $metrics['monthly_breakdown'] ?? [];
    $tableData = [];
    $cumulativePnl = 0.0;
    $highWaterMark = 0.0;

    foreach ($monthlyBreakdown as $item) {
        $profit = (float) ($item['profit'] ?? 0);
        $cumulativePnl += $profit;

        $profitAtNewPeakForMonth = 0.0;
        if ($cumulativePnl > $highWaterMark) {
            $profitAtNewPeakForMonth = $cumulativePnl - $highWaterMark;
            $highWaterMark = $cumulativePnl;
        }

        $tableData[] = [
            'month' => date('M Y', strtotime($item['month'] . '-01')),
            'month_sort' => $item['month'],
            'trades' => (int) ($item['trades'] ?? 0),
            'wins' => (int) ($item['wins'] ?? 0),
            'losses' => (int) ($item['losses'] ?? 0),
            'win_rate' => (float) ($item['win_rate'] ?? 0),
            'profit' => round($profit, 6),
            'cumulative_drawdown' => round($cumulativePnl - $highWaterMark, 6),
            'profit_at_new_peak' => round($profitAtNewPeakForMonth, 6),
            'cumulative_pnl' => round($cumulativePnl, 6),
            'has_trades' => ($item['trades'] ?? 0) > 0,
        ];
    }

    $tableData = array_reverse($tableData);
@endphp

<div class="mb-3">
    <div class="form-check">
        <input class="form-check-input" type="checkbox" id="{{ $tablePrefix ?? '' }}hideNoTradesMonthly" checked>
        <label class="form-check-label text-dark" for="{{ $tablePrefix ?? '' }}hideNoTradesMonthly">
            {{ lang('Hide months with no trades') }}
        </label>
    </div>
</div>

<div class="alert alert-purple mb-3 text-dark" style="background-color: rgba(139, 92, 246, 0.1); border-color: rgba(139, 92, 246, 0.3);">
    <h6 class="mb-2"><strong>{{ lang('Legend') }}</strong></h6>
    <ul class="mb-0">
        <li><strong>{{ lang('Profit:') }}</strong> {{ lang('your profit/loss for that month only (not cumulative).') }}</li>
        <li><strong>{{ lang('Cumulative P&L:') }}</strong> {{ lang('running total of monthly profit over time.') }}</li>
        <li><strong>{{ lang('Cumulative Drawdown:') }}</strong> {{ lang('how far the cumulative P&L is below its previous best (peak). 0 means you are at a new peak; negative values mean you are in drawdown.') }}</li>
        <li><strong>{{ lang('Profit at New Peak:') }}</strong> {{ lang('counts profit only when your cumulative P&L reaches a new all-time high (new peak). During drawdown periods, this stays 0 until losses are recovered.') }}</li>
    </ul>
</div>

<div class="performance-table-scroll">
    <table id="{{ $tablePrefix ?? '' }}monthlyTable"
           class="performance-datatable"
           data-table-type="monthly"
           data-load-more-label="{{ lang('Load more') }}"
           data-table-data='@json($tableData)'>
    </table>
</div>
