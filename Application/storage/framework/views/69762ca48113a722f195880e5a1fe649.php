<div class="ratio ratio-16x9 rounded overflow-hidden">
    <?php if(!empty($item['cover_url'])): ?>
        <img src="<?php echo e($item['cover_url']); ?>" alt="" class="w-100 h-100" loading="<?php echo e(($eager ?? false) ? 'eager' : 'lazy'); ?>" decoding="async" <?php if($eager ?? false): ?> fetchpriority="high" <?php endif; ?> style="object-fit: cover;">
    <?php else: ?>
        <div class="border rounded bg-primary bg-opacity-10 d-flex flex-column align-items-center justify-content-center gap-2 p-3 text-center">
            <i class="<?php echo e($topicIcon); ?> display-5 text-primary" aria-hidden="true"></i>
            <span class="small fw-semibold text-dark"><?php echo e($cluster['heading']); ?></span>
        </div>
    <?php endif; ?>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\guides\hub-cover.blade.php ENDPATH**/ ?>