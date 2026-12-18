@php
    $hasExcelFile = $script->upload_path ? true : false;
    $hasDefaultPerformance = $script->default_performance ? true : false;
    
    // Extract metrics and config if available
    $metrics = null;
    $config = null;
    if ($hasDefaultPerformance && is_array($script->default_performance)) {
        $metrics = $script->default_performance['metrics'] ?? null;
        $config = $script->default_performance['config'] ?? null;
    }
@endphp

@if($hasExcelFile)
    {{-- Calculation Form --}}
    <div class="card border-purple mb-4" id="calculationCard">
        <div class="card-header text-white">
            <h5 class="mb-0">
                {{ lang('Calculate Performance') }}
            </h5>
            @if($script->backtest_data_updated_at)
            <small class="d-block mt-1 opacity-75 text-white-90">
                <i class="fas fa-clock me-1"></i>{{ lang('Data updated last') }} {{ $script->backtest_data_updated_at->format('M d, Y') }}
            </small>
            @endif
        </div>
        <div class="card-body">
            <p class="text-muted">{{ lang('Enter your order size and leverage to calculate performance metrics based on the uploaded trading data.') }}</p>
            
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">{{ lang('Order Size (USDT)') }} <span class="text-danger">*</span></label>
                    <input type="number" id="userOrderSize" class="form-control" 
                        value="{{ $script->order_size ?? 100 }}" 
                        placeholder="e.g. 100" step="0.01" min="0.01" required autocomplete="off" />
                    <small class="text-muted">{{ lang('Base amount for each trade') }}</small>
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ lang('Leverage') }} <span class="text-danger">*</span></label>
                    <input type="number" id="userLeverage" class="form-control" 
                        value="{{ $script->leverage ?? 1 }}" 
                        placeholder="e.g. 10" step="0.1" min="1" max="125" required autocomplete="off" />
                    <small class="text-muted">{{ lang('Multiplier applied to order size') }}</small>
                </div>
            </div>
            
            <div class="mt-3">
                @auth
                <button type="button" id="calculatePerformanceBtn" class="btn btn-primary ldp-btn-gradient">
                    <i class="fa fa-calculator me-2"></i>{{ lang('Recalculate Performance') }}
                </button>
                @else
                <button type="button" id="calculatePerformanceBtn" class="btn btn-primary ldp-btn-gradient" data-guest-action>
                    <i class="fa fa-calculator me-2"></i>{{ lang('Recalculate Performance') }}
                </button>
                @endauth
            </div>
            
            {{-- Loading Indicator --}}
            <div id="performanceLoading" class="alert mt-3 d-none">
                <div class="d-flex align-items-center">
                    <div class="spinner-border spinner-border-sm me-2" role="status">
                        <span class="visually-hidden">{{ lang('Loading...') }}</span>
                    </div>
                    <span>{{ lang('Calculating performance metrics...') }}</span>
                </div>
            </div>
            
            {{-- Error Display --}}
            <div id="performanceError" class="alert mt-3 d-none">
                <strong>{{ lang('Error:') }}</strong>
                <span id="performanceErrorMessage"></span>
            </div>
        </div>
    </div>
    
    {{-- Hidden input to store file path for JavaScript --}}
    <input type="hidden" id="scriptFilePath" value="{{ $script->upload_path }}" />

    @if($hasDefaultPerformance && $metrics)
        {{-- Performance Results (Server-Side Rendered) --}}
        <div id="performanceResults" class="performance-metrics">
            {{-- Success Message --}}
            <div class="alert performance-success-alert mb-4">
                <i class="fa fa-check-circle me-2"></i>
                <strong>{{ lang('Performance metrics loaded!') }}</strong> 
                {{ lang('Based on Order Size:') }} {{ number_format($config['order_size'] ?? 0, 2) }} USDT 
                {{ lang('and Leverage:') }} {{ $config['leverage'] ?? 1 }}x
            </div>

            @php
                // Extract backtest date range from cumulative P&L data
                $backtestPeriod = '';
                if (isset($metrics['cumulative_pnl']) && count($metrics['cumulative_pnl']) > 0) {
                    $firstDate = $metrics['cumulative_pnl'][0]['date'];
                    $lastDate = $metrics['cumulative_pnl'][count($metrics['cumulative_pnl']) - 1]['date'];
                    $backtestPeriod = date('M d, Y', strtotime($firstDate)) . ' to ' . date('M d, Y', strtotime($lastDate));
                }
            @endphp

            {{-- Main Title --}}
            <div class="mb-4">
                <h4 class="fw-bold mb-1 text-dark">{{ lang('Strategy Metrics') }}</h4>
                @if($backtestPeriod)
                <p class="text-muted mb-0">
                    <i class="fa-solid fa-calendar-alt me-2"></i>{{ lang('Based on backtests from') }} {{ $backtestPeriod }}
                </p>
                @endif
            </div>

            @include('scripts.partials.performance.basic-info', ['metrics' => $metrics, 'config' => $config])
            @include('scripts.partials.performance.trade-stats', ['metrics' => $metrics])
            @include('scripts.partials.performance.profit-loss', ['metrics' => $metrics, 'config' => $config])
            @include('scripts.partials.performance.capital-analysis', ['metrics' => $metrics, 'config' => $config])
            @include('scripts.partials.performance.streak-info', ['metrics' => $metrics])
            @include('scripts.partials.performance.charts', ['metrics' => $metrics])
            @include('scripts.partials.performance.breakdown-tables', ['metrics' => $metrics])
        </div>
        
        {{-- Hidden input to store metrics data for charts (JS only needs this for Chart.js) --}}
        <input type="hidden" id="performanceMetricsData" value="{{ json_encode($metrics) }}" />
    @else
        {{-- No default performance data yet --}}
        <div id="performanceResults" class="performance-metrics d-none">
            {{-- Results will be dynamically inserted here by JavaScript --}}
        </div>
    @endif
    
@else
    {{-- No Excel file --}}
    <div class="empty-state">
        <i class="fa-regular fa-chart-bar"></i>
        <p>{{ lang('No trading data file available for this script.') }}</p>
        <p class="text-muted">{{ lang('The admin needs to upload a trading data file to enable performance analysis.') }}</p>
    </div>
@endif
