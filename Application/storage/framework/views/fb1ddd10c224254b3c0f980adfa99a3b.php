<?php $__env->startSection('title', lang('Blog categories', 'blog')); ?>
<?php $__env->startSection('editorial_listing', '1'); ?>
<?php if (! $__env->hasRenderedOnce('public-editorial-styles')): $__env->markAsRenderedOnce('public-editorial-styles');
$__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/blog-article.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/blog-article.css'))); ?>">
<?php $__env->stopPush(); endif; ?>
<?php $__env->startSection('content'); ?>
    <?php echo ads_blog_page_top(); ?>

    <main id="main-content" tabindex="-1" class="section-body editorial-blog editorial-listing" aria-labelledby="editorial-blog-title" data-editorial-blog data-editorial-listing-v2>
        <?php if (isset($component)) { $__componentOriginal60d56938df787e8c775c117329c7b0e7 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal60d56938df787e8c775c117329c7b0e7 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.public-breadcrumbs','data' => ['items' => [
            ['name' => 'Home', 'item' => route('home')],
            ['name' => 'Blog', 'item' => route('blog.index')],
            ['name' => 'Categories', 'item' => route('blog.categories')],
        ]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('public-breadcrumbs'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['items' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([
            ['name' => 'Home', 'item' => route('home')],
            ['name' => 'Blog', 'item' => route('blog.index')],
            ['name' => 'Categories', 'item' => route('blog.categories')],
        ])]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal60d56938df787e8c775c117329c7b0e7)): ?>
<?php $attributes = $__attributesOriginal60d56938df787e8c775c117329c7b0e7; ?>
<?php unset($__attributesOriginal60d56938df787e8c775c117329c7b0e7); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal60d56938df787e8c775c117329c7b0e7)): ?>
<?php $component = $__componentOriginal60d56938df787e8c775c117329c7b0e7; ?>
<?php unset($__componentOriginal60d56938df787e8c775c117329c7b0e7); ?>
<?php endif; ?>
        <header class="editorial-listing-heading">
            <div>
                <p class="editorial-kicker">Tradeless / <?php echo e(lang('Blog', 'blog')); ?></p>
                <h1 id="editorial-blog-title"><?php echo e(lang('Categories', 'blog')); ?></h1>
                <p class="editorial-listing-lead">Browse articles by category.</p>
            </div>
            <a class="editorial-action" href="<?php echo e(route('blog.index')); ?>"><span aria-hidden="true" class="editorial-listing-arrow">←</span> Browse all articles</a>
        </header>
        <div class="editorial-listing-grid">
            <?php $__empty_1 = true; $__currentLoopData = $blogCategories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $blogCategory): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <article class="editorial-listing-card">
                    <h2 class="editorial-section-title"><a href="<?php echo e(route('blog.category', $blogCategory->slug)); ?>"><?php echo e($blogCategory->name); ?></a></h2>
                    <div class="editorial-listing-card-footer"><span>Browse articles</span><span aria-hidden="true" class="editorial-listing-arrow">→</span></div>
                </article>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <p><?php echo e(lang('No categories found', 'blog')); ?></p>
            <?php endif; ?>
        </div>
    </main>
    <?php echo ads_blog_page_bottom(); ?>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\blog\categories.blade.php ENDPATH**/ ?>