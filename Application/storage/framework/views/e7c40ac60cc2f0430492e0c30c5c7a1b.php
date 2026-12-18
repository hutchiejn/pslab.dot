
<?php $__env->startSection('section', admin_lang('Admin')); ?>
<?php $__env->startSection('title', admin_lang('2FA Verification')); ?>
<?php $__env->startSection('content'); ?>
    <h1 class="mb-0 h3"><?php echo e(admin_lang('2FA Verification')); ?></h1>
    <p class="card-text text-muted"><?php echo e(admin_lang('Please enter the OTP code to continue')); ?></p>
    <form action="<?php echo e(route('admin.2fa.verify')); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <div class="mb-3">
            <label class="form-label"><?php echo e(admin_lang('OTP Code')); ?> </label>
            <input type="text" name="otp_code" class="form-control form-control-lg input-numeric" placeholder="• • • • • •"
                maxlength="6" required>
        </div>
        <button class="btn btn-primary btn-lg d-block w-100"><?php echo e(admin_lang('Continue')); ?></button>
    </form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.auth', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\auth\2fa.blade.php ENDPATH**/ ?>