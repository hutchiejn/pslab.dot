

<?php $__env->startSection('title', admin_lang('Browser Fingerprints')); ?>

<?php $__env->startSection('content'); ?>
<div class="container-fluid">
    <div class="card custom-card">
        <div class="card-header">
            <h5 class="card-title mb-0"><?php echo e(admin_lang('Filter Fingerprints')); ?></h5>
        </div>
        <div class="card-body">
            <form method="GET" action="<?php echo e(route('admin.tool-usage.fingerprints')); ?>">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label"><?php echo e(admin_lang('Status')); ?></label>
                        <select name="status" class="form-select">
                            <option value=""><?php echo e(admin_lang('All')); ?></option>
                            <option value="active" <?php echo e(request('status') === 'active' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Active')); ?>

                            </option>
                            <option value="blocked" <?php echo e(request('status') === 'blocked' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Blocked')); ?>

                            </option>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary me-2">
                            <i class="fas fa-filter me-2"></i><?php echo e(admin_lang('Filter')); ?>

                        </button>
                        <a href="<?php echo e(route('admin.tool-usage.fingerprints')); ?>" class="btn btn-secondary">
                            <i class="fas fa-redo me-2"></i><?php echo e(admin_lang('Reset')); ?>

                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card custom-card mt-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0"><?php echo e(admin_lang('Browser Fingerprints')); ?></h5>
            <span class="text-muted">
                <?php echo e(admin_lang('Showing')); ?> <?php echo e($fingerprints->firstItem() ?? 0); ?> - <?php echo e($fingerprints->lastItem() ?? 0); ?> 
                <?php echo e(admin_lang('of')); ?> <?php echo e($fingerprints->total()); ?> <?php echo e(admin_lang('records')); ?>

            </span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th><?php echo e(admin_lang('Fingerprint Hash')); ?></th>
                            <th><?php echo e(admin_lang('User')); ?></th>
                            <th><?php echo e(admin_lang('Last IP')); ?></th>
                            <th><?php echo e(admin_lang('First Seen')); ?></th>
                            <th><?php echo e(admin_lang('Last Seen')); ?></th>
                            <th><?php echo e(admin_lang('Status')); ?></th>
                            <th><?php echo e(admin_lang('Actions')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $fingerprints; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $fingerprint): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td>
                                <code class="text-muted"><?php echo e(substr($fingerprint->fingerprint_hash, 0, 12)); ?>...</code>
                            </td>
                            <td>
                                <?php if($fingerprint->user): ?>
                                    <a href="<?php echo e(route('admin.users.edit', $fingerprint->user->id)); ?>">
                                        <?php echo e($fingerprint->user->name); ?>

                                    </a>
                                <?php else: ?>
                                    <span class="text-muted"><?php echo e(admin_lang('Guest')); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo e($fingerprint->ip_address); ?></td>
                            <td><?php echo e($fingerprint->first_seen_at->format('M d, Y H:i')); ?></td>
                            <td><?php echo e($fingerprint->last_seen_at->diffForHumans()); ?></td>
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
                            <td>
                                <a href="<?php echo e(route('admin.tool-usage.fingerprint-details', $fingerprint->id)); ?>" 
                                   class="btn btn-sm btn-primary">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                <?php echo e(admin_lang('No fingerprints found')); ?>

                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if($fingerprints->hasPages()): ?>
            <div class="mt-3">
                <?php echo e($fingerprints->appends(request()->query())->links()); ?>

            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\tool-usage\fingerprints.blade.php ENDPATH**/ ?>