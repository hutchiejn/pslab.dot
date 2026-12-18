
<div id="calculatedMetrics" class="alert alert-success mt-3 d-none">
    <h6 class="alert-heading mb-3">
        <i class="fas fa-chart-line me-2"></i><?php echo e(admin_lang('Calculated Performance Metrics')); ?>

    </h6>
    <div class="row g-3">
        <div class="col-md-3 col-sm-6">
            <div class="border-start border-3 border-primary ps-3">
                <small class="text-muted d-block"><?php echo e(admin_lang('Total Trades')); ?></small>
                <strong class="fs-5" id="metricTotalTrades">0</strong>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="border-start border-3 border-success ps-3">
                <small class="text-muted d-block"><?php echo e(admin_lang('Wins')); ?></small>
                <strong class="fs-5 text-success" id="metricWins">0</strong>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="border-start border-3 border-danger ps-3">
                <small class="text-muted d-block"><?php echo e(admin_lang('Losses')); ?></small>
                <strong class="fs-5 text-danger" id="metricLosses">0</strong>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="border-start border-3 border-info ps-3">
                <small class="text-muted d-block"><?php echo e(admin_lang('Win Rate')); ?></small>
                <strong class="fs-5 text-info" id="metricWinRate">0%</strong>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="border-start border-3 border-warning ps-3">
                <small class="text-muted d-block"><?php echo e(admin_lang('Avg Trade Duration')); ?></small>
                <strong class="fs-5" id="metricAvgDuration">0 days</strong>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="border-start border-3 border-secondary ps-3">
                <small class="text-muted d-block"><?php echo e(admin_lang('Highest Holding Position')); ?></small>
                <strong class="fs-5" id="metricHighestHolding">0 days</strong>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="border-start border-3 border-primary ps-3">
                <small class="text-muted d-block"><?php echo e(admin_lang('Profit Factor')); ?></small>
                <strong class="fs-5" id="metricProfitFactor">0</strong>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="border-start border-3 border-danger ps-3">
                <small class="text-muted d-block"><?php echo e(admin_lang('Longest No-Profit Streak')); ?></small>
                <strong class="fs-5" id="metricLongestNoProfit">0 days</strong>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="border-start border-3 border-success ps-3">
                <small class="text-muted d-block"><?php echo e(admin_lang('Longest Profitable Streak')); ?></small>
                <strong class="fs-5 text-success" id="metricLongestProfit">0 days</strong>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="border-start border-3 border-danger ps-3">
                <small class="text-muted d-block"><?php echo e(admin_lang('Max Drawdown %')); ?></small>
                <strong class="fs-5 text-danger" id="metricMaxDrawdown">N/A</strong>
            </div>
        </div>
    </div>
    <div class="mt-3 pt-3 border-top">
        <small class="text-muted">
            <i class="fas fa-info-circle me-1"></i>
            <?php echo e(admin_lang('These metrics are automatically calculated from the uploaded Excel file. Upload a new file to recalculate.')); ?>

        </small>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\scripts\includes\calculated-metrics.blade.php ENDPATH**/ ?>