
<?php $__env->startSection('title', lang('2FA Verification', 'auth')); ?>
<?php $__env->startSection('content'); ?>
    <div class="sign-box">
        <h4><?php echo e(lang('2FA Verification', 'auth')); ?></h4>
        <p class="text-muted fw-light mb-4"><?php echo e(lang('Please enter the OTP code to continue', 'auth')); ?></p>
        <form action="<?php echo e(route('2fa.verify')); ?>" method="POST">
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <input type="text" name="otp_code" class="form-control form-control-md input-numeric" placeholder="••• •••"
                    maxlength="6" required>
            </div>
            <button class="btn btn-primary ldp-btn-gradient btn-lg w-100"><?php echo e(lang('Continue', 'auth')); ?></button>
        </form>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.auth', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\auth\2fa.blade.php ENDPATH**/ ?>