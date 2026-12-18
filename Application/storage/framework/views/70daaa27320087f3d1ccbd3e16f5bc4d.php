

<?php $__env->startSection('title', admin_lang('Abuse Detection Report')); ?>

<?php $__env->startSection('content'); ?>
<div class="container-fluid">
    <?php if($totalSuspicious > 0): ?>
    <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle me-2"></i>
        <strong><?php echo e(admin_lang('Warning')); ?>:</strong>
        <?php echo e(admin_lang('Found')); ?> <?php echo e($totalSuspicious); ?> <?php echo e(admin_lang('suspicious fingerprint(s) with potential abuse patterns.')); ?>

    </div>
    <?php else: ?>
    <div class="alert alert-success">
        <i class="fas fa-check-circle me-2"></i>
        <?php echo e(admin_lang('No suspicious activity detected at this time.')); ?>

    </div>
    <?php endif; ?>

    <div class="card custom-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0"><?php echo e(admin_lang('Suspicious Activity')); ?></h5>
            <span class="text-muted">
                <?php echo e(admin_lang('Showing')); ?> <?php echo e($suspiciousData->firstItem() ?? 0); ?> - <?php echo e($suspiciousData->lastItem() ?? 0); ?> 
                <?php echo e(admin_lang('of')); ?> <?php echo e($suspiciousData->total()); ?> <?php echo e(admin_lang('records')); ?>

            </span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th><?php echo e(admin_lang('Fingerprint')); ?></th>
                            <th><?php echo e(admin_lang('User')); ?></th>
                            <th><?php echo e(admin_lang('Last IP')); ?></th>
                            <th><?php echo e(admin_lang('Reason')); ?></th>
                            <th><?php echo e(admin_lang('Severity')); ?></th>
                            <th><?php echo e(admin_lang('Status')); ?></th>
                            <th><?php echo e(admin_lang('Actions')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $suspiciousData; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td>
                                <code class="text-muted"><?php echo e(substr($item['fingerprint']->fingerprint_hash, 0, 12)); ?>...</code>
                            </td>
                            <td>
                                <?php if($item['fingerprint']->user): ?>
                                    <a href="<?php echo e(route('admin.users.edit', $item['fingerprint']->user->id)); ?>">
                                        <?php echo e($item['fingerprint']->user->name); ?>

                                    </a>
                                <?php else: ?>
                                    <span class="text-muted"><?php echo e(admin_lang('Guest')); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo e($item['fingerprint']->ip_address); ?></td>
                            <td><?php echo e($item['reason']); ?></td>
                            <td>
                                <?php if($item['severity'] === 'high'): ?>
                                    <span class="badge bg-danger">
                                        <i class="fas fa-exclamation-circle me-1"></i><?php echo e(admin_lang('High')); ?>

                                    </span>
                                <?php elseif($item['severity'] === 'medium'): ?>
                                    <span class="badge bg-warning">
                                        <i class="fas fa-exclamation-triangle me-1"></i><?php echo e(admin_lang('Medium')); ?>

                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-info">
                                        <i class="fas fa-info-circle me-1"></i><?php echo e(admin_lang('Low')); ?>

                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if($item['fingerprint']->is_blocked): ?>
                                    <span class="badge bg-danger">
                                        <i class="fas fa-ban me-1"></i><?php echo e(admin_lang('Blocked')); ?>

                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-success">
                                        <i class="fas fa-check me-1"></i><?php echo e(admin_lang('Active')); ?>

                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="<?php echo e(route('admin.tool-usage.fingerprint-details', $item['fingerprint']->id)); ?>" 
                                   class="btn btn-sm btn-primary">
                                    <i class="fas fa-eye me-1"></i><?php echo e(admin_lang('View')); ?>

                                </a>
                            </td>
                        </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                <i class="fas fa-shield-alt fa-3x mb-3 d-block"></i>
                                <?php echo e(admin_lang('No suspicious activity detected')); ?>

                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if($suspiciousData->hasPages()): ?>
            <div class="mt-3">
                <?php echo e($suspiciousData->links()); ?>

            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Detection Criteria -->
    <div class="card custom-card mt-3">
        <div class="card-header">
            <h5 class="card-title mb-0"><?php echo e(admin_lang('Detection Criteria')); ?></h5>
        </div>
        <div class="card-body">
            <p class="text-muted mb-3"><?php echo e(admin_lang('The system automatically detects the following abuse patterns:')); ?></p>
            
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100">
                        <h6 class="text-danger">
                            <i class="fas fa-tachometer-alt me-2"></i><?php echo e(admin_lang('High Usage')); ?>

                        </h6>
                        <p class="text-muted mb-0 small">
                            <?php echo e(admin_lang('More than 30 requests in one hour from the same fingerprint')); ?>

                        </p>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100">
                        <h6 class="text-warning">
                            <i class="fas fa-network-wired me-2"></i><?php echo e(admin_lang('VPN Hopping')); ?>

                        </h6>
                        <p class="text-muted mb-0 small">
                            <?php echo e(admin_lang('More than 3 different IP addresses in one hour')); ?>

                        </p>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100">
                        <h6 class="text-danger">
                            <i class="fas fa-exclamation-triangle me-2"></i><?php echo e(admin_lang('Systematic Abuse')); ?>

                        </h6>
                        <p class="text-muted mb-0 small">
                            <?php echo e(admin_lang('Hitting usage limits on 2 or more different tools in one day')); ?>

                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\tool-usage\abuse-report.blade.php ENDPATH**/ ?>