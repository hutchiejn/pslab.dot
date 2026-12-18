

<?php $__env->startSection('title', admin_lang('Fingerprint Details')); ?>

<?php $__env->startSection('content'); ?>
<div class="container-fluid">
    <!-- Top Stats Row -->
    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <div class="card custom-card h-100">
                <div class="card-body text-center">
                    <div class="text-muted mb-2"><?php echo e(admin_lang('Total Uses')); ?></div>
                    <h2 class="mb-0"><?php echo e($usageStats['total_uses']); ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card custom-card h-100">
                <div class="card-body text-center">
                    <div class="text-muted mb-2"><?php echo e(admin_lang('Today')); ?></div>
                    <h2 class="mb-0"><?php echo e($usageStats['today_uses']); ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card custom-card h-100">
                <div class="card-body text-center">
                    <div class="text-muted mb-2"><?php echo e(admin_lang('Tools Used')); ?></div>
                    <h2 class="mb-0"><?php echo e($usageStats['tools_used']->count()); ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card custom-card h-100">
                <div class="card-body text-center">
                    <div class="text-muted mb-2"><?php echo e(admin_lang('Recent IPs')); ?></div>
                    <h2 class="mb-0"><?php echo e($usageStats['recent_ips']->count()); ?></h2>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Row -->
    <div class="row g-3 mb-3">
        <!-- Fingerprint Information -->
        <div class="col-lg-6">
            <div class="card custom-card">
                <div class="card-header">
                    <h5 class="card-title mb-0"><?php echo e(admin_lang('Fingerprint Information')); ?></h5>
                </div>
                <div class="card-body">
                    <table class="table table-borderless mb-0">
                        <tr>
                            <th width="35%"><?php echo e(admin_lang('Hash')); ?>:</th>
                            <td><code class="text-break"><?php echo e($fingerprint->fingerprint_hash); ?></code></td>
                        </tr>
                        <tr>
                            <th><?php echo e(admin_lang('User')); ?>:</th>
                            <td>
                                <?php if($fingerprint->user): ?>
                                    <a href="<?php echo e(route('admin.users.edit', $fingerprint->user->id)); ?>">
                                        <?php echo e($fingerprint->user->name); ?>

                                    </a>
                                <?php else: ?>
                                    <span class="text-muted"><?php echo e(admin_lang('Guest')); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th><?php echo e(admin_lang('Current IP')); ?>:</th>
                            <td><?php echo e($fingerprint->ip_address); ?></td>
                        </tr>
                        <tr>
                            <th><?php echo e(admin_lang('First Seen')); ?>:</th>
                            <td><?php echo e($fingerprint->first_seen_at->format('M d, Y H:i:s')); ?></td>
                        </tr>
                        <tr>
                            <th><?php echo e(admin_lang('Last Seen')); ?>:</th>
                            <td><?php echo e($fingerprint->last_seen_at->format('M d, Y H:i:s')); ?> <small class="text-muted">(<?php echo e($fingerprint->last_seen_at->diffForHumans()); ?>)</small></td>
                        </tr>
                        <tr>
                            <th><?php echo e(admin_lang('Status')); ?>:</th>
                            <td>
                                <?php if($fingerprint->is_blocked): ?>
                                    <span class="badge bg-danger">
                                        <i class="fas fa-ban me-1"></i><?php echo e(admin_lang('Blocked')); ?>

                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-success">
                                        <i class="fas fa-check me-1"></i><?php echo e(admin_lang('Active')); ?>

                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if($fingerprint->is_blocked && $fingerprint->block_reason): ?>
                        <tr>
                            <th><?php echo e(admin_lang('Block Reason')); ?>:</th>
                            <td><span class="text-danger"><?php echo e($fingerprint->block_reason); ?></span></td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>

        <!-- Usage Details -->
        <div class="col-lg-6">
            <div class="card custom-card">
                <div class="card-header">
                    <h5 class="card-title mb-0"><?php echo e(admin_lang('Usage Details')); ?></h5>
                </div>
                <div class="card-body">
                    <div class="mb-4">
                        <h6 class="text-muted mb-3"><?php echo e(admin_lang('Tools Used')); ?></h6>
                        <div class="d-flex flex-wrap gap-2">
                            <?php $__empty_1 = true; $__currentLoopData = $usageStats['tools_used']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tool): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <span class="badge bg-primary"><?php echo e($tool); ?></span>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <span class="text-muted"><?php echo e(admin_lang('No tools used yet')); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mb-4">
                        <h6 class="text-muted mb-3"><?php echo e(admin_lang('Recent IP Addresses (Last 7 Days)')); ?></h6>
                        <div class="d-flex flex-wrap gap-2">
                            <?php $__empty_1 = true; $__currentLoopData = $usageStats['recent_ips']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ip): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <span class="badge bg-secondary"><?php echo e($ip); ?></span>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <span class="text-muted"><?php echo e(admin_lang('No recent activity')); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if($usageStats['recent_ips']->count() > 3): ?>
                            <div class="alert alert-warning mt-3 mb-0">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <?php echo e(admin_lang('Multiple IP addresses detected - possible VPN usage')); ?>

                            </div>
                        <?php endif; ?>
                    </div>

                    <div>
                        <h6 class="text-muted mb-3"><?php echo e(admin_lang('User Agent')); ?></h6>
                        <small class="text-muted"><?php echo e($fingerprint->user_agent); ?></small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Action Button -->
    <div class="row g-3 mb-3">
        <div class="col-12">
            <?php if($fingerprint->is_blocked): ?>
                <form method="POST" action="<?php echo e(route('admin.tool-usage.unblock-fingerprint', $fingerprint->id)); ?>" class="d-inline">
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-check me-2"></i><?php echo e(admin_lang('Unblock Fingerprint')); ?>

                    </button>
                </form>
            <?php else: ?>
                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#blockModal">
                    <i class="fas fa-ban me-2"></i><?php echo e(admin_lang('Block Fingerprint')); ?>

                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Recent Activity -->
    <div class="card custom-card">
        <div class="card-header">
            <h5 class="card-title mb-0"><?php echo e(admin_lang('Recent Activity')); ?></h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th><?php echo e(admin_lang('Tool')); ?></th>
                            <th><?php echo e(admin_lang('Action')); ?></th>
                            <th><?php echo e(admin_lang('IP Address')); ?></th>
                            <th><?php echo e(admin_lang('Subscribed')); ?></th>
                            <th><?php echo e(admin_lang('Date')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $recentActivity; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $log): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td><?php echo e($log->tool_name); ?></td>
                            <td><?php echo e($log->action); ?></td>
                            <td><?php echo e($log->ip_address); ?></td>
                            <td>
                                <?php if($log->is_subscribed): ?>
                                    <span class="badge bg-success"><?php echo e(admin_lang('Yes')); ?></span>
                                <?php else: ?>
                                    <span class="badge bg-secondary"><?php echo e(admin_lang('No')); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo e($log->created_at->format('M d, Y H:i:s')); ?></td>
                        </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                <?php echo e(admin_lang('No activity recorded')); ?>

                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Block Modal -->
<div class="modal fade" id="blockModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="<?php echo e(route('admin.tool-usage.block-fingerprint', $fingerprint->id)); ?>">
                <?php echo csrf_field(); ?>
                <div class="modal-header">
                    <h5 class="modal-title"><?php echo e(admin_lang('Block Fingerprint')); ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label"><?php echo e(admin_lang('Reason for blocking')); ?></label>
                        <textarea name="reason" class="form-control" rows="3" required 
                                  placeholder="<?php echo e(admin_lang('Enter the reason for blocking this fingerprint...')); ?>"></textarea>
                    </div>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <?php echo e(admin_lang('This will prevent all future access from this browser fingerprint.')); ?>

                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <?php echo e(admin_lang('Cancel')); ?>

                    </button>
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-ban me-2"></i><?php echo e(admin_lang('Block Fingerprint')); ?>

                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\tool-usage\fingerprint-details.blade.php ENDPATH**/ ?>