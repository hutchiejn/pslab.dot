<!DOCTYPE html>
<html lang="<?php echo e(getLang()); ?>" class="psl-modal-stable psl-public-modal-theme">

<head>
    <?php echo $__env->make('global.head', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php $__env->startPush('styles'); ?>
        <?php echo app('Illuminate\Foundation\Vite')('resources/css/main.css'); ?>
    <?php $__env->stopPush(); ?>
    <?php echo $__env->make('global.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo head_code(); ?>

</head>

<body>
    <?php echo $__env->make('includes.navbar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <?php echo $__env->yieldContent('content'); ?>
    <?php echo $__env->make('includes.footer', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php $__env->startPush('scripts'); ?>
        
        <?php echo app('Illuminate\Foundation\Vite')('resources/js/main.js'); ?>

    <?php $__env->stopPush(); ?>
    <?php echo $__env->make('configurations.config', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('configurations.widgets', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('global.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</body>

</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\layouts\front.blade.php ENDPATH**/ ?>