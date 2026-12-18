<?php
    $compact = $compact ?? false;
    $title = $title ?? 'Approval timeline';
?>

<?php if(!empty($timeline) && !empty($timeline['steps'])): ?>
    <?php
        $wrapperClass = $compact ? 'ldp-soft' : 'card-v';
        $wrapperSpacing = $compact ? 'mt-3' : 'mb-3';
    ?>
    <div class="<?php echo e($wrapperClass); ?> p-3 p-lg-4 <?php echo e($wrapperSpacing); ?> approval-timeline-card approval-timeline">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
            <div>
                <h5 class="mb-1 timeline-title"><?php echo e($title); ?></h5>
                <?php if(!empty($timeline['subtitle'])): ?>
                    <p class="text-muted mb-0 ldp-tiny timeline-subtitle"><?php echo e($timeline['subtitle']); ?></p>
                <?php endif; ?>
            </div>
            <div class="d-flex align-items-center gap-2 approval-timeline-controls">
                <?php if(!empty($timeline['usernames']) && count($timeline['usernames']) > 1): ?>
                    <div class="approval-timeline-select-wrap">
                        <select class="form-select form-select-sm approval-timeline-select" aria-label="Select TradingView username"
                                onchange="if(this.value){ window.location = this.value; }">
                            <?php $__currentLoopData = $timeline['usernames']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $username): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e(request()->fullUrlWithQuery(['tv_username' => $username['id']])); ?>"
                                        <?php if(!empty($timeline['selected_id']) && (int) $timeline['selected_id'] === (int) $username['id']): ?> selected <?php endif; ?>>
                                    <?php echo e($username['username']); ?> — <?php echo e($username['status_label']); ?>

                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                <?php elseif(!empty($timeline['username'])): ?>
                    <span class="badge-soft">TradingView: <?php echo e($timeline['username']); ?></span>
                <?php endif; ?>
                <?php if(!empty($timeline['status_label'])): ?>
                    <span class="<?php echo e($timeline['status_badge_class'] ?? 'badge-soft'); ?>"><?php echo e($timeline['status_label']); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="row g-2 approval-timeline-steps">
            <?php $__currentLoopData = $timeline['steps']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $step): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="col-12 col-md-4 approval-timeline-step">
                    <div class="ldp-soft p-3 h-100 approval-timeline-step-card">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="ldp-tiny text-muted timeline-step-label">Step <?php echo e($loop->iteration); ?></span>
                            <span class="<?php echo e($step['badge_class'] ?? 'badge-soft'); ?>"><?php echo e($step['state_label'] ?? ''); ?></span>
                        </div>
                        <div class="fw-semibold mb-1 timeline-step-title"><?php echo e($step['title']); ?></div>
                        <div class="ldp-tiny text-muted timeline-step-desc"><?php echo e($step['description']); ?></div>
                        <?php if(
                            $loop->first &&
                            ($step['state'] ?? null) === 'action' &&
                            !empty($timeline['next_action']['url']) &&
                            !empty($timeline['next_action']['button_label'])
                        ): ?>
                            <a href="<?php echo e($timeline['next_action']['url']); ?>"
                               class="timeline-step-link ldp-tiny d-inline-block mt-2"
                               <?php if(!empty($timeline['next_action']['target'])): ?> target="<?php echo e($timeline['next_action']['target']); ?>" <?php endif; ?>
                               <?php if(!empty($timeline['next_action']['rel'])): ?> rel="<?php echo e($timeline['next_action']['rel']); ?>" <?php endif; ?>>
                                <span><?php echo e($timeline['next_action']['button_label']); ?></span>
                            </a>
                        <?php endif; ?>
                        <?php if(!empty($step['timestamp'])): ?>
                            <div class="ldp-tiny mt-2 timeline-step-time"><?php echo e(dateFormat($step['timestamp'])); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </div>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\partials\approval-timeline.blade.php ENDPATH**/ ?>