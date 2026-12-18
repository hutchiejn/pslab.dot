<?php $__env->startPush('head'); ?>
    <script type="application/ld+json"><?php echo \App\Services\Blog\LearningSeo::json(\App\Services\Blog\LearningSeo::collection($cluster['heading'], route($clusterKey.'.index'), array_map(fn ($item) => ['name' => $item['label'], 'url' => $item['url']], array_values($hubGuides)))); ?></script>
<?php $__env->stopPush(); ?>
<?php if (isset($component)) { $__componentOriginal93dc87e4c461a3a7f35ae4257a0fa643 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal93dc87e4c461a3a7f35ae4257a0fa643 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.guide-breadcrumbs','data' => ['items' => [
    ['name' => 'Home', 'item' => route('home')],
    ['name' => 'Learn', 'item' => route('learn.index')],
    ['name' => $cluster['heading'], 'item' => route($clusterKey.'.index')],
]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('guide-breadcrumbs'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['items' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([
    ['name' => 'Home', 'item' => route('home')],
    ['name' => 'Learn', 'item' => route('learn.index')],
    ['name' => $cluster['heading'], 'item' => route($clusterKey.'.index')],
])]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal93dc87e4c461a3a7f35ae4257a0fa643)): ?>
<?php $attributes = $__attributesOriginal93dc87e4c461a3a7f35ae4257a0fa643; ?>
<?php unset($__attributesOriginal93dc87e4c461a3a7f35ae4257a0fa643); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal93dc87e4c461a3a7f35ae4257a0fa643)): ?>
<?php $component = $__componentOriginal93dc87e4c461a3a7f35ae4257a0fa643; ?>
<?php unset($__componentOriginal93dc87e4c461a3a7f35ae4257a0fa643); ?>
<?php endif; ?>
<header class="editorial-listing-heading">
    <div>
        <p class="editorial-kicker">Tradeless / Learn</p>
        <h1 id="<?php echo e($headingId); ?>"><?php echo e($cluster['heading']); ?></h1>
        <p class="editorial-listing-lead"><?php echo e($intro); ?></p>
        <p class="editorial-guide-count"><?php echo e(count($hubGuides)); ?> core <?php echo e(Str::plural('guide', count($hubGuides))); ?> · <?php echo e($publishedCount); ?> published <?php echo e(Str::plural('article', $publishedCount)); ?></p>
    </div>
    <form action="<?php echo e(route('learn.index')); ?>" method="GET" role="search" aria-label="Search this topic" class="editorial-listing-search">
        <input type="hidden" name="topic" value="<?php echo e($clusterKey); ?>">
        <label for="topic-search" class="visually-hidden">Search this topic</label>
        <button type="submit" aria-label="Find guides"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></button>
        <input type="search" name="q" id="topic-search" maxlength="120" placeholder="Search this topic…">
    </form>
</header>
<nav class="editorial-listing-tabs" aria-label="Learning topics">
    <a href="<?php echo e(route('learn.index')); ?>">All topics</a>
    <?php $__currentLoopData = config('guide-clusters'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <a href="<?php echo e(route($key.'.index')); ?>" <?php if($key === $clusterKey): ?> aria-current="page" <?php endif; ?>><?php echo e($item['heading']); ?></a>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</nav>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\guides\hub-header.blade.php ENDPATH**/ ?>