<!DOCTYPE html>
<html lang="<?php echo e(getLang()); ?>">

<head>
    <?php echo $__env->make('admin.includes.head', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/bootstrap/bootstrap.min.css')); ?>" />
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/fontawesome/fontawesome.min.css')); ?>" />
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/vironeer/toastr/css/vironeer-toastr.min.css')); ?>">
    
    <?php echo app('Illuminate\Foundation\Vite')('resources/css/admin.css'); ?>
</head>

<body>
    <div class="vironeer-sign-container">
        <div class="vironeer-sign-form">
            <a href="<?php echo e(route('admin.index')); ?>" class="vironeer-sign-logo">
                <img src="<?php echo e(asset($settings->media->dark_logo ?? 'images/dark-logo.jpg')); ?>" 
                     alt="<?php echo e($settings->general->site_name ?? 'Admin'); ?>" 
                     onerror="this.onerror=null; this.src='<?php echo e(asset('images/dark-logo.jpg')); ?>';" />
            </a>
            <div class="card">
                <?php echo $__env->yieldContent('content'); ?>
            </div>
        </div>
    </div>
    <script src="<?php echo e(asset('assets/vendor/libs/jquery/jquery.min.js')); ?>"></script>
    <script src="<?php echo e(asset('assets/vendor/libs/bootstrap/bootstrap.bundle.min.js')); ?>"></script>
    <script src="<?php echo e(asset('assets/vendor/libs/vironeer/toastr/js/vironeer-toastr.min.js')); ?>"></script>
    <script src="<?php echo e(assetWithVersion('assets/vendor/admin/js/app.js')); ?>"></script>
    <?php echo app('toastr')->render(); ?>
    <?php if($errors->any()): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    toastr.error('<?php echo e($error); ?>')
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            });
        </script>
    <?php elseif(session('status')): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                toastr.success('<?php echo e(session('status')); ?>')
            });
        </script>
    <?php endif; ?>
</body>

</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\layouts\auth.blade.php ENDPATH**/ ?>