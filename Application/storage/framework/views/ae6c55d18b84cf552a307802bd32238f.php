
<?php $__env->startSection('title', admin_lang('Reset Password')); ?>
<?php $__env->startSection('content'); ?>
    <h1 class="mb-0 h3"><?php echo e(admin_lang('Reset Password')); ?></h1>
    <p class="card-text text-muted">
        <?php echo e(admin_lang('Enter the email address and a new password to start using your account.')); ?></p>
    <form action="<?php echo e(route('admin.password.reset.change')); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="token" value="<?php echo e($token); ?>" />
        <div class="mb-3">
            <label class="form-label"><?php echo e(admin_lang('Email Address')); ?> : <span class="red">*</span></label>
            <input type="email" name="email" value="<?php echo e($email ?? old('email')); ?>" class="form-control form-control-lg"
                required />
        </div>
        <div class="mb-3">
            <label class="form-label"><?php echo e(admin_lang('Password')); ?> : <span class="red">*</span></label>
            <input type="password" name="password" class="form-control form-control-lg" required />
        </div>
        <div class="mb-3">
            <label class="form-label"><?php echo e(admin_lang('Confirm Password')); ?> : <span class="red">*</span></label>
            <input type="password" name="password_confirmation" class="form-control form-control-lg" required />
        </div>
        <?php if (isset($component)) { $__componentOriginalff0a9fdc5428085522b49c68070c11d6 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalff0a9fdc5428085522b49c68070c11d6 = $attributes; } ?>
<?php $component = App\View\Components\Captcha::resolve([] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('captcha'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\App\View\Components\Captcha::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalff0a9fdc5428085522b49c68070c11d6)): ?>
<?php $attributes = $__attributesOriginalff0a9fdc5428085522b49c68070c11d6; ?>
<?php unset($__attributesOriginalff0a9fdc5428085522b49c68070c11d6); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalff0a9fdc5428085522b49c68070c11d6)): ?>
<?php $component = $__componentOriginalff0a9fdc5428085522b49c68070c11d6; ?>
<?php unset($__componentOriginalff0a9fdc5428085522b49c68070c11d6); ?>
<?php endif; ?>
        <button class="btn btn-primary btn-lg d-block w-100"><?php echo e(admin_lang('Reset Password')); ?></button>
    </form>
    <p class="mb-0 text-center text-muted mt-3"><?php echo e(admin_lang('Remember your password')); ?>? <a
            href="<?php echo e(route('admin.login')); ?>"><?php echo e(admin_lang('Login')); ?></a></p>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.auth', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\auth\passwords\reset.blade.php ENDPATH**/ ?>