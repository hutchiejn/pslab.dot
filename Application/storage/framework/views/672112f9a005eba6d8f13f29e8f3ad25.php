
<?php
    $indicatorHeading = $planInfo['available'] ? 'Included plans' : 'Availability';
?>

<div class="plan-indicator-container">
    <?php if($planInfo['available']): ?>
        <div class="plan-indicator-shell">
            <span class="plan-indicator-heading"><?php echo e($indicatorHeading); ?></span>
            <div class="plan-indicator <?php echo e($planInfo['badge_class']); ?> <?php echo e($getSizeClasses()); ?>"
                  role="status"
                  <?php if($showTooltip): ?>
                  tabindex="0"
                  data-bs-toggle="tooltip" 
                  data-bs-placement="top" 
                  data-bs-custom-class="plan-availability-tooltip"
                  data-bs-html="true"
                  title="<div class='text-start'>
                            <strong>Available in:</strong><br>
                            <?php $__currentLoopData = $script->getIncludedPlans(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <span class='plan-tooltip-badge <?php echo e($plan->is_free ? 'plan-tooltip-free' : 'plan-tooltip-premium'); ?>'>
                                    <?php echo e($plan->name); ?>

                                    <?php if(!$plan->is_free): ?>
                                        ($<?php echo e(number_format($plan->price, 2)); ?>/<?php echo e(strtolower(formatInterval($plan->interval))); ?>)
                                    <?php else: ?>
                                        (Free)
                                    <?php endif; ?>
                                </span><br>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                         </div>"
                  <?php endif; ?>>
                <span class="plan-indicator-icon-wrap" aria-hidden="true">
                    <i class="<?php echo e($planInfo['icon']); ?>"></i>
                </span>
                <span class="plan-indicator-copy"><?php echo e($planInfo['display_text']); ?></span>
            </div>
        </div>
        
        <?php if($showDetails): ?>
            <div class="mt-2">
                <small class="plan-details-label">Available in <?php echo e($script->getIncludedPlans()->count()); ?> plan(s):</small>
                <div class="d-flex flex-wrap gap-1 mt-1">
                    <?php $__currentLoopData = $script->getIncludedPlans(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <span class="plan-detail-badge <?php echo e($plan->is_free ? 'plan-detail-free' : 'plan-detail-premium'); ?>">
                            <?php echo e($plan->name); ?>

                            <?php if(!$plan->is_free): ?>
                                <small class="plan-price">$<?php echo e(number_format($plan->price, 2)); ?></small>
                            <?php endif; ?>
                        </span>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="plan-indicator-shell">
            <span class="plan-indicator-heading"><?php echo e($indicatorHeading); ?></span>
            <div class="plan-indicator <?php echo e($planInfo['badge_class']); ?> <?php echo e($getSizeClasses()); ?>"
                  role="status"
                  <?php if($showTooltip): ?>
                  tabindex="0"
                  data-bs-toggle="tooltip" 
                  data-bs-placement="top" 
                  data-bs-custom-class="plan-availability-tooltip"
                  title="This script is not currently available in any subscription plan"
                  <?php endif; ?>>
                <span class="plan-indicator-icon-wrap" aria-hidden="true">
                    <i class="<?php echo e($planInfo['icon']); ?>"></i>
                </span>
                <span class="plan-indicator-copy"><?php echo e($planInfo['display_text']); ?></span>
            </div>
        </div>
    <?php endif; ?>
</div>


<?php if($showTooltip): ?>
    <?php $__env->startPush('scripts'); ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize Bootstrap tooltips for plan indicators
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl, {
                    html: true,
                    sanitize: false
                });
            });
        });
    </script>
    <?php $__env->stopPush(); ?>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\components\script-plan-indicator.blade.php ENDPATH**/ ?>