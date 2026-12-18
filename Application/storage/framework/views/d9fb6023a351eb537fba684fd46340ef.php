
<?php $__env->startSection('title', admin_lang('Edit Language | ') . $language->name); ?>
<?php $__env->startSection('section', admin_lang('Settings')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('back', route('admin.settings.languages.index')); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.settings.languages.update', $language->id)); ?>" method="POST"
        enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <?php echo method_field('PUT'); ?>
        <div class="card">
            <div class="card-body">
                <div class="vironeer-file-preview-box mb-3 bg-light p-4 text-center">
                    <div class="file-preview-box mb-3">
                        <img id="filePreview" src="<?php echo e(asset($language->flag)); ?>" class="rounded-3" alt="<?php echo e($language->name); ?>"
                            width="100" height="100">
                    </div>
                    <button id="selectFileBtn" type="button"
                        class="btn btn-secondary mb-2"><?php echo e(admin_lang('Choose Flag')); ?></button>
                    <input id="selectedFileInput" type="file" name="flag" accept="image/png, image/jpg, image/jpeg"
                        hidden>
                    <small class="text-muted d-block"><?php echo e(admin_lang('Allowed (PNG, JPG, JPEG)')); ?></small>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Name')); ?> : <span class="red">*</span></label>
                    <input type="text" name="name" class="form-control" value="<?php echo e($language->name); ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Direction')); ?> : <span class="red">*</span></label>
                    <select name="direction" class="form-select">
                        <option value="1" <?php echo e($language->direction == 1 ? 'selected' : ''); ?>><?php echo e(admin_lang('LTR')); ?>

                        </option>
                    </select>
                </div>
                <div class="mb-0 form-check">
                    <input class="form-check-input" type="checkbox" name="is_default" id="is_default"
                        <?php echo e(env('DEFAULT_LANGUAGE') == $language->code ? 'checked' : ''); ?>>
                    <label class="form-check-label" for="is_default"><?php echo e(admin_lang('Default language')); ?></label>
                </div>
            </div>
        </div>
    </form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\settings\languages\edit.blade.php ENDPATH**/ ?>