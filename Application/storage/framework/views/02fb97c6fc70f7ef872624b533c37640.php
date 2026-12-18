<?php $__env->startSection('editorial_listing', '1'); ?>
<?php if (! $__env->hasRenderedOnce('public-editorial-styles')): $__env->markAsRenderedOnce('public-editorial-styles');
$__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/blog-article.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/blog-article.css'))); ?>">
<?php $__env->stopPush(); endif; ?>

<?php $__env->startSection('title', $cluster['title']); ?>
<?php $__env->startSection('description', $cluster['description']); ?>
<?php $__env->startSection('canonical', route($clusterKey . '.index')); ?>

<?php $__env->startSection('content'); ?>
    <main id="main-content" tabindex="-1" class="section-body editorial-blog editorial-listing editorial-learning" data-editorial-topic-v2 aria-labelledby="guide-hub-title">
        <?php echo $__env->make('guides.hub-header', ['headingId' => 'guide-hub-title', 'intro' => $cluster['intro']], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

        <?php echo $__env->make('guides.cards', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        <?php echo $__env->make('guides.related-tools', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

        <nav class="editorial-listing-categories editorial-guide-links" aria-label="Continue learning">
            <?php if(isset($cluster['tutorial']) && data_get($settings, 'actions.blog_status')): ?>
                <a class="link text-reset text-decoration-underline" href="<?php echo e(route('blog.article', $cluster['tutorial'])); ?>">TradingView Integration Tutorial</a>
            <?php endif; ?>
            <?php $__currentLoopData = $cluster['hub_links']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $name => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <a class="link text-reset text-decoration-underline" href="<?php echo e(route($name)); ?>"><?php echo e($label); ?></a>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </nav>
    </main>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\guides\index.blade.php ENDPATH**/ ?>