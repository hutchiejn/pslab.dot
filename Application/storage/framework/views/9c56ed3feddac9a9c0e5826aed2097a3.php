<?php
    $pillarUrl = route($clusterKey . '.show', $slug);
    $canonical = isset($articleSlug) ? route($clusterKey . '.article', [$slug, $articleSlug]) : $pillarUrl;
    $breadcrumbs = [
        ['name' => 'Home', 'item' => route('home')],
        ['name' => 'Learn', 'item' => route('learn.index')],
        ['name' => $cluster['heading'], 'item' => route($clusterKey . '.index')],
    ];

    if (isset($parentGuide)) {
        $breadcrumbs[] = ['name' => $parentGuide['label'], 'item' => $pillarUrl];
    } elseif (isset($guide['parent'])) {
        $breadcrumbs[] = [
            'name' => config($clusterKey . '.' . $guide['parent'] . '.label'),
            'item' => route($clusterKey . '.show', $guide['parent']),
        ];
    }
    $breadcrumbs[] = ['name' => $guide['label'], 'item' => $canonical];
?>

<?php $__env->startSection('title', $guide['title']); ?>
<?php $__env->startSection('description', $guide['summary']); ?>
<?php $__env->startSection('canonical', $canonical); ?>

<?php $__env->startSection('content'); ?>
    <main class="section-body text-muted" aria-labelledby="guide-title">
        <?php if (isset($component)) { $__componentOriginal93dc87e4c461a3a7f35ae4257a0fa643 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal93dc87e4c461a3a7f35ae4257a0fa643 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.guide-breadcrumbs','data' => ['items' => $breadcrumbs]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('guide-breadcrumbs'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['items' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($breadcrumbs)]); ?>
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

        <article class="card-v text-muted">
            <header class="mb-4">
                <h1 id="guide-title"><?php echo e($guide['title']); ?></h1>
                <p class="mb-0"><?php echo e($guide['summary']); ?></p>
            </header>

            <?php if (! (isset($parentGuide))): ?>
                <?php echo $__env->make('guides.supporting', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php endif; ?>

            <?php $__currentLoopData = $guide['sections']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $section): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <section class="mb-4">
                    <h2 class="h4"><?php echo e($section['heading']); ?></h2>
                    <p class="mb-0">
                        <?php echo e($section['text']); ?>

                        <?php if(isset($section['source'])): ?>
                            <a class="link text-reset text-decoration-underline" href="<?php echo e($section['source'][1]); ?>"><?php echo e($section['source'][0]); ?></a>
                        <?php endif; ?>
                    </p>
                </section>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

            <nav aria-label="Related guides">
                <h2 class="h4">Related guides</h2>
                <ul class="list-unstyled d-flex flex-wrap gap-3 mb-0">
                    <?php $__currentLoopData = $guide['related']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $related): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php if(($guide['parent'] ?? null) === $related) continue; ?>
                        <?php if(isset($guides) && !isset($guides[$related]) && !isset($parentGuide)) continue; ?>
                        <li>
                            <?php if(isset($parentGuide)): ?>
                                <a class="link text-reset text-decoration-underline" href="<?php echo e(route($clusterKey . '.article', [$slug, $related])); ?>"><?php echo e($parentGuide['articles'][$related]['label']); ?></a>
                            <?php else: ?>
                                <a class="link text-reset text-decoration-underline" href="<?php echo e(route($clusterKey . '.show', $related)); ?>"><?php echo e(config($clusterKey . '.' . $related . '.label')); ?></a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    <?php $__currentLoopData = $cluster['guide_links']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $name => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <li><a class="link text-reset text-decoration-underline" href="<?php echo e(route($name)); ?>"><?php echo e($label); ?></a></li>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </ul>
            </nav>
        </article>
    </main>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\guides\show.blade.php ENDPATH**/ ?>