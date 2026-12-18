<?php
    $clusterKey = $article->siloCluster();
    $editorialCover = $article->editorialCoverUrl();
    $coverIcon = match ($clusterKey) {
        'cryptocurrencies' => 'fa-solid fa-coins',
        'crypto-exchanges' => 'fa-solid fa-arrow-right-arrow-left',
        'trading-indicators' => 'fa-solid fa-chart-line',
        'tradingview-automation' => 'fa-solid fa-robot',
        default => 'fa-solid fa-book-open',
    };
    $coverLabel = config('guide-clusters.'.$clusterKey.'.heading', lang('Blog', 'blog'));
?>
<div class="editorial-cover <?php echo e(!empty($compact) ? 'editorial-cover-compact' : ''); ?>" <?php if (! ($editorialCover)): ?> data-editorial-placeholder="<?php echo e($clusterKey ?? 'blog'); ?>" <?php endif; ?>>
    <?php if($editorialCover): ?>
        <img src="<?php echo e($editorialCover); ?>" alt="" loading="<?php echo e(!empty($eager) ? 'eager' : 'lazy'); ?>" decoding="async" <?php if(!empty($eager)): ?> fetchpriority="high" <?php endif; ?>>
    <?php else: ?>
        <i class="<?php echo e($coverIcon); ?>" aria-hidden="true"></i>
        <?php if(empty($compact)): ?><span><?php echo e($coverLabel); ?></span><?php endif; ?>
    <?php endif; ?>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\blog\includes\cover.blade.php ENDPATH**/ ?>