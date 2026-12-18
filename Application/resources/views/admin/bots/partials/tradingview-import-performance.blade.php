@if (($tradingViewPerformance['has_data'] ?? false))
    @php
        $metric = $tradingViewPerformance;

        $formatSignedMoney = static function ($value): string {
            $value = (float) $value;

            return ($value > 0 ? '+' : '')
                . number_format($value, 2)
                . ' USDT';
        };

        $formatPrice = static function ($value): string {
            $formatted = number_format((float) $value, 8, '.', '');

            return rtrim(rtrim($formatted, '0'), '.');
        };
    @endphp

    {{-- Same metric presentation language used by Admin > Scripts > Edit/Create. --}}
    <div class="alert alert-success mt-4" id="tradingViewCalculatedMetrics">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <h6 class="alert-heading mb-0">
                <i class="fas fa-chart-line me-2"></i>
                {{ admin_lang('Calculated TradingView Performance Metrics') }}
            </h6>

            <span class="badge bg-success">
                {{ number_format($metric['total_trades']) }} {{ admin_lang('Imported Trades') }}
            </span>
        </div>

        <div class="row g-3">
            <div class="col-xl-3 col-md-4 col-sm-6">
                <div class="border-start border-3 border-primary ps-3">
                    <small class="text-muted d-block">{{ admin_lang('Total Trades') }}</small>
                    <strong class="fs-5">{{ number_format($metric['total_trades']) }}</strong>
                </div>
            </div>

            <div class="col-xl-3 col-md-4 col-sm-6">
                <div class="border-start border-3 border-success ps-3">
                    <small class="text-muted d-block">{{ admin_lang('Wins') }}</small>
                    <strong class="fs-5 text-success">{{ number_format($metric['wins']) }}</strong>
                </div>
            </div>

            <div class="col-xl-3 col-md-4 col-sm-6">
                <div class="border-start border-3 border-danger ps-3">
                    <small class="text-muted d-block">{{ admin_lang('Losses') }}</small>
                    <strong class="fs-5 text-danger">{{ number_format($metric['losses']) }}</strong>
                </div>
            </div>

            <div class="col-xl-3 col-md-4 col-sm-6">
                <div class="border-start border-3 border-info ps-3">
                    <small class="text-muted d-block">{{ admin_lang('Win Rate') }}</small>
                    <strong class="fs-5 text-info">{{ number_format($metric['win_rate'], 2) }}%</strong>
                </div>
            </div>

            <div class="col-xl-3 col-md-4 col-sm-6">
                <div class="border-start border-3 border-success ps-3">
                    <small class="text-muted d-block">{{ admin_lang('Net P&L') }}</small>
                    <strong class="fs-5 {{ $metric['total_pnl_usdt'] >= 0 ? 'text-success' : 'text-danger' }}">
                        {{ $formatSignedMoney($metric['total_pnl_usdt']) }}
                    </strong>
                </div>
            </div>

            <div class="col-xl-3 col-md-4 col-sm-6">
                <div class="border-start border-3 border-secondary ps-3">
                    <small class="text-muted d-block">{{ admin_lang('Avg P&L / Trade') }}</small>
                    <strong class="fs-5 {{ $metric['average_trade_pnl_usdt'] >= 0 ? 'text-success' : 'text-danger' }}">
                        {{ $formatSignedMoney($metric['average_trade_pnl_usdt']) }}
                    </strong>
                </div>
            </div>

            <div class="col-xl-3 col-md-4 col-sm-6">
                <div class="border-start border-3 border-primary ps-3">
                    <small class="text-muted d-block">{{ admin_lang('Profit Factor') }}</small>
                    <strong class="fs-5">
                        @if ($metric['profit_factor_infinite'])
                            &infin;
                        @elseif (!is_null($metric['profit_factor']))
                            {{ number_format($metric['profit_factor'], 4) }}
                        @else
                            N/A
                        @endif
                    </strong>
                </div>
            </div>

            <div class="col-xl-3 col-md-4 col-sm-6">
                <div class="border-start border-3 border-danger ps-3">
                    <small class="text-muted d-block">{{ admin_lang('Max Drawdown') }}</small>
                    <strong class="fs-5 text-danger">
                        {{ number_format($metric['max_drawdown_usdt'], 2) }} USDT
                    </strong>
                    <small class="text-muted d-block">
                        {{ !is_null($metric['max_drawdown_percent'])
                            ? number_format($metric['max_drawdown_percent'], 2) . '% of bot order size'
                            : 'N/A' }}
                    </small>
                </div>
            </div>

            <div class="col-xl-3 col-md-4 col-sm-6">
                <div class="border-start border-3 border-warning ps-3">
                    <small class="text-muted d-block">{{ admin_lang('Avg Trade Duration') }}</small>
                    <strong class="fs-5">
                        {{ !is_null($metric['average_trade_duration_days'])
                            ? number_format($metric['average_trade_duration_days'], 2) . ' days'
                            : 'N/A' }}
                    </strong>
                </div>
            </div>

            <div class="col-xl-3 col-md-4 col-sm-6">
                <div class="border-start border-3 border-secondary ps-3">
                    <small class="text-muted d-block">{{ admin_lang('Highest Holding Position') }}</small>
                    <strong class="fs-5">
                        {{ !is_null($metric['highest_holding_duration_days'])
                            ? number_format($metric['highest_holding_duration_days'], 2) . ' days'
                            : 'N/A' }}
                    </strong>
                </div>
            </div>

            <div class="col-xl-3 col-md-4 col-sm-6">
                <div class="border-start border-3 border-success ps-3">
                    <small class="text-muted d-block">{{ admin_lang('Best Trade') }}</small>
                    <strong class="fs-5 text-success">
                        {{ !is_null($metric['best_trade_usdt'])
                            ? $formatSignedMoney($metric['best_trade_usdt'])
                            : 'N/A' }}
                    </strong>
                </div>
            </div>

            <div class="col-xl-3 col-md-4 col-sm-6">
                <div class="border-start border-3 border-danger ps-3">
                    <small class="text-muted d-block">{{ admin_lang('Worst Trade') }}</small>
                    <strong class="fs-5 text-danger">
                        {{ !is_null($metric['worst_trade_usdt'])
                            ? $formatSignedMoney($metric['worst_trade_usdt'])
                            : 'N/A' }}
                    </strong>
                </div>
            </div>
        </div>

        <div class="mt-3 pt-3 border-top">
            <small class="text-muted">
                <i class="fas fa-info-circle me-1"></i>
                {{ admin_lang('These metrics are calculated from the imported TradingView history only. Real Tradeless bot trades are intentionally excluded from this admin verification panel; the public Marketplace performance can include both.') }}

                @if (($metric['breakeven'] ?? 0) > 0)
                    {{ admin_lang('Breakeven trades:') }} {{ number_format($metric['breakeven']) }}.
                @endif
            </small>
        </div>
    </div>

    <div class="card custom-card mt-4" id="tradingViewImportedPositionsPreview">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="card-title mb-0">
                <i class="fas fa-table me-2"></i>
                {{ admin_lang('Imported TradingView Positions') }}
            </h5>

            <span class="text-muted small">
                {{ admin_lang('Showing latest') }}
                {{ number_format($metric['preview_count']) }}
                {{ admin_lang('of') }}
                {{ number_format($metric['total_trades']) }}
            </span>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 460px; overflow-y: auto;">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th class="ps-3">{{ admin_lang('Trade #') }}</th>
                            <th>{{ admin_lang('Direction') }}</th>
                            <th>{{ admin_lang('Entry') }}</th>
                            <th>{{ admin_lang('Exit') }}</th>
                            <th class="text-end">{{ admin_lang('Net P&L') }}</th>
                            <th class="text-end pe-3">{{ admin_lang('Net P&L %') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($metric['preview_trades'] as $trade)
                            @php
                                $isProfit = (float) $trade['net_pnl_usdt'] >= 0;
                                $isLong = strtolower((string) $trade['direction']) === 'long';
                            @endphp
                            <tr>
                                <td class="ps-3 fw-semibold">
                                    #{{ $trade['source_trade_number'] }}
                                </td>

                                <td>
                                    <span class="badge {{ $isLong ? 'bg-success' : 'bg-danger' }}">
                                        {{ ucfirst($trade['direction']) }}
                                    </span>
                                </td>

                                <td>
                                    <strong>{{ $formatPrice($trade['entry_price']) }}</strong>
                                    <small class="text-muted d-block">
                                        {{ $trade['entry_at']?->format('M d, Y H:i') ?: '-' }}
                                    </small>
                                    @if (!empty($trade['entry_signal']))
                                        <small class="text-muted d-block">
                                            {{ $trade['entry_signal'] }}
                                        </small>
                                    @endif
                                </td>

                                <td>
                                    <strong>{{ $formatPrice($trade['exit_price']) }}</strong>
                                    <small class="text-muted d-block">
                                        {{ $trade['exit_at']?->format('M d, Y H:i') ?: '-' }}
                                    </small>
                                    @if (!empty($trade['exit_signal']))
                                        <small class="text-muted d-block">
                                            {{ $trade['exit_signal'] }}
                                        </small>
                                    @endif
                                </td>

                                <td class="text-end fw-semibold {{ $isProfit ? 'text-success' : 'text-danger' }}">
                                    {{ $formatSignedMoney($trade['net_pnl_usdt']) }}
                                </td>

                                <td class="text-end pe-3 {{ $isProfit ? 'text-success' : 'text-danger' }}">
                                    {{ !is_null($trade['net_pnl_percent'])
                                        ? number_format($trade['net_pnl_percent'], 2) . '%'
                                        : '-' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if ($metric['total_trades'] > $metric['preview_count'])
            <div class="card-footer text-muted small">
                <i class="fas fa-info-circle me-1"></i>
                {{ admin_lang('The summary metrics above use every imported trade. The table is limited to the latest records to keep the edit page responsive.') }}
            </div>
        @endif
    </div>
@endif