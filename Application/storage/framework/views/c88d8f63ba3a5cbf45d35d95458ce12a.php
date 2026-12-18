<?php
    $oauthReturnTo = old('return_to', $returnTo ?? request()->query('return_to'));
?>

<?php if($oauthProviders->count() > 0): ?>
    <div class="login-with mt-3">
        <div class="login-with-divider mb-3">
            <span><?php echo e(lang('Or With', 'auth')); ?></span>
        </div>
        <div class="row row-cols-1 row-cols-sm-<?php echo e($oauthProviders->count() > 1 ? 2 : 1); ?> g-3">
            <?php $__currentLoopData = $oauthProviders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $oauthProvider): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="col">
                    <a href="<?php echo e(route('oauth.login', ['provider' => $oauthProvider->alias, 'return_to' => $oauthReturnTo])); ?>"
                        class="btn btn-social btn-md w-100 text-center">
                        <img src="<?php echo e(asset($oauthProvider->logo)); ?>" class="me-1" width="25px" height="25px">
                        <?php echo e(lang($oauthProvider->name, 'auth')); ?>

                    </a>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </div>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views/components/oauth-buttons.blade.php ENDPATH**/ ?>