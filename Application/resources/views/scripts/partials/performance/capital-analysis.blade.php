@php
    $capitalBaseMultiplier = $metrics['capital_base_multiplier'] ?? 0;
    $orderSize = $config['order_size'] ?? 0;
    $leverage = $config['leverage'] ?? 1;
    $capitalNeeded = $metrics['capital_needed'] ?? 0;
    
    // Calculate the multiplier: Capital Needed / Order Size
    $multiplier = $orderSize > 0 ? $capitalNeeded / $orderSize : 0;
@endphp

<div class="performance-section mb-4">
    <div class="section-head">
        <div class="section-icon">
            <i class="fa-solid fa-chart-line fw-bold"></i>
        </div>
        <div>
            <p class="section-title">{{ lang('Capital Analysis') }}</p>
            <p class="section-sub">{{ lang('Survival buffer for drawdown') }}</p>
        </div>
    </div>
    <div class="row mt-3">
        <div class="col-12 col-md-6 col-lg-4">
            <div class="metric-card" data-tone="info">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Capital Needed') }}</div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-info">{{ number_format($capitalNeeded, 2) }}</span>
                        <span class="metric-unit">USDT</span>
                    </div>
                    <div class="metric-footer">{{ lang('Survival Buffer') }}</div>
                </div>
            </div>
        </div>
    </div>
    
    @if($orderSize > 0)
    <div class="row mt-3">
        <div class="col-12">
            <div class="alert alert-info mb-0">
                <i class="fa-solid fa-info-circle me-2"></i>
                <strong>{{ lang('Capital Requirement') }}:</strong> 
                {{ lang('At') }} <strong>{{ number_format($leverage, 0) }}×</strong> {{ lang('leverage, the strategy requires') }} <strong>{{ number_format($multiplier, 2) }}×</strong> {{ lang('the order size in capital') }} 
                (<strong>{{ number_format($orderSize, 2) }} USDT</strong> {{ lang('order size') }}) 
                {{ lang('to safely survive the drawdown') }}.
            </div>
        </div>
    </div>
    @endif
</div>

















