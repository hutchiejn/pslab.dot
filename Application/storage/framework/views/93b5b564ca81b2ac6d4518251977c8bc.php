
<?php $__env->startSection('section', admin_lang('Script')); ?>
<?php $__env->startSection('title', admin_lang('Create market')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('back', route('admin.scripts.markets.index')); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.scripts.markets.store')); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <div class="card p-2 mb-3">
            <div class="card-body">
                <div class="row">
                    <div class="col-lg-12">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Market name')); ?> : <span
                                    class="red">*</span></label>
                            <input type="text" name="name" id="create_slug" class="form-control"
                                value="<?php echo e(old('name')); ?>" required autofocus />
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Slug')); ?> : <span class="red">*</span></label>
                    <div class="input-group vironeer-input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text"><?php echo e(url('scripts')); ?>?market=</span>
                        </div>
                        <input type="text" name="slug" id="show_slug" class="form-control" value="<?php echo e(old('slug')); ?>"
                            required />
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Description')); ?> :</label>
                    <textarea name="description" class="form-control" rows="4"><?php echo e(old('description')); ?></textarea>
                    <small class="form-text text-muted"><?php echo e(admin_lang('Optional description for the market')); ?></small>
                </div>
            </div>
        </div>
    </form>
    <?php $__env->startPush('top_scripts'); ?>
        <script>
            "use strict";
            let GET_SLUG_URL = "<?php echo e(route('admin.scripts.markets.slug')); ?>";
        </script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\scripts\markets\create.blade.php ENDPATH**/ ?>