@php
    $tradeBreakdown = $metrics['trade_breakdown'] ?? [];
    $orderSize = (float) ($metrics['order_size'] ?? 0);
    $initialTradeRows = 50;
    $totalTradeRows = count($tradeBreakdown);
    $hasLazyLoad = $totalTradeRows > $initialTradeRows;

    $formatDateTime = function (?string $value): string {
        if (empty($value)) {
            return '-';
        }

        try {
            $dt = \Carbon\Carbon::parse($value);
            return $dt->format($dt->format('H:i:s') === '00:00:00' ? 'M d, Y' : 'M d, Y H:i');
        } catch (\Throwable $e) {
            return '-';
        }
    };

    $formatNumber = function ($value, int $maxDecimals = 3): string {
        if ($value === null || $value === '') {
            return '-';
        }

        $formatted = number_format((float) $value, $maxDecimals, '.', ',');
        return rtrim(rtrim($formatted, '0'), '.');
    };

    $formatFixedNumber = function ($value, int $decimals = 2): string {
        if ($value === null || $value === '') {
            return '-';
        }

        return number_format((float) $value, $decimals, '.', ',');
    };

    $formatRoundedUpFixedNumber = function ($value, int $decimals = 2): string {
        if ($value === null || $value === '') {
            return '-';
        }

        $numeric = (float) $value;
        $factor = 10 ** $decimals;

        if ($numeric > 0) {
            $numeric = ceil(($numeric * $factor) - 1e-9) / $factor;
        } elseif ($numeric < 0) {
            $numeric = floor(($numeric * $factor) + 1e-9) / $factor;
        } else {
            $numeric = 0.0;
        }

        return number_format($numeric, $decimals, '.', ',');
    };

    $formatAdaptiveFixedNumber = function ($value, int $defaultDecimals = 2, int $maxDecimals = 6): string {
        if ($value === null || $value === '') {
            return '-';
        }

        $numeric = (float) $value;
        if (abs($numeric) < 1e-9) {
            return number_format(0, $defaultDecimals, '.', ',');
        }

        if (abs($numeric) >= (10 ** (-$defaultDecimals))) {
            return number_format($numeric, $defaultDecimals, '.', ',');
        }

        $formatted = number_format($numeric, $maxDecimals, '.', ',');
        return rtrim(rtrim($formatted, '0'), '.');
    };

    $formatPercent = function ($value, bool $signed = false): string {
        if ($value === null || $value === '') {
            return '-';
        }

        $numeric = (float) $value;
        $prefix = $signed && $numeric > 0 ? '+' : '';
        $formatted = abs($numeric) >= 0.01 || abs($numeric) < 1e-9
            ? number_format($numeric, 2)
            : rtrim(rtrim(number_format($numeric, 6), '0'), '.');

        return $prefix . $formatted . '%';
    };

    $buildTradeKey = function (array $trade): string {
        return implode('|', [
            $trade['trade_number'] ?? '',
            $trade['exit']['date'] ?? '',
            $trade['entry']['date'] ?? '',
            $trade['exit']['signal'] ?? '',
            $trade['entry']['signal'] ?? '',
        ]);
    };

    $chronologicalTrades = $tradeBreakdown;
    usort($chronologicalTrades, function (array $left, array $right): int {
        $leftDate = $left['exit']['date'] ?? $left['entry']['date'] ?? null;
        $rightDate = $right['exit']['date'] ?? $right['entry']['date'] ?? null;

        $leftTimestamp = $leftDate ? strtotime((string) $leftDate) : 0;
        $rightTimestamp = $rightDate ? strtotime((string) $rightDate) : 0;

        if ($leftTimestamp === $rightTimestamp) {
            return ((int) ($left['trade_number'] ?? 0)) <=> ((int) ($right['trade_number'] ?? 0));
        }

        return $leftTimestamp <=> $rightTimestamp;
    });

    $tradeDerivedMetrics = [];
    $highWaterMark = 0.0;
    $displayCumulativePnlUsdt = 0.0;

    foreach ($chronologicalTrades as $chronologicalTrade) {
        $tradeKey = $buildTradeKey($chronologicalTrade);
        $hasExactTradeMetrics =
            array_key_exists('display_cumulative_pnl_usdt', $chronologicalTrade) ||
            array_key_exists('cumulative_drawdown_usdt', $chronologicalTrade) ||
            array_key_exists('profit_at_new_peak_usdt', $chronologicalTrade);

        if ($hasExactTradeMetrics) {
            $exactCumulativePnlUsdt = $chronologicalTrade['display_cumulative_pnl_usdt'] ?? ($chronologicalTrade['cumulative_pnl_usdt'] ?? null);
            $exactCumulativeDrawdownUsdt = $chronologicalTrade['cumulative_drawdown_usdt'] ?? 0;
            $exactProfitAtNewPeakUsdt = $chronologicalTrade['profit_at_new_peak_usdt'] ?? 0;

            $tradeDerivedMetrics[$tradeKey] = [
                'cumulative_drawdown_usdt' => (float) $exactCumulativeDrawdownUsdt,
                'cumulative_drawdown_percent' => array_key_exists('cumulative_drawdown_percent', $chronologicalTrade)
                    ? $chronologicalTrade['cumulative_drawdown_percent']
                    : ($orderSize > 0 ? (((float) $exactCumulativeDrawdownUsdt / $orderSize) * 100) : null),
                'profit_at_new_peak_usdt' => (float) $exactProfitAtNewPeakUsdt,
                'profit_at_new_peak_percent' => array_key_exists('profit_at_new_peak_percent', $chronologicalTrade)
                    ? $chronologicalTrade['profit_at_new_peak_percent']
                    : ($orderSize > 0 ? (((float) $exactProfitAtNewPeakUsdt / $orderSize) * 100) : null),
                'display_cumulative_pnl_usdt' => $exactCumulativePnlUsdt,
                'display_cumulative_pnl_percent' => array_key_exists('display_cumulative_pnl_percent', $chronologicalTrade)
                    ? $chronologicalTrade['display_cumulative_pnl_percent']
                    : ($chronologicalTrade['cumulative_pnl_percent'] ?? ($orderSize > 0 && $exactCumulativePnlUsdt !== null ? (((float) $exactCumulativePnlUsdt / $orderSize) * 100) : null)),
            ];

            continue;
        }

        $netPnlUsdt = round((float) ($chronologicalTrade['net_pnl_usdt'] ?? 0), 2);
        $displayCumulativePnlUsdt = round($displayCumulativePnlUsdt + $netPnlUsdt, 2);
        $profitAtNewPeakUsdt = 0.0;

        if ($displayCumulativePnlUsdt > $highWaterMark) {
            $profitAtNewPeakUsdt = round($displayCumulativePnlUsdt - $highWaterMark, 2);
            $highWaterMark = $displayCumulativePnlUsdt;
        }

        $cumulativeDrawdownUsdt = round($displayCumulativePnlUsdt - $highWaterMark, 2);

        $tradeDerivedMetrics[$tradeKey] = [
            'cumulative_drawdown_usdt' => $cumulativeDrawdownUsdt,
            'cumulative_drawdown_percent' => $orderSize > 0 ? ($cumulativeDrawdownUsdt / $orderSize) * 100 : null,
            'profit_at_new_peak_usdt' => $profitAtNewPeakUsdt,
            'profit_at_new_peak_percent' => $orderSize > 0 ? ($profitAtNewPeakUsdt / $orderSize) * 100 : null,
            'display_cumulative_pnl_usdt' => $displayCumulativePnlUsdt,
            'display_cumulative_pnl_percent' => $orderSize > 0 ? ($displayCumulativePnlUsdt / $orderSize) * 100 : null,
        ];
    }
