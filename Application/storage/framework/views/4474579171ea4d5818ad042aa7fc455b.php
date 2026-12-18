
<?php $__env->startSection('title', admin_lang('Maintenance Mode')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.system.maintenance')); ?>" method="POST"
        enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <div class="note note-warning">
            <strong><?php echo e(admin_lang('Note!')); ?></strong>
            <span><?php echo e(admin_lang('As an admin, you can still view and control your website but the visitors will redirect to the maintenance page.')); ?></span>
        </div>
        <div class="card mb-3">
            <div class="card-body p-4">
                <div class="row g-4">
                    <div class="col-12">
                        <div class="col-lg-4">
                            <label class="form-label"><?php echo e(admin_lang('Status')); ?></label>
                            <input type="checkbox" name="maintenance[status]" data-toggle="toggle" data-height="40px"
                                <?php echo e($settings->maintenance->status ? 'checked' : ''); ?>>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label"><?php echo e(admin_lang('Title')); ?></label>
                        <input name="maintenance[title]" class="form-control form-control-md"
                            value="<?php echo e($settings->maintenance->title); ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label"><?php echo e(admin_lang('Body')); ?></label>
                        <textarea name="maintenance[body]" class="form-control ckeditor" rows="8"><?php echo e($settings->maintenance->body); ?></textarea>
                    </div>
                </div>
            </div>
        </div>
    </form>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/ckeditor/ckeditor.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/libs/ckeditor/plugins/uploadAdapterPlugin.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\system\maintenance.blade.php ENDPATH**/ ?>