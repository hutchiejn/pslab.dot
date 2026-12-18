
<?php $__env->startSection('title', installer_trans('License')); ?>
<?php $__env->startSection('content'); ?>
    <div class="vironeer-steps-body">
        <p class="vironeer-form-info-text">
            <?php echo e(installer_trans('As part of protecting our products we are building our systems to validate the license for every customer, the license means your purchase code.')); ?>

        </p>
        <div class="mb-4">
            <form action="" method="POST">
                <?php echo csrf_field(); ?>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(installer_trans('Purchase Code')); ?> : <span class="required">*</span></label>
                    <input type="text" name="purchase_code" class="form-control form-control-md"
                        placeholder="<?php echo e(installer_trans('Enter your purchase code')); ?>" autocomplete="off" autofocus
                        required>
                </div>
                <button class="btn btn-primary btn-md"><?php echo e(installer_trans('Continue')); ?><i
                        class="fas fa-arrow-right ms-2"></i></button>
            </form>
        </div>
        <div class="vironeer-links">
            <h6 class="mb-3">
                <?php echo e(installer_trans('Follow the links below to learn more about licenses and how you can get it')); ?> :</h6>
            <li class="mb-1">
                <a target="_blank"
                    href="https://codecanyon.net/licenses/standard"><?php echo e(installer_trans('What The License Mean')); ?>?</a>
            </li>
            <li class="mb-1">
                <a target="__blank"
                    href="https://help.market.envato.com/hc/en-us/articles/202822600-Where-Is-My-Purchase-Code-"><?php echo e(installer_trans('Where Is My Purchase Code')); ?>?</a>
            </li>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('vironeer::layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\vironeer\Installer\resources\views\license.blade.php ENDPATH**/ ?>