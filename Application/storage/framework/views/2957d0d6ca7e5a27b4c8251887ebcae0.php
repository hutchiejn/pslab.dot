<?php
    $contentTitle = request()->routeIs('blog.*', 'page')
        ? html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES, 'UTF-8')
        : null;
?>
<?php echo $__env->make('configurations.metaTags', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<title><?php echo e($contentTitle ?: pageTitle($__env)); ?></title>
<link rel="icon" type="image/x-icon" href="<?php echo e(asset(data_get($settings ?? null, 'media.favicon', 'images/favicon.ico'))); ?>">
<?php echo $__env->make('global.theme-init', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('global.apple-touch-icon', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views/global/head.blade.php ENDPATH**/ ?>