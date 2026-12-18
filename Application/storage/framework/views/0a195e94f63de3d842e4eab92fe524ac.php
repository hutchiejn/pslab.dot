<?php
    $editorialCover = $article->editorialCoverUrl();
?>
<article class="editorial-listing-card<?php echo e(($showTags ?? false) && $article->tags ? ' editorial-card-linked-resources' : ''); ?>" data-editorial-card <?php if (! ($editorialCover)): ?> data-editorial-text-only <?php endif; ?>>
    <?php if($editorialCover): ?>
        <div class="editorial-listing-card-cover"><img src="<?php echo e($editorialCover); ?>" alt="" loading="lazy" decoding="async"></div>
    <?php endif; ?>
    <div class="editorial-listing-topic"><?php echo e($topicLabel ?? $topics[$article->siloCluster()] ?? $article->blogCategory?->name ?? lang('Blog', 'blog')); ?></div>
    <h3><a href="<?php echo e($article->publicUrl()); ?>"><?php echo e($article->title); ?></a></h3>
    <p><?php echo e($article->short_description); ?></p>
    <?php if(($showTags ?? false) && $article->tags): ?>
        <div class="editorial-guide-tags" aria-label="Guide tags">
            <?php $__currentLoopData = $article->tags; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $itemTag): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <a href="<?php echo e(route('learn.index', ['tag' => $itemTag])); ?>">#<?php echo e($itemTag); ?></a>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php endif; ?>
    <div class="editorial-listing-card-footer">
        <?php echo $__env->make('blog.includes.listing-meta', ['article' => $article], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        <span aria-hidden="true" class="editorial-listing-arrow">→</span>
    </div>
</article>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\blog\includes\listing-card.blade.php ENDPATH**/ ?>