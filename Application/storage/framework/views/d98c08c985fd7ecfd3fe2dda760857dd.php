
<div class="alert performance-success-alert mb-4">
    <i class="fa fa-check-circle me-2"></i>
    <strong><?php echo e(lang('Performance metrics loaded!')); ?></strong> 
    <?php echo e(lang('Based on Order Size:')); ?> <?php echo e(number_format($config['order_size'] ?? 0, 2)); ?> USDT 
    <?php echo e(lang('and Leverage:')); ?> <?php echo e($config['leverage'] ?? 1); ?>x
    <?php if(!empty($metrics['backtest_from_date']) && !empty($metrics['backtest_to_date'])): ?>
        <div class="mt-2 ldp-tiny">
            <span><?php echo e(lang('Based on backtests from')); ?></span>
            <span><?php echo e($metrics['backtest_from_date']); ?></span>
            <span><?php echo e(lang('to')); ?></span>
            <span><?php echo e($metrics['backtest_to_date']); ?></span>
        </div>
    <?php endif; ?>
</div>

<?php echo $__env->make('scripts.partials.performance.basic-info', ['metrics' => $metrics, 'config' => $config], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('scripts.partials.performance.trade-stats', ['metrics' => $metrics], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('scripts.partials.performance.profit-loss', ['metrics' => $metrics, 'config' => $config], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('scripts.partials.performance.capital-analysis', ['metrics' => $metrics, 'config' => $config], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('scripts.partials.performance.streak-info', ['metrics' => $metrics], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('scripts.partials.performance.charts', ['metrics' => $metrics], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('scripts.partials.performance.breakdown-tables', ['metrics' => $metrics], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\performance\results.blade.php ENDPATH**/ ?>