<?php
    $featureChangesNotice = $featureChangesNotice ?? [];
?>
<?php if(!empty($featureChangesNotice)): ?>
    <aside class="bot-plan-notice <?php echo e(data_get($featureChangesNotice, 'class', 'alert alert-info')); ?> feature-changes-notice" aria-labelledby="feature-changes-notice-title">
        <div class="bot-plan-notice__grid">
            <div class="bot-plan-notice__content">
                <h5 id="feature-changes-notice-title" class="mb-2">
                    <span class="bot-plan-notice__status-icon" aria-hidden="true">
                        <i class="<?php echo e(data_get($featureChangesNotice, 'icon', 'fa-solid fa-circle-info')); ?>"></i>
                    </span>
                    <?php echo e(data_get($featureChangesNotice, 'title', 'Plan update notification')); ?>

                </h5>
                <p class="mb-2"><?php echo e(data_get($featureChangesNotice, 'message')); ?></p>
                <?php if(!empty($featureChangesNotice['details']) && is_array($featureChangesNotice['details'])): ?>
                    <ul class="mb-0 ps-3">
                        <?php $__currentLoopData = $featureChangesNotice['details']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $detail): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <li><?php echo e($detail); ?></li>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </ul>
                <?php endif; ?>
            </div>
            <?php if(!empty($featureChangesNotice['current_plan']['name'])): ?>
                <div class="bot-plan-notice__plan">
                    <span><?php echo e(data_get($featureChangesNotice, 'current_plan.label', 'Current Plan')); ?></span>
                    <strong><?php echo e(data_get($featureChangesNotice, 'current_plan.name')); ?></strong>
                    <small><?php echo e(data_get($featureChangesNotice, 'current_plan.summary', 'Protected until renewal')); ?></small>
                </div>
            <?php endif; ?>
        </div>
        <div class="bot-plan-notice__actions">
            <?php if(!empty($featureChangesNotice['action']['url']) && !empty($featureChangesNotice['action']['label'])): ?>
                <a href="<?php echo e($featureChangesNotice['action']['url']); ?>" class="btn btn-sm bot-plan-notice__primary-action">
                    <?php echo e($featureChangesNotice['action']['label']); ?>

                    <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                </a>
            <?php endif; ?>
            <?php if(!empty($featureChangesNotice['upgrade_action']['url']) && !empty($featureChangesNotice['upgrade_action']['label'])): ?>
                <a href="<?php echo e($featureChangesNotice['upgrade_action']['url']); ?>" class="btn btn-sm ldp-btn-gradient bot-plan-notice__upgrade">
                    <i class="<?php echo e(data_get($featureChangesNotice, 'upgrade_action.icon', 'fa-solid fa-rocket')); ?> me-1" aria-hidden="true"></i>
                    <?php echo e($featureChangesNotice['upgrade_action']['label']); ?>

                </a>
            <?php endif; ?>
        </div>
    </aside>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\includes\feature-changes-notice.blade.php ENDPATH**/ ?>