
<?php $__env->startSection('title', $user->name . ' | Login logs'); ?>
<?php $__env->startSection('back', route('admin.users.index')); ?>
<?php $__env->startSection('content'); ?>
    <div class="row">
        <div class="col-lg-3">
            <?php echo $__env->make('admin.includes.userlist', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </div>
        <div class="col-lg-9">
            <div class="card custom-card">
                <div class="card-body">
                    <?php if(!demoMode()): ?>
                        <?php $__empty_1 = true; $__currentLoopData = $logs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $log): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <div class="logs-box justify-items-center">
                                <div class="content ms-1 d-flex justify-content-between">
                                    <span>
                                        <h5><a href="<?php echo e(route('admin.users.logsbyip', $log->ip)); ?>"><?php echo e($log->ip); ?></a>
                                        </h5>
                                        <p class="text-muted"><i class="fas fa-map-marker-alt me-2"></i><?php echo e($log->location); ?>

                                        </p>
                                    </span>
                                    <span>
                                        <a href="#" data-user="<?php echo e($user->id); ?>" data-log="<?php echo e($log->id); ?>"
                                            class="vironeer-getlog-btn btn btn-blue btn-sm"><i
                                                class="fas fa-desktop"></i></a>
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

        </div>
    </div>
    <?php echo $__env->make('admin.includes.logsmodal', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\users\edit\logs.blade.php ENDPATH**/ ?>