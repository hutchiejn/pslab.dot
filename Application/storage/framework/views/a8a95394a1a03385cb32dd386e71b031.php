<?php
    $relatedTools = collect(config('crypto-tools'))->where('guide', $clusterKey);
?>
<?php if($relatedTools->isNotEmpty()): ?>
    <section aria-labelledby="topic-tools-title" class="editorial-guide-section editorial-guide-tools">
        <div class="editorial-listing-results-heading"><h2 class="editorial-section-title mb-0" id="topic-tools-title">Put your knowledge into practice</h2><a class="editorial-action" href="<?php echo e(route('tools')); ?>">All tools →</a></div>
        <div class="editorial-listing-grid">
            <?php $__currentLoopData = $relatedTools; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $slug => $tool): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <article class="editorial-listing-card">
                    <div class="editorial-listing-topic"><i class="fas fa-<?php echo e($tool['icon'] ?? 'calculator'); ?>" aria-hidden="true"></i> Tool</div>
                    <h3><a href="<?php echo e(route('tools.crypto', $slug)); ?>"><?php echo e($tool['name']); ?></a></h3>
                    <p><?php echo e($tool['description']); ?></p>
                </article>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </section>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\guides\related-tools.blade.php ENDPATH**/ ?>