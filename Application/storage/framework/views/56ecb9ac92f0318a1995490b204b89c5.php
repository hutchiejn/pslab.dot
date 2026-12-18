<?php
    // Date range is now handled in performance-tab.blade.php
?>

<div class="performance-section mb-4">
    <div class="section-head">
        <div class="section-icon">
            <i class="fa-solid fa-info-circle fw-bold"></i>
        </div>
        <div>
            <p class="section-title"><?php echo e(lang('Basic Information')); ?></p>
            <p class="section-sub"><?php echo e(lang('Core backtest configuration')); ?></p>
        </div>
    </div>
    <div class="row row-cols-1 row-cols-md-2 row-cols-lg-4 g-3 mt-3">
        <div class="col">
            <div class="metric-card" data-tone="info">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Rows processed')); ?></div>
                    <span class="metric-value color-info"><?php echo e(number_format($metrics['rows_processed'] ?? 0)); ?></span>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="violet">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Order Size')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-violet"><?php echo e(number_format($config['order_size'] ?? 0, 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="warn">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Leverage')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-warn"><?php echo e($config['leverage'] ?? 1); ?></span>
                        <span class="metric-unit">x</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="metric-card" data-tone="info">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Position Size')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-info"><?php echo e(number_format($metrics['position_size'] ?? 0, 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>










<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\performance\basic-info.blade.php ENDPATH**/ ?>