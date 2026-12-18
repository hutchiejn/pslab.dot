<?php
    $hasTradeBreakdown = isset($metrics['trade_breakdown']) && count($metrics['trade_breakdown']) > 0;
    $hasPeakDrawdown = $hasTradeBreakdown;
    $hasMonthly = isset($metrics['monthly_breakdown']) && count($metrics['monthly_breakdown']) > 0;
    $hasYearly = isset($metrics['yearly_breakdown']) && count($metrics['yearly_breakdown']) > 0;

    $firstTab = null;
    if ($hasPeakDrawdown) {
        $firstTab = 'peak-drawdown';
    } elseif ($hasMonthly) {
        $firstTab = 'monthly-breakdown';
    } elseif ($hasYearly) {
        $firstTab = 'yearly-breakdown';
    }
?>

<?php if($hasPeakDrawdown || $hasMonthly || $hasYearly): ?>
<div class="performance-section mb-4">
    <h5 class="mb-3 text-dark">
        <i class="fa-solid fa-table text-purple me-2"></i><?php echo e(lang('Performance Breakdown')); ?>

    </h5>
    
    
    <ul class="nav nav-tabs nav-tabs-purple mb-3" id="breakdownTabNav" role="tablist">
        <?php if($hasPeakDrawdown): ?>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?php echo e($firstTab === 'peak-drawdown' ? 'active' : ''); ?>" id="peak-drawdown-tab" data-bs-toggle="tab" data-bs-target="#peak-drawdown-content" type="button" role="tab" aria-controls="peak-drawdown-content" aria-selected="<?php echo e($firstTab === 'peak-drawdown' ? 'true' : 'false'); ?>">
                <i class="fa-solid fa-chart-area me-2"></i><?php echo e(lang('Peak & Drawdown')); ?>

            </button>
        </li>
        <?php endif; ?>
        <?php if($hasMonthly): ?>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?php echo e($firstTab === 'monthly-breakdown' ? 'active' : ''); ?>" id="monthly-breakdown-tab" data-bs-toggle="tab" data-bs-target="#monthly-breakdown-content" type="button" role="tab" aria-controls="monthly-breakdown-content" aria-selected="<?php echo e($firstTab === 'monthly-breakdown' ? 'true' : 'false'); ?>">
                <i class="fa-solid fa-calendar me-2"></i><?php echo e(lang('Monthly')); ?>

            </button>
        </li>
        <?php endif; ?>
        <?php if($hasYearly): ?>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?php echo e($firstTab === 'yearly-breakdown' ? 'active' : ''); ?>" id="yearly-breakdown-tab" data-bs-toggle="tab" data-bs-target="#yearly-breakdown-content" type="button" role="tab" aria-controls="yearly-breakdown-content" aria-selected="<?php echo e($firstTab === 'yearly-breakdown' ? 'true' : 'false'); ?>">
                <i class="fa-solid fa-calendar-alt me-2"></i><?php echo e(lang('Yearly')); ?>

            </button>
        </li>
        <?php endif; ?>
    </ul>

    
    <div class="tab-content" id="breakdownTabContent">
        <?php if($hasPeakDrawdown): ?>
        
        <div class="tab-pane fade <?php echo e($firstTab === 'peak-drawdown' ? 'show active' : ''); ?>" id="peak-drawdown-content" role="tabpanel" aria-labelledby="peak-drawdown-tab">
            <?php echo $__env->make('scripts.partials.performance.peak-drawdown-table', ['metrics' => $metrics], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </div>
        <?php endif; ?>
        
        <?php if($hasMonthly): ?>
        
        <div class="tab-pane fade <?php echo e($firstTab === 'monthly-breakdown' ? 'show active' : ''); ?>" id="monthly-breakdown-content" role="tabpanel" aria-labelledby="monthly-breakdown-tab">
            <?php echo $__env->make('scripts.partials.performance.monthly-table', ['metrics' => $metrics], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </div>
        <?php endif; ?>

        <?php if($hasYearly): ?>
        
        <div class="tab-pane fade <?php echo e($firstTab === 'yearly-breakdown' ? 'show active' : ''); ?>" id="yearly-breakdown-content" role="tabpanel" aria-labelledby="yearly-breakdown-tab">
            <?php echo $__env->make('scripts.partials.performance.yearly-table', ['metrics' => $metrics], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\performance\breakdown-tables.blade.php ENDPATH**/ ?>