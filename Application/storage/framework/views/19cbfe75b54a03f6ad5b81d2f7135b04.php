
<?php $__env->startSection('title', lang('Complete registration', 'auth')); ?>
<?php $__env->startSection('content'); ?>
    <div class="sign-box sign-box-wide">
        <h4><?php echo e(lang('Complete registration', 'auth')); ?></h4>
        <p class="text-muted fw-light mb-4">
            <?php echo e(lang('We need a little more information to complete your registration.', 'auth')); ?></p>
        <form action="<?php echo e(route('complete.registration', $token)); ?>" method="POST">
            <?php echo csrf_field(); ?>
            <div class="row row-cols-1 row-cols-md-2 g-3 mb-3">
                <div class="col">
                    <label class="form-label"><?php echo e(lang('First Name', 'forms')); ?></label>
                    <input type="firstname" name="firstname" class="form-control form-control-md"
                        value="<?php echo e($data['firstname'] ?? old('firstname')); ?>" placeholder="<?php echo e(lang('First Name', 'forms')); ?>"
                        maxlength="50" required>
                </div>
                <div class="col">
                    <label class="form-label"><?php echo e(lang('Last Name', 'forms')); ?></label>
                    <input id="lastname" type="lastname" name="lastname" class="form-control form-control-md"
                        value="<?php echo e($data['lastname'] ?? old('lastname')); ?>" placeholder="<?php echo e(lang('Last Name', 'forms')); ?>"
                        maxlength="50" required>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label"><?php echo e(lang('Email address', 'forms')); ?></label>
                <input type="email" name="email" class="form-control form-control-md"
                    value="<?php echo e($data['email'] ?? old('email')); ?>" placeholder="<?php echo e(lang('Email address', 'forms')); ?>"
                    required>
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
            <?php if($settings->general->terms_of_service_link): ?>
                <div class="mb-3">
                    <div class="form-check">
                        <input id="terms" name="terms" class="form-check-input" type="checkbox"
                            <?php echo e(old('terms') ? 'checked' : ''); ?> required>
                        <label class="form-check-label">
                            <?php echo e(lang('I agree to the', 'auth')); ?> <a href="<?php echo e($settings->general->terms_of_service_link); ?>"
                                class="link link-primary"><?php echo e(lang('terms of service', 'auth')); ?></a>
                        </label>
                    </div>
                </div>
            <?php endif; ?>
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
            <button class="btn btn-primary ldp-btn-gradient btn-md w-100"><?php echo e(lang('Sign Up', 'auth')); ?></button>
        </form>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.auth', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\auth\complete.blade.php ENDPATH**/ ?>