
<?php if(!empty($coverage) && ($coverage['target_count'] ?? 0) > 0): ?>
    <?php
        $coverageStatus = $coverage['completion_status'] ?? 'unknown';
        $coverageClass = $coverageStatus === 'complete' ? 'bot-badge-active' : ($coverageStatus === 'partial' ? 'bot-badge-paused' : 'bot-badge-error');
    ?>
    <div class="p-3 rounded-3 border border-secondary-subtle mt-2" data-copy-execution-coverage>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <strong class="bot-row-value">Last copied signal</strong>
            <span class="bot-badge <?php echo e($coverageClass); ?>"><?php echo e(ucfirst($coverageStatus)); ?></span>
            <strong class="bot-row-value"><?php echo e($coverage['successful_target_count']); ?>/<?php echo e($coverage['target_count']); ?> succeeded</strong>
        </div>
        <div class="bot-row-meta mb-2">
            <?php echo e(strtoupper(str_replace('_', ' ', $coverage['action'] ?? ''))); ?>

            <?php if(!empty($coverage['symbol'])): ?> · <?php echo e($coverage['symbol']); ?> <?php endif; ?>
            <?php if(!empty($coverage['created_at'])): ?> · <?php echo e($coverage['created_at']->format('Y-m-d H:i')); ?> <?php endif; ?>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php $__currentLoopData = ($coverage['targets'] ?? []); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $target): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php
                    $targetStatus = $target['status'] ?? 'failed';
                    $targetClass = $targetStatus === 'success' ? 'bot-badge-active' : ($targetStatus === 'pending' ? 'bot-badge-draft' : 'bot-badge-paused');
                    $targetLabel = match ($targetStatus) {
                        'success' => 'Executed',
                        'skipped_insufficient_balance' => 'Skipped: Insufficient funds',
                        'skipped_missed_entry' => 'Skipped: Missed entry',
                        'ignored' => 'Ignored',
                        'pending' => 'Pending',
                        default => 'Unsuccessful',
                    };
                ?>
                <span class="bot-badge <?php echo e($targetClass); ?>" title="Execution target #<?php echo e($target['target_id'] ?? '?'); ?>">
                    <?php echo e($target['label'] ?? 'Unknown exchange'); ?>: <?php echo e($targetLabel); ?>

                </span>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
        <?php if(!empty($coverage['has_funds_skip'])): ?>
            <p class="bot-muted small mt-2 mb-0">
                <i class="fas fa-exclamation-triangle text-warning me-1" aria-hidden="true"></i>
                One or more accounts lacked sufficient balance or margin for this signal.
                The skipped order will not replay automatically after a deposit. Check funds before the next signal;
                any previously opened positions remain separate.
            </p>
        <?php endif; ?>
        <div class="bot-row-meta mt-2">Historical result, not a live account balance or a guarantee for the next order.</div>
    </div>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\copy-execution-coverage.blade.php ENDPATH**/ ?>