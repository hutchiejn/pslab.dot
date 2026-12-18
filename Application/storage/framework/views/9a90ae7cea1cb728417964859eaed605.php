
<?php $__env->startSection('title', admin_lang('Notifications (' . $unreadNotificationsCount . ')')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('content'); ?>
    <div class="notifications">
        <?php $__empty_1 = true; $__currentLoopData = $notifications; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $notification): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <?php if($notification->link): ?>
                <a href="<?php echo e(route('admin.notifications.view', hashid($notification->id))); ?>"
                    class="notification-item d-flex justify-content-between align-items-center">

                    <div class="flex-shrink-0">
                        <img class="rounded-2" src="<?php echo e($notification->image); ?>" width="60" height="60">
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h5 class="mb-1"><?php echo e($notification->title); ?></h5>
                        <p class="mb-0 text-muted"><?php echo e($notification->created_at->diffforhumans()); ?></p>
                    </div>
                    <?php if(!$notification->status): ?>
                        <div class="flex-grow-2 ms-3">
                            <span class="icon text-danger flashit"><i class="fas fa-circle"></i></span>
                        </div>
                    <?php endif; ?>
                </a>
            <?php else: ?>
                <div class="notification-item d-flex justify-content-between align-items-center">
                    <div class="flex-shrink-0">
                        <img class="rounded-2" src="<?php echo e($notification->image); ?>" width="60" height="60">
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h5 class="mb-1"><?php echo e($notification->title); ?></h5>
                        <p class="mb-0 text-muted"><?php echo e($notification->created_at->diffforhumans()); ?></p>
                    </div>
                    <?php if(!$notification->status): ?>
                        <div class="flex-grow-2 ms-3">
                            <span class="icon text-danger flashit"><i class="fas fa-circle"></i></span>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="card">
                <div class="card-body">
                    <?php echo $__env->make('admin.includes.empty', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php echo e($notifications->links()); ?>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\notifications.blade.php ENDPATH**/ ?>