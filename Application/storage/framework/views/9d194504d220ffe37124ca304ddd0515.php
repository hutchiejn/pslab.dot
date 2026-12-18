

<?php $__env->startSection('title', admin_lang('Trading Bots')); ?>

<?php $__env->startSection('content'); ?>
    <div class="row g-3 mb-4">
        <?php $__currentLoopData = $stats; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $label => $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <div class="col-md-4 col-xl-2">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <p class="text-muted mb-1"><?php echo e(ucwords(str_replace('_', ' ', $label))); ?></p>
                        <h4 class="mb-0"><?php echo e($value); ?></h4>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card custom-card h-100">
                <div class="card-header">
                    <h5 class="card-title mb-0"><?php echo e(admin_lang('Recent Webhooks')); ?></h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th><?php echo e(admin_lang('Bot')); ?></th>
                                    <th><?php echo e(admin_lang('User')); ?></th>
                                    <th><?php echo e(admin_lang('Signal')); ?></th>
                                    <th><?php echo e(admin_lang('Status')); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $__empty_1 = true; $__currentLoopData = $recentEvents; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $event): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <tr>
                                        <td><?php echo e(optional($event->bot)->name); ?></td>
                                        <td><?php echo e(optional(optional($event->bot)->user)->name); ?></td>
                                        <td><?php echo e(strtoupper($event->symbol ?: '-')); ?> / <?php echo e($event->action ?: '-'); ?></td>
                                        <td><span class="badge bg-secondary"><?php echo e(ucfirst($event->status)); ?></span></td>
                                    </tr>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <tr><td colspan="4" class="text-center text-muted py-4"><?php echo e(admin_lang('No records found')); ?></td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card custom-card h-100">
                <div class="card-header">
                    <h5 class="card-title mb-0"><?php echo e(admin_lang('Recent Trade Logs')); ?></h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th><?php echo e(admin_lang('Bot')); ?></th>
                                    <th><?php echo e(admin_lang('User')); ?></th>
                                    <th><?php echo e(admin_lang('Event')); ?></th>
                                    <th><?php echo e(admin_lang('PNL')); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $__empty_1 = true; $__currentLoopData = $recentOrders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $order): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <tr>
                                        <td><?php echo e(optional($order->bot)->name); ?></td>
                                        <td><?php echo e(optional(optional($order->bot)->user)->name); ?></td>
                                        <td><?php echo e(str_replace('_', ' ', ucfirst($order->name))); ?></td>
                                        <td><?php echo e(is_null($order->pnl) ? '-' : number_format($order->pnl, 2)); ?></td>
                                    </tr>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <tr><td colspan="4" class="text-center text-muted py-4"><?php echo e(admin_lang('No records found')); ?></td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\bots\overview.blade.php ENDPATH**/ ?>