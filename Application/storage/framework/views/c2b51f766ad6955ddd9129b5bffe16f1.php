<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames((['items']));

foreach ($attributes->all() as $__key => $__value) {
    if (in_array($__key, $__propNames)) {
        $$__key = $$__key ?? $__value;
    } else {
        $__newAttributes[$__key] = $__value;
    }
}

$attributes = new \Illuminate\View\ComponentAttributeBag($__newAttributes);

unset($__propNames);
unset($__newAttributes);

foreach (array_filter((['items']), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<?php if (! $__env->hasRenderedOnce('public-editorial-styles')): $__env->markAsRenderedOnce('public-editorial-styles');
$__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/blog-article.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/blog-article.css'))); ?>">
<?php $__env->stopPush(); endif; ?>

<?php
    $trail = array_values($items);
    $lastIndex = count($trail) - 1;
    $collapse = count($trail) > 3;
    $homeUrl = route('home');
?>

<?php if($trail): ?>
<nav class="public-crumb" aria-label="Breadcrumb" data-public-breadcrumb>
    <ol class="public-crumb-list" role="list">
        <?php $__currentLoopData = $trail; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $crumb): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <?php if($collapse && $index === 2): ?>
                <li class="public-crumb-collapse">
                    <details>
                        <summary aria-label="Show intermediate breadcrumb levels" title="Show intermediate breadcrumb levels">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/></svg>
                        </summary>
                        <ul class="public-crumb-menu" role="list">
                            <?php $__currentLoopData = array_slice($trail, 2, -1); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ancestor): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <li><a href="<?php echo e($ancestor['item']); ?>"><?php echo e($ancestor['name']); ?></a></li>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </ul>
                    </details>
                </li>
            <?php endif; ?>
            <?php
                $shortLabel = \App\Services\Blog\PublicBreadcrumbs::label($crumb);
                $fullLabel = $shortLabel === $crumb['name'] ? $crumb['name'] : $shortLabel.' — '.$crumb['name'];
            ?>
            <li class="public-crumb-item<?php echo e($collapse && $index >= 2 && $index < $lastIndex ? ' public-crumb-intermediate' : ''); ?><?php echo e($index === $lastIndex ? ' public-crumb-last' : ''); ?>">
                <?php if($index === $lastIndex): ?>
                    <span aria-current="page" title="<?php echo e($crumb['name']); ?>"><span class="public-crumb-label"><?php echo e($shortLabel); ?></span><span class="visually-hidden"><?php echo e($shortLabel !== $crumb['name'] ? ' — '.$crumb['name'] : ''); ?></span></span>
                <?php elseif($index === 0 && $crumb['item'] === $homeUrl): ?>
                    <a href="<?php echo e($crumb['item']); ?>" aria-label="<?php echo e($crumb['name']); ?>" title="<?php echo e($crumb['name']); ?>" class="public-crumb-home">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg>
                    </a>
                <?php else: ?>
                    <a href="<?php echo e($crumb['item']); ?>" aria-label="<?php echo e($fullLabel); ?>" title="<?php echo e($crumb['name']); ?>"><span class="public-crumb-label"><?php echo e($shortLabel); ?></span></a>
                <?php endif; ?>
            </li>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </ol>
</nav>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\components\public-breadcrumbs.blade.php ENDPATH**/ ?>