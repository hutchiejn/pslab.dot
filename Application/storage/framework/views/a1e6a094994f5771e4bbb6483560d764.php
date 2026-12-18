<?php echo $__env->yieldPushContent('top_scripts'); ?>
<script src="<?php echo e(asset('assets/vendor/libs/jquery/jquery.min.js')); ?>"></script>
<script src="<?php echo e(asset('assets/vendor/libs/bootstrap/bootstrap.bundle.min.js')); ?>"></script>
<script src="<?php echo e(asset('assets/vendor/libs/vironeer/toastr/js/vironeer-toastr.min.js')); ?>"></script>
<script src="<?php echo e(asset('assets/vendor/libs/aos/aos.min.js')); ?>"></script>
<?php echo $__env->yieldPushContent('scripts_libs'); ?>


<?php echo app('Illuminate\Foundation\Vite')('resources/js/app.js'); ?>

<?php echo $__env->yieldPushContent('scripts'); ?>
<?php echo app('toastr')->render(); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\global\scripts.blade.php ENDPATH**/ ?>