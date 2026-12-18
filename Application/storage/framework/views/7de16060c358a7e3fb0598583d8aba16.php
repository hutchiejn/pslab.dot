
<?php $__env->startSection('section', admin_lang('Settings')); ?>
<?php $__env->startSection('title', admin_lang('Edit Captcha Provider')); ?>
<?php $__env->startSection('back', route('admin.settings.captcha-providers.index')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.settings.captcha-providers.update', $captchaProvider->id)); ?>"
        method="POST">
        <?php echo csrf_field(); ?>
        <div class="card mb-4">
            <div class="card-body">
                <div class="vironeer-file-preview-box bg-light mb-3 p-4 text-center">
                    <div class="file-preview-box mb-3">
                        <img id="filePreview" src="<?php echo e(asset($captchaProvider->logo)); ?>" height="100px" height="100px">
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Name')); ?> </label>
                        <input class="form-control" value="<?php echo e(admin_lang($captchaProvider->name)); ?>" disabled>
                    </div>

                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Status')); ?> </label>
                        <input type="checkbox" name="status" data-toggle="toggle"
                            <?php echo e($captchaProvider->isActive() ? 'checked' : ''); ?>>
                    </div>
                </div>
            </div>
        </div>
        <?php if($captchaProvider->instructions): ?>
            <div class="card mb-4">
                <div class="card-header">
                    <i class="far fa-question-circle me-2"></i>
                    <?php echo e(admin_lang('Instructions')); ?>

                </div>
                <div class="card-body">
                    <?php echo str_replace('[URL]', url('/'), $captchaProvider->instructions); ?>

                </div>
            </div>
        <?php endif; ?>
        <div class="card mb-4">
            <div class="card-header">
                <i class="fa fa-cog me-2"></i>
                <?php echo e(admin_lang('Settings')); ?>

            </div>
            <div class="card-body">
                <div class="row g-3 pb-2">
                    <?php $__currentLoopData = $captchaProvider->settings; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="col-lg-12">
                            <label class="form-label capitalize">
                                <?php echo e(admin_lang(str_replace('_', ' ', $key))); ?>

                            </label>
                            <input type="text" name="settings[<?php echo e($key); ?>]" value="<?php echo e(demo($value)); ?>"
                                class="form-control remove-spaces">
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
        </div>
    </form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\settings\captcha-providers\edit.blade.php ENDPATH**/ ?>