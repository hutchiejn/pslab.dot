@php
    // Date range is now handled in performance-tab.blade.php
@endphp

<div class="performance-section mb-4">
    <div class="section-head">
        <div class="section-icon">
            <i class="fa-solid fa-info-circle fw-bold"></i>
        </div>
        <div>
            <p class="section-title">{{ lang('Basic Information') }}</p>
            <p class="section-sub">{{ lang('Core backtest configuration') }}</p>
        </div>
    </div>
    <div class="row row-cols-1 row-cols-md-2 row-cols-lg-4 g-3 mt-3">
        <div class="col">
            <div class="metric-card" data-tone="info">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Rows processed') }}</div>
                    <span class="metric-value color-info">{{ number_format($metrics['rows_processed'] ?? 0) }}</span>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="violet">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Order Size') }}</div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-violet">{{ number_format($config['order_size'] ?? 0, 2) }}</span>
                        <span class="metric-unit">USDT</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="warn">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Leverage') }}</div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-warn">{{ $config['leverage'] ?? 1 }}</span>
                        <span class="metric-unit">x</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="info">
                <div class="metric-card-content">
                    <div class="metric-label">{{ lang('Position Size') }}</div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-info">{{ number_format($metrics['position_size'] ?? 0, 2) }}</span>
                        <span class="metric-unit">USDT</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>










