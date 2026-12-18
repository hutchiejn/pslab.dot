
<?php $__env->startSection('section', admin_lang('Users')); ?>
<?php $__env->startSection('title', admin_lang('Impersonation Logs')); ?>
<?php $__env->startSection('back', route('admin.users.index')); ?>
<?php $__env->startSection('content'); ?>
    <div class="card custom-card">
        <div class="card-body">
            <?php if($logs->count() > 0): ?>
                <div class="table-responsive">
                    <table class="vironeer-normal-table table w-100">
                        <thead>
                            <tr>
                                <th class="tb-w-3x">#</th>
                                <th><?php echo e(admin_lang('Admin')); ?></th>
                                <th><?php echo e(admin_lang('User')); ?></th>
                                <th><?php echo e(admin_lang('IP Address')); ?></th>
                                <th><?php echo e(admin_lang('Started At')); ?></th>
                                <th><?php echo e(admin_lang('Ended At')); ?></th>
                                <th><?php echo e(admin_lang('Status')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $__currentLoopData = $logs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $log): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr>
                                    <td><?php echo e($log->id); ?></td>
                                    <td>
                                        <?php if($log->admin): ?>
                                            <?php echo e($log->admin->name); ?>

                                            <p class="text-muted mb-0"><?php echo e($log->admin->email); ?></p>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if($log->user): ?>
                                            <a class="text-reset" href="<?php echo e(route('admin.users.edit', $log->user->id)); ?>">
                                                <?php echo e($log->user->name); ?>

                                            </a>
                                            <p class="text-muted mb-0"><?php echo e($log->user->email); ?></p>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo e($log->ip_address ?: '-'); ?></td>
                                    <td><?php echo e($log->started_at ? dateFormat($log->started_at) : '-'); ?></td>
                                    <td><?php echo e($log->ended_at ? dateFormat($log->ended_at) : '-'); ?></td>
                                    <td>
                                        <?php if($log->ended_at): ?>
                                            <span class="badge bg-success"><?php echo e(admin_lang('Ended')); ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-warning"><?php echo e(admin_lang('Active')); ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <?php echo $__env->make('admin.includes.empty', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php endif; ?>
        </div>
    </div>
    <?php echo e($logs->links()); ?>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\users\impersonation-logs.blade.php ENDPATH**/ ?>