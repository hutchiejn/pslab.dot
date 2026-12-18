

<?php $__env->startSection('title', admin_lang('Tool Usage Tracking')); ?>

<?php $__env->startSection('content'); ?>
<div class="container-fluid">
    <!-- Statistics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-xl-3 col-md-6">
            <div class="card custom-card">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-grow-1">
                            <p class="text-muted mb-1"><?php echo e(admin_lang('Metered Requests Today')); ?></p>
                            <h3 class="mb-0"><?php echo e($stats['total_usage_today']); ?></h3>
                        </div>
                        <div class="avatar avatar-lg bg-primary-transparent">
                            <i class="fas fa-chart-line fa-2x text-primary"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card custom-card">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-grow-1">
                            <p class="text-muted mb-1"><?php echo e(admin_lang('Total Fingerprints')); ?></p>
                            <h3 class="mb-0"><?php echo e($stats['total_fingerprints']); ?></h3>
                        </div>
                        <div class="avatar avatar-lg bg-info-transparent">
                            <i class="fas fa-fingerprint fa-2x text-info"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card custom-card">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-grow-1">
                            <p class="text-muted mb-1"><?php echo e(admin_lang('Blocked Fingerprints')); ?></p>
                            <h3 class="mb-0"><?php echo e($stats['blocked_fingerprints']); ?></h3>
                        </div>
                        <div class="avatar avatar-lg bg-danger-transparent">
                            <i class="fas fa-ban fa-2x text-danger"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card custom-card">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-grow-1">
                            <p class="text-muted mb-1"><?php echo e(admin_lang('Unique Users Today')); ?></p>
                            <h3 class="mb-0"><?php echo e($stats['unique_users_today']); ?></h3>
                        </div>
                        <div class="avatar avatar-lg bg-success-transparent">
                            <i class="fas fa-users fa-2x text-success"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Links -->
    <div class="row g-3">
        <div class="col-md-6">
            <div class="card custom-card">
                <div class="card-body">
                    <h5 class="card-title mb-3">
                        <i class="fas fa-list me-2"></i><?php echo e(admin_lang('Usage Logs')); ?>

                    </h5>
                    <p class="text-muted mb-3"><?php echo e(admin_lang('View metered server request logs and usage-limit history.')); ?></p>
                    <a href="<?php echo e(route('admin.tool-usage.logs')); ?>" class="btn btn-primary">
                        <i class="fas fa-arrow-right me-2"></i><?php echo e(admin_lang('View Logs')); ?>

                    </a>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card custom-card">
                <div class="card-body">
                    <h5 class="card-title mb-3">
                        <i class="fas fa-fingerprint me-2"></i><?php echo e(admin_lang('Fingerprints')); ?>

                    </h5>
                    <p class="text-muted mb-3"><?php echo e(admin_lang('Manage browser fingerprints and block suspicious users.')); ?></p>
                    <a href="<?php echo e(route('admin.tool-usage.fingerprints')); ?>" class="btn btn-primary">
                        <i class="fas fa-arrow-right me-2"></i><?php echo e(admin_lang('View Fingerprints')); ?>

                    </a>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card custom-card">
                <div class="card-body">
                    <h5 class="card-title mb-3">
                        <i class="fas fa-chart-bar me-2"></i><?php echo e(admin_lang('Daily Statistics')); ?>

                    </h5>
                    <p class="text-muted mb-3"><?php echo e(admin_lang('View usage trends and statistics over time.')); ?></p>
                    <a href="<?php echo e(route('admin.tool-usage.daily-stats')); ?>" class="btn btn-primary">
                        <i class="fas fa-arrow-right me-2"></i><?php echo e(admin_lang('View Statistics')); ?>

                    </a>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card custom-card">
                <div class="card-body">
                    <h5 class="card-title mb-3">
                        <i class="fas fa-exclamation-triangle me-2"></i><?php echo e(admin_lang('Abuse Detection')); ?>

                    </h5>
                    <p class="text-muted mb-3"><?php echo e(admin_lang('Automatically detect and review suspicious activity patterns.')); ?></p>
                    <a href="<?php echo e(route('admin.tool-usage.abuse-report')); ?>" class="btn btn-danger">
                        <i class="fas fa-arrow-right me-2"></i><?php echo e(admin_lang('View Report')); ?>

                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Information Card -->
    <div class="card custom-card mt-4">
        <div class="card-body">
            <div class="alert alert-info mb-0">
                <i class="fas fa-info-circle me-2"></i>
                <strong><?php echo e(admin_lang('About Tool Usage Tracking')); ?></strong>
                <p class="mb-0 mt-2">
                    <?php echo e(admin_lang('This system tracks tool usage using browser fingerprinting to prevent abuse. Fingerprints persist across IP changes, VPN usage, and incognito mode.')); ?>

                </p>
                <ul class="mt-2 mb-0">
                    <li><?php echo e(admin_lang('Guest users: 3 uses per day')); ?></li>
                    <li><?php echo e(admin_lang('Registered users: 10 uses per day')); ?></li>
                    <li><?php echo e(admin_lang('Subscribed users: Unlimited')); ?></li>
                </ul>
            </div>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\tool-usage\index.blade.php ENDPATH**/ ?>