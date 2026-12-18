
<?php $__env->startSection('title', admin_lang('Custom CSS')); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.extra.css.update')); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <textarea name="cssContent" id="cssContent" class="form-control" rows="20"><?php echo e($cssFile); ?></textarea>
    </form>
    <?php $__env->startPush('styles_libs'); ?>
        <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/codemirror/codemirror.min.css')); ?>">
        <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/codemirror/monokai.min.css')); ?>">
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/codemirror/codemirror.min.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/libs/codemirror/css.min.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/libs/codemirror/sublime.min.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\extra\custom-css.blade.php ENDPATH**/ ?>