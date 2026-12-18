<?php
    $editorialCover = $article->editorialCoverUrl();
?>
<?php
    $coverTopic = $topics[$article->siloCluster()] ?? null;
?>
<div class="ratio <?php echo e($ratio ?? 'ratio-16x9'); ?> rounded overflow-hidden">
    <?php if($editorialCover): ?>
        <img src="<?php echo e($editorialCover); ?>" alt="" class="w-100 h-100" style="object-fit: cover;" loading="<?php echo e(($eager ?? false) ? 'eager' : 'lazy'); ?>" decoding="async" <?php if($eager ?? false): ?> fetchpriority="high" <?php endif; ?>>
    <?php else: ?>
        <div class="d-flex flex-column align-items-center justify-content-center gap-2 p-3 border rounded text-center bg-primary bg-opacity-10">
            <i class="<?php echo e($coverTopic['icon'] ?? 'fa-solid fa-book-open'); ?> text-primary display-5" aria-hidden="true"></i>
            <span class="small fw-semibold text-dark"><?php echo e($coverTopic['label'] ?? 'Learning guide'); ?></span>
        </div>
    <?php endif; ?>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\learn\cover.blade.php ENDPATH**/ ?>