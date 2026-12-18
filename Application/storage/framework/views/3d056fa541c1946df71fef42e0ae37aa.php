<?php
    $scopePrefix = $scopePrefix ?? '';
    $scopeSuffix = $scopePrefix === '' ? '' : '-' . $scopePrefix;
    $tablePrefix = $scopePrefix === '' ? '' : $scopePrefix . '-';
    $hasTradeBreakdown = isset($metrics['trade_breakdown']) && count($metrics['trade_breakdown']) > 0;
    $hasPeakDrawdown = $hasTradeBreakdown || (isset($metrics['cumulative_pnl']) && count($metrics['cumulative_pnl']) > 0);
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
    <div class="performance-section bot-breakdown-section mb-0">
        <ul class="nav nav-tabs nav-tabs-purple mb-3 bot-breakdown-nav" id="botBreakdownTabNav<?php echo e($scopeSuffix); ?>" role="tablist">
            <?php if($hasPeakDrawdown): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo e($firstTab === 'peak-drawdown' ? 'active' : ''); ?>" id="bot-peak-drawdown-tab<?php echo e($scopeSuffix); ?>" data-bs-toggle="tab" data-bs-target="#bot-peak-drawdown-content<?php echo e($scopeSuffix); ?>" type="button" role="tab" aria-controls="bot-peak-drawdown-content<?php echo e($scopeSuffix); ?>" aria-selected="<?php echo e($firstTab === 'peak-drawdown' ? 'true' : 'false'); ?>">
                        <i class="fa-solid fa-chart-area me-2"></i><?php echo e(lang('Peak & Drawdown')); ?>

                    </button>
                </li>
            <?php endif; ?>
            <?php if($hasMonthly): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo e($firstTab === 'monthly-breakdown' ? 'active' : ''); ?>" id="bot-monthly-breakdown-tab<?php echo e($scopeSuffix); ?>" data-bs-toggle="tab" data-bs-target="#bot-monthly-breakdown-content<?php echo e($scopeSuffix); ?>" type="button" role="tab" aria-controls="bot-monthly-breakdown-content<?php echo e($scopeSuffix); ?>" aria-selected="<?php echo e($firstTab === 'monthly-breakdown' ? 'true' : 'false'); ?>">
                        <i class="fa-solid fa-calendar me-2"></i><?php echo e(lang('Monthly')); ?>

                    </button>
                </li>
            <?php endif; ?>
            <?php if($hasYearly): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo e($firstTab === 'yearly-breakdown' ? 'active' : ''); ?>" id="bot-yearly-breakdown-tab<?php echo e($scopeSuffix); ?>" data-bs-toggle="tab" data-bs-target="#bot-yearly-breakdown-content<?php echo e($scopeSuffix); ?>" type="button" role="tab" aria-controls="bot-yearly-breakdown-content<?php echo e($scopeSuffix); ?>" aria-selected="<?php echo e($firstTab === 'yearly-breakdown' ? 'true' : 'false'); ?>">
                        <i class="fa-solid fa-calendar-alt me-2"></i><?php echo e(lang('Yearly')); ?>

                    </button>
                </li>
            <?php endif; ?>
        </ul>

        <p class="bot-muted bot-breakdown-scroll-hint mb-2"><i class="fas fa-arrows-left-right me-1" aria-hidden="true"></i> Wide tables scroll horizontally; all recorded columns are retained.</p>
        <div class="tab-content" id="botBreakdownTabContent<?php echo e($scopeSuffix); ?>">
            <?php if($hasPeakDrawdown): ?>
                <div class="tab-pane fade <?php echo e($firstTab === 'peak-drawdown' ? 'show active' : ''); ?>" id="bot-peak-drawdown-content<?php echo e($scopeSuffix); ?>" role="tabpanel" aria-labelledby="bot-peak-drawdown-tab<?php echo e($scopeSuffix); ?>">
                    <?php echo $__env->make('scripts.partials.performance.peak-drawdown-table', ['metrics' => $metrics, 'tablePrefix' => $tablePrefix], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </div>
            <?php endif; ?>

            <?php if($hasMonthly): ?>
                <div class="tab-pane fade <?php echo e($firstTab === 'monthly-breakdown' ? 'show active' : ''); ?>" id="bot-monthly-breakdown-content<?php echo e($scopeSuffix); ?>" role="tabpanel" aria-labelledby="bot-monthly-breakdown-tab<?php echo e($scopeSuffix); ?>">
                    <?php echo $__env->make('scripts.partials.performance.monthly-table', ['metrics' => $metrics, 'tablePrefix' => $tablePrefix], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </div>
            <?php endif; ?>

            <?php if($hasYearly): ?>
                <div class="tab-pane fade <?php echo e($firstTab === 'yearly-breakdown' ? 'show active' : ''); ?>" id="bot-yearly-breakdown-content<?php echo e($scopeSuffix); ?>" role="tabpanel" aria-labelledby="bot-yearly-breakdown-tab<?php echo e($scopeSuffix); ?>">
                    <?php echo $__env->make('scripts.partials.performance.yearly-table', ['metrics' => $metrics, 'tablePrefix' => $tablePrefix], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <div class="bot-empty py-3">
        <span class="bot-empty-icon"><i class="fas fa-table"></i></span>
        <h6 class="bot-card-title mb-2">No performance breakdown yet</h6>
        <p class="bot-muted mb-0">Breakdown tables will appear here after the bot closes and syncs completed trades.</p>
    </div>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\performance-breakdown.blade.php ENDPATH**/ ?>