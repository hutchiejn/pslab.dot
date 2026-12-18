
<?php $__env->startSection('title', $faq->title); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('back', route('admin.faqs.index')); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.faqs.update', $faq->id)); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <?php echo method_field('PUT'); ?>
        <div class="card p-2 mb-3">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Language')); ?> :<span class="red">*</span></label>
                    <select name="lang" class="form-select select2" required>
                        <option></option>
                        <?php $__currentLoopData = $adminLanguages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $adminLanguage): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($adminLanguage->code); ?>" <?php if($faq->lang == $adminLanguage->code): ?> selected <?php endif; ?>>
                                <?php echo e($adminLanguage->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Title')); ?> : <span class="red">*</span></label>
                    <input type="text" name="title" class="form-control" value="<?php echo e($faq->title); ?>" required />
                </div>
                <div class="mb-2">
                    <label class="form-label"><?php echo e(admin_lang('Content')); ?> :
                        <span class="red">*</span></label>
                    <textarea name="content" class="ckeditor"><?php echo e($faq->content); ?></textarea>
                </div>
            </div>
        </div>
    </form>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/ckeditor/ckeditor.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/libs/ckeditor/plugins/uploadAdapterPlugin.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\others\faqs\edit.blade.php ENDPATH**/ ?>