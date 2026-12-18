<?php
    $supportingPages = [];
    foreach (config($clusterKey) as $childSlug => $child) {
        if (($child['parent'] ?? null) === $slug) {
            $supportingPages[route($clusterKey . '.show', $childSlug)] = $child['label'];
        }
    }
    foreach ($guide['articles'] ?? [] as $childSlug => $child) {
        $supportingPages[route($clusterKey . '.article', [$slug, $childSlug])] = $child['label'];
    }
?>

<?php if($supportingPages): ?>
    <nav class="mb-4" aria-labelledby="supporting-guides-title">
        <h2 class="h4" id="supporting-guides-title">Explore <?php echo e($guide['label']); ?></h2>
        <ul class="list-unstyled d-flex flex-wrap gap-3 mb-0">
            <?php $__currentLoopData = $supportingPages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $href => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <li><a class="link text-reset text-decoration-underline" href="<?php echo e($href); ?>"><?php echo e($label); ?></a></li>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </ul>
    </nav>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\guides\supporting.blade.php ENDPATH**/ ?>