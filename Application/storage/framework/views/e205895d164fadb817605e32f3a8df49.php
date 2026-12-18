
<?php $__env->startSection('title', admin_lang('Edit Subscription for ' . $subscription->user->name)); ?>
<?php $__env->startSection('back', route('admin.subscriptions.index')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('content'); ?>
    <?php if($subscription->isCancelled()): ?>
        <div class="alert bg-danger text-white">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <strong><?php echo e(admin_lang('This subscription has been canceled')); ?></strong>
        </div>
    <?php elseif($subscription->isExpired()): ?>
        <div class="alert bg-danger text-white">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <strong><?php echo e(admin_lang('This subscription is expired locally and access has been revoked')); ?></strong>
        </div>
    <?php endif; ?>
    <div class="card text-center mb-3 p-4">
        <div class="card-body">
            <img src="<?php echo e(asset($subscription->user->avatar)); ?>" alt="<?php echo e($subscription->name); ?>" class="rounded-circle mb-3">
            <h4 class="mb-3"><?php echo e($subscription->user->name); ?></h4>
            <a href="<?php echo e(route('admin.users.edit', $subscription->user->id)); ?>"
                class="btn btn-primary"><?php echo e(admin_lang('View Account details')); ?></a>
        </div>
    </div>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.subscriptions.update', $subscription->id)); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <?php echo method_field('PUT'); ?>
        <div class="card p-2">
            <div class="card-body">
                <div class="mb-1">
                    <label class="form-label"><?php echo e(admin_lang('Status')); ?> : <span class="red">*</span></label>
                    <select name="status" class="form-select form-control-lg">
                        <option value="0" <?php echo e($subscription->status == 0 ? 'selected' : ''); ?>>
                            <?php echo e(admin_lang('Canceled')); ?>

                        </option>
                        <option value="1" <?php echo e($subscription->status == 1 ? 'selected' : ''); ?>>
                            <?php echo e(admin_lang('Active')); ?>

                        </option>
                    </select>
                </div>
                <div class="mb-1 mt-3">
                    <label class="form-label"><?php echo e(admin_lang('Plan')); ?> : <span class="red">*</span></label>
                    <select id="subscriptionPlan" name="plan" class="form-select form-control-lg" required>
                        <?php $__currentLoopData = $plans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($plan->id); ?>"
                                <?php echo e($subscription->plan->id == $plan->id ? 'selected' : ''); ?>>
                                <?php echo e($plan->name); ?>

                                (<?php echo e(formatInterval($plan->interval)); ?>)
                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="mt-3">
                    <label class="form-label"><?php echo e(admin_lang('Expiry at')); ?> : <span class="red">*</span></label>
                    <input type="datetime-local" name="expiry_at" class="form-control form-control-lg"
                        value="<?php echo e(carbon()->parse($subscription->expiry_at)->format('Y-m-d\TH:i:s')); ?>" required>
                </div>
                <div class="mt-3 mb-1">
                    <label class="form-label"><?php echo e(admin_lang('Generated Images')); ?> : <span class="red">*</span></label>
                    <input type="number" name="generated_images" class="form-control form-control-lg"
                        value="<?php echo e($subscription->generated_images); ?>">
                </div>
            </div>
        </div>
    </form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\subscriptions\edit.blade.php ENDPATH**/ ?>