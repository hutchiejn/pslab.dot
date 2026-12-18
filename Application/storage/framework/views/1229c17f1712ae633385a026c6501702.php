

<?php $__env->startSection('title', admin_lang('Webhook Logs')); ?>

<?php $__env->startSection('content'); ?>
    <div class="card custom-card mb-3">
        <div class="card-body">
            <form method="GET" action="<?php echo e(route('admin.trading-bots.webhook-logs')); ?>" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label"><?php echo e(admin_lang('Status')); ?></label>
                    <select name="status" class="form-select">
                        <option value=""><?php echo e(admin_lang('All')); ?></option>
                        <?php $__currentLoopData = ['pending', 'processing', 'success', 'failed', 'ignored']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status); ?>" <?php echo e(request('status') === $status ? 'selected' : ''); ?>><?php echo e(ucfirst($status)); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label"><?php echo e(admin_lang('Symbol')); ?></label>
                    <input type="text" name="symbol" class="form-control" value="<?php echo e(request('symbol')); ?>" placeholder="BTCUSDT">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button class="btn btn-primary me-2"><?php echo e(admin_lang('Filter')); ?></button>
                    <a href="<?php echo e(route('admin.trading-bots.webhook-logs')); ?>" class="btn btn-secondary"><?php echo e(admin_lang('Reset')); ?></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card custom-card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th><?php echo e(admin_lang('Received')); ?></th>
                            <th><?php echo e(admin_lang('Bot')); ?></th>
                            <th><?php echo e(admin_lang('User')); ?></th>
                            <th><?php echo e(admin_lang('Symbol')); ?></th>
                            <th><?php echo e(admin_lang('Signal')); ?></th>
                            <th><?php echo e(admin_lang('Status')); ?></th>
                            <th><?php echo e(admin_lang('Message')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $events; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $event): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr>
                                <td><?php echo e($event->created_at->format('M d, Y H:i:s')); ?></td>
                                <td><?php echo e(optional($event->bot)->name); ?></td>
                                <td><?php echo e(optional(optional($event->bot)->user)->name); ?></td>
                                <td><?php echo e($event->symbol); ?></td>
                                <td><?php echo e($event->action ?: '-'); ?> / <?php echo e($event->side ?: '-'); ?></td>
                                <td><span class="badge bg-secondary"><?php echo e(ucfirst($event->status)); ?></span></td>
                                <td class="text-muted small"><?php echo e($event->status_message ?: '-'); ?></td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4"><?php echo e(admin_lang('No records found')); ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php echo e($events->appends(request()->query())->links()); ?>

        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\bots\webhook-logs.blade.php ENDPATH**/ ?>