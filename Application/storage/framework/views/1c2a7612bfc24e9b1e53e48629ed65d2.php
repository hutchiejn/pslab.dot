<?php $__env->startSection('editorial_listing', '1'); ?>
<?php $__env->startSection('canonical', $canonical); ?>
<?php if($filtered): ?>
    <?php $__env->startSection('robots_noindex', '1'); ?>
<?php endif; ?>
<?php $__env->startSection('title', lang('Blog Articles', 'blog')); ?>
<?php if (! $__env->hasRenderedOnce('public-editorial-styles')): $__env->markAsRenderedOnce('public-editorial-styles');
$__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/blog-article.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/blog-article.css'))); ?>">
<?php $__env->stopPush(); endif; ?>
<?php $__env->startSection('content'); ?>
    <?php echo ads_blog_page_top(); ?>

    <?php echo $__env->make('blog.includes.listing', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo ads_blog_page_bottom(); ?>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\blog\articles.blade.php ENDPATH**/ ?>