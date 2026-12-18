<?php
    $hasExcelFile = $script->upload_path ? true : false;
    $hasDefaultPerformance = $script->default_performance ? true : false;
    
    // Extract metrics and config if available
    $metrics = null;
    $config = null;
    if ($hasDefaultPerformance && is_array($script->default_performance)) {
        $metrics = $script->default_performance['metrics'] ?? null;
        $config = $script->default_performance['config'] ?? null;
    }
?>

<?php if($hasExcelFile): ?>
    
    <div class="card border-purple mb-4" id="calculationCard">
        <div class="card-header text-white">
            <h5 class="mb-0">
                <?php echo e(lang('Calculate Performance')); ?>

            </h5>
            <?php if($script->backtest_data_updated_at): ?>
            <small class="d-block mt-1 opacity-75 text-white-90">
                <i class="fas fa-clock me-1"></i><?php echo e(lang('Data updated last')); ?> <?php echo e($script->backtest_data_updated_at->format('M d, Y')); ?>

            </small>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <p class="text-muted"><?php echo e(lang('Enter your order size and leverage to calculate performance metrics based on the uploaded trading data.')); ?></p>
            
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label"><?php echo e(lang('Order Size (USDT)')); ?> <span class="text-danger">*</span></label>
                    <input type="number" id="userOrderSize" class="form-control" 
                        value="<?php echo e($script->order_size ?? 100); ?>" 
                        placeholder="e.g. 100" step="0.01" min="0.01" required autocomplete="off" />
                    <small class="text-muted"><?php echo e(lang('Base amount for each trade')); ?></small>
                </div>
                <div class="col-md-6">
                    <label class="form-label"><?php echo e(lang('Leverage')); ?> <span class="text-danger">*</span></label>
                    <input type="number" id="userLeverage" class="form-control" 
                        value="<?php echo e($script->leverage ?? 1); ?>" 
                        placeholder="e.g. 10" step="0.1" min="1" max="125" required autocomplete="off" />
                    <small class="text-muted"><?php echo e(lang('Multiplier applied to order size')); ?></small>
                </div>
            </div>
            
            <div class="mt-3">
                <?php if(auth()->guard()->check()): ?>
                <button type="button" id="calculatePerformanceBtn" class="btn btn-primary ldp-btn-gradient">
                    <i class="fa fa-calculator me-2"></i><?php echo e(lang('Recalculate Performance')); ?>

                </button>
                <?php else: ?>
                <button type="button" id="calculatePerformanceBtn" class="btn btn-primary ldp-btn-gradient" data-guest-action>
                    <i class="fa fa-calculator me-2"></i><?php echo e(lang('Recalculate Performance')); ?>

                </button>
                <?php endif; ?>
            </div>
            
            
            <div id="performanceLoading" class="alert mt-3 d-none">
                <div class="d-flex align-items-center">
                    <div class="spinner-border spinner-border-sm me-2" role="status">
                        <span class="visually-hidden"><?php echo e(lang('Loading...')); ?></span>
                    </div>
                    <span><?php echo e(lang('Calculating performance metrics...')); ?></span>
                </div>
            </div>
            
            
            <div id="performanceError" class="alert mt-3 d-none">
                <strong><?php echo e(lang('Error:')); ?></strong>
                <span id="performanceErrorMessage"></span>
            </div>
        </div>
    </div>
    
    
    <input type="hidden" id="scriptFilePath" value="<?php echo e($script->upload_path); ?>" />

    <?php if($hasDefaultPerformance && $metrics): ?>
        
        <div id="performanceResults" class="performance-metrics">
            
            <div class="alert performance-success-alert mb-4">
                <i class="fa fa-check-circle me-2"></i>
                <strong><?php echo e(lang('Performance metrics loaded!')); ?></strong> 
                <?php echo e(lang('Based on Order Size:')); ?> <?php echo e(number_format($config['order_size'] ?? 0, 2)); ?> USDT 
                <?php echo e(lang('and Leverage:')); ?> <?php echo e($config['leverage'] ?? 1); ?>x
            </div>

            <?php
                // Extract backtest date range from cumulative P&L data
                $backtestPeriod = '';
                if (isset($metrics['cumulative_pnl']) && count($metrics['cumulative_pnl']) > 0) {
                    $firstDate = $metrics['cumulative_pnl'][0]['date'];
                    $lastDate = $metrics['cumulative_pnl'][count($metrics['cumulative_pnl']) - 1]['date'];
                    $backtestPeriod = date('M d, Y', strtotime($firstDate)) . ' to ' . date('M d, Y', strtotime($lastDate));
                }
            ?>

            
            <div class="mb-4">
                <h4 class="fw-bold mb-1 text-dark"><?php echo e(lang('Strategy Metrics')); ?></h4>
                <?php if($backtestPeriod): ?>
                <p class="text-muted mb-0">
                    <i class="fa-solid fa-calendar-alt me-2"></i><?php echo e(lang('Based on backtests from')); ?> <?php echo e($backtestPeriod); ?>

                </p>
                <?php endif; ?>
            </div>

            <?php echo $__env->make('scripts.partials.performance.basic-info', ['metrics' => $metrics, 'config' => $config], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php echo $__env->make('scripts.partials.performance.trade-stats', ['metrics' => $metrics], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php echo $__env->make('scripts.partials.performance.profit-loss', ['metrics' => $metrics, 'config' => $config], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php echo $__env->make('scripts.partials.performance.capital-analysis', ['metrics' => $metrics, 'config' => $config], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php echo $__env->make('scripts.partials.performance.streak-info', ['metrics' => $metrics], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php echo $__env->make('scripts.partials.performance.charts', ['metrics' => $metrics], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php echo $__env->make('scripts.partials.performance.breakdown-tables', ['metrics' => $metrics], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </div>
        
        
        <input type="hidden" id="performanceMetricsData" value="<?php echo e(json_encode($metrics)); ?>" />
    <?php else: ?>
        
        <div id="performanceResults" class="performance-metrics d-none">
            
        </div>
    <?php endif; ?>
    
<?php else: ?>
    
    <div class="empty-state">
        <i class="fa-regular fa-chart-bar"></i>
        <p><?php echo e(lang('No trading data file available for this script.')); ?></p>
        <p class="text-muted"><?php echo e(lang('The admin needs to upload a trading data file to enable performance analysis.')); ?></p>
    </div>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\performance-tab.blade.php ENDPATH**/ ?>