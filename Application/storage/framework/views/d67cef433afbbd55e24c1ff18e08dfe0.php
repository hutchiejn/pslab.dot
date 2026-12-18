
<?php $__env->startSection('title', admin_lang('Create feature')); ?>
<?php $__env->startSection('back', route('admin.features.index')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.features.store')); ?>" method="POST" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <div class="card p-2 mb-3">
            <div class="card-body">
                <div class="vironeer-file-preview-box mb-3 bg-light p-5 text-center">
                    <div class="file-preview-box mb-3 d-none">
                        <img id="filePreview" src="#" class="rounded-3" width="150" height="150">
                    </div>
                    <button id="selectFileBtn" type="button"
                        class="btn btn-secondary mb-2"><?php echo e(admin_lang('Choose Image')); ?></button>
                    <input id="selectedFileInput" type="file" name="image" accept="image/png, image/jpg, image/jpeg"
                        hidden required>
                    <small class="text-muted d-block"><?php echo e(admin_lang('Allowed (PNG, JPG, JPEG)')); ?></small>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Language')); ?> :<span class="red">*</span></label>
                    <select id="articleLang" name="lang" class="form-select select2" required>
                        <option></option>
                        <?php $__currentLoopData = $adminLanguages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $adminLanguage): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($adminLanguage->code); ?>" <?php if(old('lang') == $adminLanguage->code): ?> selected <?php endif; ?>>
                                <?php echo e($adminLanguage->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Feature title')); ?> : <span class="red">*</span></label>
                    <input type="text" name="title" class="form-control" value="<?php echo e(old('title')); ?>" required />
                </div>
                <div class="mb-2">
                    <label class="form-label"><?php echo e(admin_lang('Feature content')); ?> :
                        <small class="text-muted">(<?php echo e(admin_lang('Max 600 characters')); ?>)</small><span
                            class="red">*</span></label>
                    <textarea name="content" rows="10" class="form-control" required><?php echo e(old('content')); ?></textarea>
                </div>
            </div>
        </div>
    </form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\others\features\create.blade.php ENDPATH**/ ?>