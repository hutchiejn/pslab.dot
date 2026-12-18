<?php
    $capitalBaseMultiplier = $metrics['capital_base_multiplier'] ?? 0;
    $orderSize = $config['order_size'] ?? 0;
    $leverage = $config['leverage'] ?? 1;
    $capitalNeeded = $metrics['capital_needed'] ?? 0;
    
    // Calculate the multiplier: Capital Needed / Order Size
    $multiplier = $orderSize > 0 ? $capitalNeeded / $orderSize : 0;
?>

<div class="performance-section mb-4">
    <div class="section-head">
        <div class="section-icon">
            <i class="fa-solid fa-chart-line fw-bold"></i>
        </div>
        <div>
            <p class="section-title"><?php echo e(lang('Capital Analysis')); ?></p>
            <p class="section-sub"><?php echo e(lang('Survival buffer for drawdown')); ?></p>
        </div>
    </div>
    <div class="row mt-3">
        <div class="col-12 col-md-6 col-lg-4">
            <div class="metric-card" data-tone="info">
                <div class="metric-card-content">
                    <div class="metric-label"><?php echo e(lang('Capital Needed')); ?></div>
                    <div class="d-flex align-items-baseline">
                        <span class="metric-value color-info"><?php echo e(number_format($capitalNeeded, 2)); ?></span>
                        <span class="metric-unit">USDT</span>
                    </div>
                    <div class="metric-footer"><?php echo e(lang('Survival Buffer')); ?></div>
                </div>
            </div>
        </div>
    </div>
    
    <?php if($orderSize > 0): ?>
    <div class="row mt-3">
        <div class="col-12">
            <div class="alert alert-info mb-0">
                <i class="fa-solid fa-info-circle me-2"></i>
                <strong><?php echo e(lang('Capital Requirement')); ?>:</strong> 
                <?php echo e(lang('At')); ?> <strong><?php echo e(number_format($leverage, 0)); ?>×</strong> <?php echo e(lang('leverage, the strategy requires')); ?> <strong><?php echo e(number_format($multiplier, 2)); ?>×</strong> <?php echo e(lang('the order size in capital')); ?> 
                (<strong><?php echo e(number_format($orderSize, 2)); ?> USDT</strong> <?php echo e(lang('order size')); ?>) 
                <?php echo e(lang('to safely survive the drawdown')); ?>.
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

















<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\performance\capital-analysis.blade.php ENDPATH**/ ?>