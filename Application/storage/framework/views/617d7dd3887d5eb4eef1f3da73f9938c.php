<?php
    $featureVisual = !empty($featureCover) || ($featureWorkflow ?? false);
?>
<article class="editorial-listing-feature <?php echo e($featureVisual ? '' : 'editorial-listing-feature-text'); ?>" data-editorial-feature>
    <?php if($featureVisual): ?>
        <div class="editorial-listing-art">
            <?php if(!empty($featureCover)): ?>
                <img src="<?php echo e($featureCover); ?>" alt="" loading="eager" fetchpriority="high" decoding="async">
            <?php else: ?>
                <?php echo $__env->make('blog.includes.workflow-art', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="editorial-listing-feature-copy">
        <p class="editorial-kicker">Featured guide / <?php echo e($featureTopic); ?></p>
        <h2 id="<?php echo e($featureHeadingId); ?>"><a href="<?php echo e($featureUrl); ?>"><?php echo e($featureTitle); ?></a></h2>
        <p><?php echo e($featureSummary); ?></p>
        <?php if(isset($featureArticle)): ?>
            <?php echo $__env->make('blog.includes.listing-meta', ['article' => $featureArticle], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php if($featureArticle->tags): ?>
                <div class="editorial-guide-tags mt-2" aria-label="Guide tags">
                    <?php $__currentLoopData = $featureArticle->tags; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $itemTag): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <a href="<?php echo e(route('learn.index', ['tag' => $itemTag])); ?>">#<?php echo e($itemTag); ?></a>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            <?php endif; ?>
        <?php elseif(!empty($featureDifficulty)): ?>
            <div class="editorial-listing-meta"><span><?php echo e(ucfirst($featureDifficulty)); ?></span></div>
        <?php endif; ?>
        <?php if(isset($featureChildren)): ?>
            <?php echo $__env->make('guides.editorial-children', ['children' => $featureChildren, 'parentUrl' => $featureUrl], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        <?php endif; ?>
        <a class="editorial-action" href="<?php echo e($featureUrl); ?>">Read guide <span aria-hidden="true" class="editorial-listing-arrow">→</span></a>
    </div>
</article>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\guides\editorial-feature.blade.php ENDPATH**/ ?>