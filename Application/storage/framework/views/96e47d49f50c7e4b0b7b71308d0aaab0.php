
<?php $__env->startSection('section', admin_lang('Users')); ?>
<?php $__env->startSection('title', admin_lang('Login Logs for ' . request()->ip)); ?>
<?php $__env->startSection('back', route('admin.users.index')); ?>
<?php $__env->startSection('content'); ?>
    <div class="card custom-card">
        <div class="card-body">
            <?php if(!demoMode()): ?>
                <?php $__empty_1 = true; $__currentLoopData = $logs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $log): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <div class="logs-box justify-items-center">
                        <div class="content ms-1 d-flex justify-content-between">
                            <span>
                                <h5><a href="<?php echo e(route('admin.users.logsbyip', $log->ip)); ?>"><?php echo e($log->ip); ?></a></h5>
                                <p class="text-muted capitalize"><i
                                        class="fas fa-map-marker-alt me-2"></i><?php echo e($log->location); ?>

                                    <span class="me-1 ms-1">|</span> <i class="fa fa-user me-1"></i> <a
                                        href="<?php echo e(route('admin.users.edit', $log->user->id)); ?>"><?php echo e($log->user->name); ?></a>
                                </p>
                            </span>
                            <span>
                                <a href="#" data-user="<?php echo e($log->user->id); ?>" data-log="<?php echo e($log->id); ?>"
                                    class="vironeer-getlog-btn btn btn-blue btn-sm"><i class="fas fa-desktop"></i></a>
                            </span>
                        </div>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php echo $__env->make('admin.includes.empty', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                <?php endif; ?>
            <?php else: ?>
                <div><?php echo e(admin_lang('Hidden in demo')); ?></div>
            <?php endif; ?>
        </div>
    </div>
    <?php echo e($logs->links()); ?>

    <?php echo $__env->make('admin.includes.logsmodal', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\users\logs.blade.php ENDPATH**/ ?>