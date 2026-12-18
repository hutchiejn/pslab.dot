
<?php $__env->startSection('title', installer_trans('Requirements')); ?>
<?php $__env->startSection('content'); ?>
    <div class="vironeer-steps-body">
        <?php $__currentLoopData = $extensions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $extension): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <div class="vironeer-steps-req">
                <p class="mb-0"><?php echo e($extension); ?></p>
                <?php if(extensionAvailability($extension)): ?>
                    <div class="vironeer-steps-req-success">
                        <i class="fa fa-check"></i>
                    </div>
                <?php else: ?>
                    <div class="vironeer-steps-req-fail">
                        <i class="fa fa-times"></i>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        <div class="mt-3">
            <?php if(!$error): ?>
                <div class="alert alert-success">
                    <i class="fa fa-check-circle me-2"></i>
                    <?php echo e(installer_trans('All extensions are enabled you can continue to next step')); ?>

                </div>
                <form action="<?php echo e(route('install.requirements')); ?>" method="POST">
                    <?php echo csrf_field(); ?>
                    <button class="btn btn-primary btn-md"><?php echo e(installer_trans('Continue')); ?><i
                            class="fas fa-arrow-right ms-2"></i></button>
                </form>
            <?php else: ?>
                <div class="alert alert-danger">
                    <i class="fa fa-times-circle me-2"></i>
                    <?php echo e(installer_trans('Some extensions are required please enable them before you can continue.')); ?>

                </div>
                <button class="btn btn-primary btn-md" disabled><?php echo e(installer_trans('Continue')); ?><i
                        class="fas fa-arrow-right ms-2"></i></button>
            <?php endif; ?>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('vironeer::layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\vironeer\Installer\resources\views\requirements.blade.php ENDPATH**/ ?>