@endphp

@if(!empty($tradeBreakdown))
<div class="table-responsive performance-table-scroll">
    <table class="table table-hover table-sm performance-table trade-breakdown-table" id="tradeBreakdownTable">
        <thead class="table-light sticky-top">
            <tr>
                <th class="text-nowrap">{{ lang('Trade #') }} ↓</th>
                <th class="text-nowrap">{{ lang('Type') }}</th>
                <th class="text-nowrap">{{ lang('Date and time') }}</th>
                <th class="text-nowrap">{{ lang('Signal') }}</th>
                <th class="text-end text-nowrap">{{ lang('Price') }}</th>
                <th class="text-end text-nowrap">{{ lang('Position size') }}</th>
                <th class="text-end text-nowrap">{{ lang('Net P&L') }}</th>
                <th class="text-end text-nowrap" title="{{ lang('Measured from the previous cumulative P&L peak. Example: a +0.02 peak followed by -0.32 cumulative P&L equals -0.34 drawdown.') }}">{{ lang('Cumulative Drawdown') }}</th>
                <th class="text-end text-nowrap" title="{{ lang('Profit counted only when cumulative P&L reaches a new all-time high.') }}">{{ lang('Profit at New Peak') }}</th>
                <th class="text-end text-nowrap">{{ lang('Cumulative P&L') }}</th>
            </tr>
        </thead>
        @foreach($tradeBreakdown as $tradeIndex => $trade)
            @php
                $tradeMetrics = $tradeDerivedMetrics[$buildTradeKey($trade)] ?? [];
                $direction = $trade['direction'] ?? '-';
                $directionClass = $direction === 'Short' ? 'bot-direction-short' : 'bot-direction-long';
                $netPnl = $trade['net_pnl_usdt'] ?? null;
                $netClass = $netPnl > 0 ? 'text-success' : ($netPnl < 0 ? 'text-danger' : 'text-white');
                $cumulativeDrawdown = (float) ($tradeMetrics['cumulative_drawdown_usdt'] ?? 0);
                $cumulativeDrawdownClass = abs($cumulativeDrawdown) < 0.01 ? 'text-white' : 'text-warning';
                $profitAtNewPeak = (float) ($tradeMetrics['profit_at_new_peak_usdt'] ?? 0);
                $profitAtNewPeakClass = $profitAtNewPeak > 0 ? 'text-success' : 'text-white';
                $cumulative = $tradeMetrics['display_cumulative_pnl_usdt'] ?? ($trade['cumulative_pnl_usdt'] ?? null);
                $cumulativeClass = $cumulative > 0 ? 'text-success' : ($cumulative < 0 ? 'text-danger' : 'text-white');
                $entry = $trade['entry'] ?? [];
                $exit = $trade['exit'] ?? [];
                $positionQtyText = $formatNumber($trade['position_size_qty'] ?? null, 8);
                $positionValueText = $formatRoundedUpFixedNumber($trade['position_size_value'] ?? null, 2);
                $netPnlUsdtText = $formatAdaptiveFixedNumber($trade['net_pnl_usdt'] ?? null, 2, 6);
                $netPnlPercentText = $formatPercent($trade['net_pnl_percent'] ?? null, true);
                $cumulativeDrawdownUsdtText = $formatAdaptiveFixedNumber($cumulativeDrawdown, 2, 6);
                $cumulativeDrawdownPercentText = $formatPercent($tradeMetrics['cumulative_drawdown_percent'] ?? null);
                $profitAtNewPeakUsdtText = $formatAdaptiveFixedNumber($profitAtNewPeak, 2, 6);
                $profitAtNewPeakPercentText = $formatPercent($tradeMetrics['profit_at_new_peak_percent'] ?? null);
                $cumulativePnlUsdtText = $formatAdaptiveFixedNumber($cumulative, 2, 6);
                $cumulativePnlPercentText = $formatPercent($tradeMetrics['display_cumulative_pnl_percent'] ?? ($trade['cumulative_pnl_percent'] ?? null));
                $isHiddenByLazyLoad = $hasLazyLoad && $tradeIndex >= $initialTradeRows;
                $lazyRowClass = $isHiddenByLazyLoad ? 'trade-lazy-row d-none' : '';
                $groupClass = $isHiddenByLazyLoad ? 'trade-breakdown-group trade-lazy-group' : 'trade-breakdown-group';
            @endphp
        <tbody class="{{ $groupClass }}" data-trade-index="{{ $tradeIndex }}">
                <tr class="trade-breakdown-exit {{ $lazyRowClass }}" data-trade-index="{{ $tradeIndex }}">
                    <td rowspan="2" class="align-middle text-nowrap">
                        <span class="fw-semibold text-nowrap">{{ $trade['trade_number'] ?? '-' }}</span>
                        <span class="bot-direction-badge {{ $directionClass }}">{{ $direction }}</span>
                    </td>
                    <td class="text-nowrap">Exit</td>
                    <td class="text-nowrap">{{ $formatDateTime($exit['date'] ?? null) }}</td>
                    <td class="text-nowrap">{{ $exit['signal'] ?? '-' }}</td>
                    <td class="text-end text-nowrap">
                        {{ $formatNumber($exit['price'] ?? null) }}
                        <span class="text-muted ldp-tiny">USDT</span>
                    </td>
                    <td rowspan="2" class="text-end align-middle text-nowrap">
                        <span>{{ $positionQtyText }}</span>
                        @if($positionValueText !== '-')
                            <span class="text-muted ldp-tiny">({{ $positionValueText }} USDT)</span>
                        @endif
                    </td>
                    <td rowspan="2" class="text-end align-middle text-nowrap {{ $netClass }}">
                        <span>{{ $netPnlUsdtText }} <span class="ldp-tiny">USDT</span></span>
                        @if($netPnlPercentText !== '-')
                            <span class="ldp-tiny">({{ $netPnlPercentText }})</span>
                        @endif
                    </td>
                    <td rowspan="2" class="text-end align-middle text-nowrap {{ $cumulativeDrawdownClass }}">
                        @if(abs($cumulativeDrawdown) < 0.01)
                            <span class="performance-placeholder text-white">-</span>
                        @else
                            <span>{{ $cumulativeDrawdownUsdtText }} <span class="ldp-tiny">USDT</span></span>
                            @if($cumulativeDrawdownPercentText !== '-')
                                <span class="ldp-tiny">({{ $cumulativeDrawdownPercentText }})</span>
                            @endif
                        @endif
                    </td>
                    <td rowspan="2" class="text-end align-middle text-nowrap {{ $profitAtNewPeakClass }}">
                        @if($profitAtNewPeak > 0)
                            <span>{{ $profitAtNewPeakUsdtText }} <span class="ldp-tiny">USDT</span></span>
                            @if($profitAtNewPeakPercentText !== '-')
                                <span class="ldp-tiny">({{ $profitAtNewPeakPercentText }})</span>
                            @endif
                        @else
                            <span class="performance-placeholder text-white">-</span>
                        @endif
                    </td>
                    <td rowspan="2" class="text-end align-middle text-nowrap {{ $cumulativeClass }}">
                        <span>{{ $cumulativePnlUsdtText }} <span class="ldp-tiny">USDT</span></span>
                        @if($cumulativePnlPercentText !== '-')
                            <span class="ldp-tiny">({{ $cumulativePnlPercentText }})</span>
                        @endif
                    </td>
                </tr>
                <tr class="trade-breakdown-entry {{ $lazyRowClass }}" data-trade-index="{{ $tradeIndex }}">
                    <td class="text-nowrap">Entry</td>
                    <td class="text-nowrap">{{ $formatDateTime($entry['date'] ?? null) }}</td>
                    <td class="text-nowrap">{{ $entry['signal'] ?? '-' }}</td>
                    <td class="text-end text-nowrap">
                        {{ $formatNumber($entry['price'] ?? null) }}
                        <span class="text-muted ldp-tiny">USDT</span>
                    </td>
                </tr>
        </tbody>
        @endforeach
        @if($hasLazyLoad)
            @php
                $tableConfig = [
                    'tableId' => 'tradeBreakdownTable',
                    'loadMoreBtnId' => 'tradeLoadMoreBtn',
                    'loadMoreRowId' => 'tradeLoadMoreRow',
                    'initialRows' => $initialTradeRows,
                    'loadIncrement' => 50,
                    'totalRows' => $totalTradeRows,
                    'mode' => 'trade-breakdown'
                ];
            @endphp
        <tbody>
            <tr id="tradeLoadMoreRow" data-table-config='@json($tableConfig)'>
                <td colspan="10" class="text-center py-3">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary ldp-btn-gradient"
                        id="tradeLoadMoreBtn"
                    >
                        <i class="fa fa-chevron-down me-2"></i>{{ lang('Load More') }}
                    </button>
                </td>
            </tr>
        </tbody>
        @endif
    </table>
</div>
@endif
