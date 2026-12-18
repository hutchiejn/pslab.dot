<!DOCTYPE html>
<html lang="<?php echo e(getLang()); ?>" class="psl-modal-stable psl-public-modal-theme <?php echo $__env->yieldContent('html_class'); ?>" data-default-theme="<?php echo $__env->yieldContent('default_theme'); ?>">

<head>
    <?php echo $__env->make('global.head', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php $__env->startPush('styles'); ?>
        <?php echo app('Illuminate\Foundation\Vite')('resources/css/main.css'); ?>
    <?php $__env->stopPush(); ?>
    <?php echo $__env->make('global.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo head_code(); ?>

</head>

<body>
    <?php if(trim($__env->yieldContent('editorial_listing')) === '1'): ?>
        <a class="editorial-skip-link" href="#main-content">Skip to main content</a>
    <?php endif; ?>
    <?php echo $__env->make('includes.navbar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    
    <?php if (! (trim($__env->yieldContent('editorial_listing')) === '1')): ?>
    <div class="ldp-bg-grid" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-1" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-2" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-3" aria-hidden="true"></div>
    
    <?php endif; ?>

    <div class="section <?php if(trim($__env->yieldContent('editorial_listing')) === '1'): ?> editorial-listing-section <?php endif; ?>">
        <div class="container">
            <div class="section-inner" <?php if (! (trim($__env->yieldContent('editorial_listing')) === '1')): ?> data-aos="fade-zoom-in" data-aos-duration="2000" <?php endif; ?>>
                <?php echo $__env->yieldContent('content'); ?>
            </div>
        </div>
    </div>
    
    <?php echo $__env->make('includes.footer', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php $__env->startPush('scripts'); ?>
        
        <?php echo app('Illuminate\Foundation\Vite')('resources/js/main.js'); ?>
    <?php $__env->stopPush(); ?>
    <?php echo $__env->make('configurations.config', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('configurations.widgets', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('global.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</body>

</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\layouts\single.blade.php ENDPATH**/ ?>