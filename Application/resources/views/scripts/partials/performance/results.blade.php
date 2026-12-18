{{-- Success Message --}}
<div class="alert performance-success-alert mb-4">
    <i class="fa fa-check-circle me-2"></i>
    <strong>{{ lang('Performance metrics loaded!') }}</strong> 
    {{ lang('Based on Order Size:') }} {{ number_format($config['order_size'] ?? 0, 2) }} USDT 
    {{ lang('and Leverage:') }} {{ $config['leverage'] ?? 1 }}x
    @if(!empty($metrics['backtest_from_date']) && !empty($metrics['backtest_to_date']))
        <div class="mt-2 ldp-tiny">
            <span>{{ lang('Based on backtests from') }}</span>
            <span>{{ $metrics['backtest_from_date'] }}</span>
            <span>{{ lang('to') }}</span>
            <span>{{ $metrics['backtest_to_date'] }}</span>
        </div>
    @endif
</div>

@include('scripts.partials.performance.basic-info', ['metrics' => $metrics, 'config' => $config])
@include('scripts.partials.performance.trade-stats', ['metrics' => $metrics])
@include('scripts.partials.performance.profit-loss', ['metrics' => $metrics, 'config' => $config])
@include('scripts.partials.performance.capital-analysis', ['metrics' => $metrics, 'config' => $config])
@include('scripts.partials.performance.streak-info', ['metrics' => $metrics])
@include('scripts.partials.performance.charts', ['metrics' => $metrics])
@include('scripts.partials.performance.breakdown-tables', ['metrics' => $metrics])
