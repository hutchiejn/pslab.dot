
<?php $__env->startSection('section', admin_lang('Blog')); ?>
<?php $__env->startSection('title', $category->name); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('back', route('categories.index')); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('categories.update', $category->id)); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <?php echo method_field('PUT'); ?>
        <div class="card p-2 mb-3">
            <div class="card-body">
                <div class="row">
                    <div class="col-lg-6">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Language')); ?> :<span class="red">*</span></label>
                            <select name="lang" class="form-select select2" required>
                                <option></option>
                                <?php $__currentLoopData = $adminLanguages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $adminLanguage): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($adminLanguage->code); ?>"
                                        <?php if($category->lang == $adminLanguage->code): ?> selected <?php endif; ?>>
                                        <?php echo e($adminLanguage->name); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Category name')); ?> : <span
                                    class="red">*</span></label>
                            <input type="text" name="name" class="form-control" value="<?php echo e($category->name); ?>"
                                required />
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Slug')); ?> : <span class="red">*</span></label>
                    <div class="input-group vironeer-input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text"><?php echo e(url('blog/categories/')); ?>/</span>
                        </div>
                        <input type="text" name="slug" class="form-control" value="<?php echo e($category->slug); ?>" required />
                    </div>
                </div>
            </div>
        </div>
    </form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\blog\categories\edit.blade.php ENDPATH**/ ?>