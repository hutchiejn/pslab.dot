
<?php $__env->startSection('section', admin_lang('Settings')); ?>
<?php $__env->startSection('title', admin_lang('Edit | ') . $engine->name); ?>
<?php $__env->startSection('back', route('admin.settings.engines.index')); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.settings.engines.update', $engine->id)); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <div class="row">
            <div class="col-lg-7">
                <div class="card custom-card mb-4">
                    <div class="card-body p-4">
                        <div class="vironeer-file-preview-box bg-light mb-3 p-4 text-center">
                            <div class="file-preview-box mb-3">
                                <img id="filePreview" src="<?php echo e(asset($engine->logo)); ?>" height="100">
                            </div>
                        </div>
                        <div class="row g-3 mb-2">
                            <div class="col-lg-6">
                                <label class="form-label"><?php echo e(admin_lang('Name')); ?> : </label>
                                <input class="form-control" name="name" value="<?php echo e($engine->name); ?>" required>
                            </div>
                            <div class="col-lg-6">
                                <label class="form-label"><?php echo e(admin_lang('Status')); ?> :</label>
                                <input type="checkbox" name="status" data-toggle="toggle"
                                    <?php echo e($engine->isActive() ? 'checked' : ''); ?>>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card custom-card mb-4">
                    <div class="card-header">
                        <i class="fa-solid fa-key me-2"></i><?php echo e(admin_lang('Credentials')); ?>

                    </div>
                    <div class="card-body p-4">
                        <div class="row g-3 mb-2">
                            <?php $__currentLoopData = $engine->credentials; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <div class="col-lg-12">
                                    <label class="form-label capitalize"><?php echo e(str_replace('_', ' ', $key)); ?> :</label>
                                    <input type="text" name="credentials[<?php echo e($key); ?>]"
                                        value="<?php echo e(demoMode() ? '' : $value); ?>" class="form-control remove-spaces">
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>
                </div>
                <?php if($engine->instructions): ?>
                    <div class="card custom-card">
                        <div class="card-header">
                            <i class="far fa-question-circle me-2"></i><?php echo e(admin_lang('Instructions')); ?>

                        </div>
                        <div class="card-body">
                            <?php echo str_replace('[URL]', url('/'), $engine->instructions); ?>

                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-lg-5">
                <div class="card custom-card mb-4">
                    <div class="card-header"><?php echo e(admin_lang('Filters')); ?></div>
                    <div class="card-body p-4">
                        <p><?php echo e(admin_lang('Enter the words that you do not want to allow to be generated (bad words, sexual words, etc...)')); ?>

                        </p>
                        <input type="text" name="filters" class="form-control tags-input"
                            placeholder="<?php echo e(admin_lang('Enter the words')); ?>" value="<?php echo e($engine->filters); ?>">
                    </div>
                </div>
                <div class="card custom-card mb-4">
                    <div class="card-header"><?php echo e(admin_lang('Sizes')); ?></div>
                    <div class="card-body p-4">
                        <input type="text" name="sizes" class="form-control sizes-input"
                            placeholder="<?php echo e(admin_lang('Enter the sizes')); ?>" value="<?php echo e($engine->sizes); ?>">
                    </div>
                </div>
                <div class="card custom-card mb-4">
                    <div class="card-header"><?php echo e(admin_lang('Art Styles')); ?></div>
                    <div class="card-body p-4">
                        <input type="text" name="art_styles" class="form-control tags-input"
                            placeholder="<?php echo e(admin_lang('Enter the art styles')); ?>" value="<?php echo e($engine->art_styles); ?>">
                    </div>
                </div>
                <div class="card custom-card mb-4">
                    <div class="card-header"><?php echo e(admin_lang('Lightning Styles')); ?></div>
                    <div class="card-body p-4">
                        <input type="text" name="lightning_styles" class="form-control tags-input"
                            placeholder="<?php echo e(admin_lang('Enter the lightning styles')); ?>"
                            value="<?php echo e($engine->lightning_styles); ?>">
                    </div>
                </div>
                <div class="card custom-card mb-4">
                    <div class="card-header"><?php echo e(admin_lang('Moods')); ?></div>
                    <div class="card-body p-4">
                        <input type="text" name="moods" class="form-control tags-input"
                            placeholder="<?php echo e(admin_lang('Enter the moods')); ?>" value="<?php echo e($engine->moods); ?>">
                    </div>
                </div>
            </div>
        </div>
    </form>
    <?php $__env->startPush('styles_libs'); ?>
        <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/tags-input/bootstrap-tagsinput.css')); ?>">
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/tags-input/bootstrap-tagsinput.min.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('scripts'); ?>
        <script>
            "use strict";
            $(function() {
                let tagsInput = $('.tags-input');
                tagsInput.tagsinput({
                    cancelConfirmKeysOnEmpty: false
                });
                tagsInput.on('beforeItemAdd', function(event) {
                    if (!/^[a-zA-Z-0-9, ]+$/.test(event.item)) {
                        event.cancel = true;
                        toastr.error('<?php echo e(admin_lang('Enter the filters without any symbols')); ?>');
                    }
                });

                let sizesInput = $('.sizes-input');
                sizesInput.tagsinput({
                    cancelConfirmKeysOnEmpty: false
                });
                sizesInput.on('beforeItemAdd', function(event) {
                    if (!/^\d+([x:]\d+)$/.test(event.item)) {
                        event.cancel = true;
                        toastr.error('<?php echo e(admin_lang('The size format is invalid')); ?>');
                    }
                });
            });
        </script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\settings\engines\edit.blade.php ENDPATH**/ ?>