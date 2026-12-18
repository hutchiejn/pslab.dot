

<?php $__env->startSection('title', admin_lang('Metered Tool Request Logs')); ?>

<?php $__env->startSection('content'); ?>
<div class="container-fluid">
    <div class="card custom-card">
        <div class="card-header">
            <h5 class="card-title mb-0"><?php echo e(admin_lang('Filter Logs')); ?></h5>
        </div>
        <div class="card-body">
            <form method="GET" action="<?php echo e(route('admin.tool-usage.logs')); ?>">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label"><?php echo e(admin_lang('Tool')); ?></label>
                        <select name="tool" class="form-select">
                            <option value=""><?php echo e(admin_lang('All Tools')); ?></option>
                            <?php $__currentLoopData = $toolOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $slug => $name): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($slug); ?>" <?php if(request('tool') === $slug): echo 'selected'; endif; ?>><?php echo e($name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><?php echo e(admin_lang('From Date')); ?></label>
                        <input type="date" name="date_from" class="form-control" value="<?php echo e(request('date_from')); ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><?php echo e(admin_lang('To Date')); ?></label>
                        <input type="date" name="date_to" class="form-control" value="<?php echo e(request('date_to')); ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><?php echo e(admin_lang('Subscription')); ?></label>
                        <select name="subscription" class="form-select">
                            <option value=""><?php echo e(admin_lang('All')); ?></option>
                            <option value="subscribed" <?php echo e(request('subscription') === 'subscribed' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Subscribed')); ?>

                            </option>
                            <option value="free" <?php echo e(request('subscription') === 'free' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Free')); ?>

                            </option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary me-2">
                            <i class="fas fa-filter me-2"></i><?php echo e(admin_lang('Filter')); ?>

                        </button>
                        <a href="<?php echo e(route('admin.tool-usage.logs')); ?>" class="btn btn-secondary">
                            <i class="fas fa-redo me-2"></i><?php echo e(admin_lang('Reset')); ?>

                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card custom-card mt-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0"><?php echo e(admin_lang('Tool Usage Logs')); ?></h5>
            <span class="text-muted">
                <?php echo e(admin_lang('Showing')); ?> <?php echo e($logs->firstItem() ?? 0); ?> - <?php echo e($logs->lastItem() ?? 0); ?> 
                <?php echo e(admin_lang('of')); ?> <?php echo e($logs->total()); ?> <?php echo e(admin_lang('records')); ?>

            </span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th><?php echo e(admin_lang('Tool')); ?></th>
                            <th><?php echo e(admin_lang('Action')); ?></th>
                            <th><?php echo e(admin_lang('User')); ?></th>
                            <th><?php echo e(admin_lang('IP Address')); ?></th>
                            <th><?php echo e(admin_lang('Fingerprint')); ?></th>
                            <th><?php echo e(admin_lang('Subscribed')); ?></th>
                            <th><?php echo e(admin_lang('Date')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $logs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $log): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td><?php echo e($log->tool_name); ?></td>
                            <td><?php echo e($log->action); ?></td>
                            <td>
                                <?php if($log->user): ?>
                                    <a href="<?php echo e(route('admin.users.edit', $log->user->id)); ?>">
                                        <?php echo e($log->user->name); ?>

                                    </a>
                                <?php else: ?>
                                    <span class="text-muted"><?php echo e(admin_lang('Guest')); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if($log->ip_address): ?>
                                    <a href="https://whatismyipaddress.com/ip/<?php echo e($log->ip_address); ?>" 
                                       target="_blank" 
                                       rel="noopener noreferrer"
                                       class="text-primary">
                                        <?php echo e($log->ip_address); ?>

                                    </a>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if($log->fingerprint_hash): ?>
                                    <code class="text-muted"><?php echo e(substr($log->fingerprint_hash, 0, 8)); ?>...</code>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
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
                            <td colspan="7" class="text-center text-muted py-4">
                                <?php echo e(admin_lang('No logs found')); ?>

                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if($logs->hasPages()): ?>
            <div class="mt-3">
                <?php echo e($logs->appends(request()->query())->links()); ?>

            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\tool-usage\logs.blade.php ENDPATH**/ ?>