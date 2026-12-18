
<link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/bootstrap/bootstrap.min.css')); ?>">
<link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/fontawesome/fontawesome.min.css')); ?>">
<link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/vironeer/toastr/css/vironeer-toastr.min.css')); ?>">
<link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/aos/aos.min.css')); ?>">
<?php echo $__env->yieldPushContent('styles_libs'); ?>

<?php echo app('Illuminate\Foundation\Vite')('resources/css/app.css'); ?>
<link rel="stylesheet" href="<?php echo e(asset('assets/extra/css/toasts.css')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/css/toasts.css'))); ?>">
<?php echo $__env->yieldPushContent('styles'); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views/global/styles.blade.php ENDPATH**/ ?>