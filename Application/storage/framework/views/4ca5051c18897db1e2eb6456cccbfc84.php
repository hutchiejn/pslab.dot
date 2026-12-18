
<?php $__env->startSection('title', admin_lang('PopUp Notice')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.extra.notice.update')); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <div class="card">
            <div class="card-body my-2">
                <div class="row">
                    <div class="col-lg-2">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Status')); ?> :</label>
                            <input type="checkbox" name="popup[status]" data-toggle="toggle"
                                <?php echo e($settings->popup->status ? 'checked' : ''); ?>>
                        </div>
                    </div>
                </div>
                <div class="mb-0">
                    <label class="form-label"><?php echo e(admin_lang('PopUp description')); ?> :</label>
                    <textarea name="popup[body]" rows="10" class="form-control ckeditor"><?php echo e($settings->popup->body); ?></textarea>
                </div>
            </div>
        </div>
    </form>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/ckeditor/ckeditor.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/libs/ckeditor/plugins/uploadAdapterPlugin.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\extra\popup-notice.blade.php ENDPATH**/ ?>