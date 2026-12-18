
<?php $__env->startSection('title', lang('Sign Up', 'auth')); ?>
<?php $__env->startSection('content'); ?>
    <?php
        $resolvedReturnTo = old('return_to', $returnTo ?? request()->query('return_to'));
    ?>
    <div class="sign-box">
        <h4><?php echo e(lang('Sign Up', 'auth')); ?></h4>
        <p class="text-muted fw-light mb-4"><?php echo e(lang('Enter your details to create an account.', 'auth')); ?>.</p>
        <form action="<?php echo e(route('register')); ?>" method="POST">
            <?php echo csrf_field(); ?>
            <?php if(!empty($resolvedReturnTo)): ?>
                <input type="hidden" name="return_to" value="<?php echo e($resolvedReturnTo); ?>">
            <?php endif; ?>
            <div class="mb-3">
                <label class="form-label"><?php echo e(lang('Email address', 'forms')); ?></label>
                <input type="email" name="email" class="form-control form-control-md" value="<?php echo e(old('email')); ?>"
                    placeholder="<?php echo e(lang('Email address', 'forms')); ?>" required>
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
                        <label class="form-check-label" for="terms">
                            <?php echo e(lang('I agree to the', 'auth')); ?> <a href="<?php echo e($settings->general->terms_of_service_link); ?>"
                                class="link link-primary" target="_blank"><?php echo e(lang('terms of service', 'auth')); ?></a>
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
        <?php if (isset($component)) { $__componentOriginal894ddbf877751c65a19dd54968540c05 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal894ddbf877751c65a19dd54968540c05 = $attributes; } ?>
<?php $component = App\View\Components\OauthButtons::resolve([] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('oauth-buttons'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\App\View\Components\OauthButtons::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal894ddbf877751c65a19dd54968540c05)): ?>
<?php $attributes = $__attributesOriginal894ddbf877751c65a19dd54968540c05; ?>
<?php unset($__attributesOriginal894ddbf877751c65a19dd54968540c05); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal894ddbf877751c65a19dd54968540c05)): ?>
<?php $component = $__componentOriginal894ddbf877751c65a19dd54968540c05; ?>
<?php unset($__componentOriginal894ddbf877751c65a19dd54968540c05); ?>
<?php endif; ?>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.auth', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\auth\register.blade.php ENDPATH**/ ?>