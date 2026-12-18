<section class="editorial-guide-section" aria-labelledby="topic-guides-title">
    <div class="editorial-listing-results-heading">
        <h2 id="topic-guides-title" class="editorial-section-title mb-0">Core guides</h2>
        <a class="editorial-action" href="<?php echo e(route('learn.index', ['topic' => $clusterKey])); ?>">Browse all published articles →</a>
    </div>
    <?php if($featuredSlug !== null): ?>
        <?php
            $featuredGuide = $hubGuides[$featuredSlug];
        ?>
        <?php echo $__env->make('guides.editorial-feature', [
            'featureHeadingId' => 'topic-featured-title', 'featureTitle' => $featuredGuide['label'],
            'featureSummary' => $featuredGuide['summary'], 'featureUrl' => $featuredGuide['url'],
            'featureTopic' => $cluster['heading'], 'featureCover' => $featuredGuide['cover_url'] ?? null,
            'featureWorkflow' => $clusterKey === 'tradingview-automation' && $featuredSlug === 'how-it-works',
            'featureDifficulty' => $featuredGuide['difficulty'] ?? null, 'featureChildren' => $featuredGuide['children'],
        ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php endif; ?>
    <?php if(count($hubGuides) > ($featuredSlug !== null ? 1 : 0)): ?>
        <div class="editorial-listing-grid">
            <?php $__currentLoopData = $hubGuides; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $slug => $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php if($slug === $featuredSlug) continue; ?>
                <article class="editorial-listing-card editorial-card-linked-resources" data-editorial-topic-card <?php if(empty($item['cover_url'])): ?> data-editorial-text-only <?php endif; ?>>
                    <?php if(!empty($item['cover_url'])): ?><div class="editorial-listing-card-cover"><img src="<?php echo e($item['cover_url']); ?>" alt="" loading="lazy" decoding="async"></div><?php endif; ?>
                    <div class="editorial-listing-topic">Core guide <?php if(!empty($item['difficulty'])): ?> · <?php echo e(ucfirst($item['difficulty'])); ?> <?php endif; ?></div>
                    <h3><a href="<?php echo e($item['url']); ?>"><?php echo e($item['label']); ?></a></h3>
                    <p><?php echo e($item['summary']); ?></p>
                    <?php echo $__env->make('guides.editorial-children', ['children' => $item['children'], 'parentUrl' => $item['url']], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </article>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php elseif($featuredSlug === null): ?>
        <div class="editorial-listing-empty"><h3>No core guides available</h3><a class="editorial-action" href="<?php echo e(route('learn.index')); ?>">Browse the learning hub →</a></div>
    <?php endif; ?>
</section>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\guides\cards.blade.php ENDPATH**/ ?>