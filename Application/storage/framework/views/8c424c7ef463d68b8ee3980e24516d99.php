
<?php $__env->startSection('title', lang('Reset Password', 'auth')); ?>
<?php $__env->startSection('content'); ?>
    <div class="sign-box">
        <h4><?php echo e(lang('Reset Password', 'auth')); ?></h4>
        <p class="text-muted fw-light mb-4">
            <?php echo e(lang('Enter a new password to continue.', 'auth')); ?></p>
        <form action="<?php echo e(route('password.update')); ?>" method="POST">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="token" value="<?php echo e($token); ?>">
            <div class="mb-3">
                <label class="form-label"><?php echo e(lang('Email address', 'forms')); ?></label>
                <input type="email" name="email" class="form-control form-control-md" value="<?php echo e($email); ?>"
                    placeholder="<?php echo e(lang('Email address', 'forms')); ?>" readonly />
            </div>
            <div class="mb-3">
                <label class="form-label"><?php echo e(lang('Password', 'forms')); ?>

                </label>
                <input type="password" name="password" class="form-control form-control-md"
                    placeholder="<?php echo e(lang('Password', 'forms')); ?>" minlength="8" required>
            </div>
            <div class="mb-3">
                <label class="form-label"><?php echo e(lang('Confirm password', 'forms')); ?>

                </label>
                <input type="password" name="password_confirmation" class="form-control form-control-md"
                    placeholder="<?php echo e(lang('Confirm password', 'forms')); ?>" minlength="8" required>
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
            <button class="btn btn-primary ldp-btn-gradient btn-md w-100"><?php echo e(lang('Reset', 'auth')); ?></button>
        </form>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.auth', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\auth\passwords\reset.blade.php ENDPATH**/ ?>