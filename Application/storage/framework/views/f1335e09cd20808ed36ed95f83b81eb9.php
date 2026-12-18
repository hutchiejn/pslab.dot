
<div class="card-v border p-4 card-no-hover">
    <h5 class="mb-3">
        <i class="fa-solid fa-user-shield text-purple me-2" aria-hidden="true"></i>
        Plan Access
    </h5>

    <p class="script-access-note mb-3">
        <?php if($publicAccessAllPlans): ?>
            Available to all active subscription plans.
        <?php else: ?>
            Available only to the selected subscription plans below.
        <?php endif; ?>
    </p>

    <div class="d-flex flex-wrap gap-2">
        <?php $__empty_1 = true; $__currentLoopData = $publicAccessPlans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <span class="badge bg-primary">
                <?php echo e($plan->name); ?> &middot; <?php echo e($plan->interval_label); ?>

            </span>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <span class="text-muted small">No eligible plans are currently available.</span>
        <?php endif; ?>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\public-bots\partials\plan-access.blade.php ENDPATH**/ ?>