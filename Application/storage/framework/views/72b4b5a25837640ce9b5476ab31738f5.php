
<?php $__env->startSection('title', admin_lang('Edit coupon') . ' | ' . $coupon->code); ?>
<?php $__env->startSection('back', route('admin.coupons.index')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.coupons.update', $coupon->id)); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <?php echo method_field('PUT'); ?>
        <?php if($coupon->isExpiry()): ?>
            <div class="alert alert-danger">
                <?php echo e(admin_lang('This coupon has been expired')); ?>

            </div>
        <?php endif; ?>
        <div class="card mb-3 custom-card">
            <div class="card-body">
                <h5 class="card-title"><?php echo e(admin_lang('Coupon code')); ?></h5>
                <p class="text-secondary">
                    <?php echo e(admin_lang('Enter or generate a coupon code, only characters and numbers are allowed in min 3 and max 20 characters')); ?>

                </p>
                <div class="input-group mb-2">
                    <button class="btn btn-secondary copy-btn" type="button" data-clipboard-target="#coupon-code"><i
                            class="far fa-clone"></i></button>
                    <input id="coupon-code" type="text" name="code" class="form-control form-control-lg"
                        placeholder="<?php echo e(admin_lang('Coupon code')); ?>" maxlength="20" value="<?php echo e($coupon->code); ?>" readonly>

                    <button class="btn btn-primary" type="button" disabled><i
                            class="fas fa-sync me-2"></i><?php echo e(admin_lang('Generate')); ?></button>
                </div>
            </div>
        </div>
        <div class="card mb-3 custom-card">
            <div class="card-body">
                <h5 class="card-title"><?php echo e(admin_lang('Discount details')); ?></h5>
                <p class="text-secondary">
                    <?php echo e(admin_lang('Enter discount percentage in minimum 1% and max 100%, and set limit for each user starting from 1 minimum')); ?>

                </p>
                <div class="row g-3 mb-2">
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Discount percentage')); ?> : <span
                                class="red">*</span></label>
                        <div class="custom-input-group input-group">
                            <input type="number" class="form-control form-control-lg" min="1" max="100"
                                placeholder="0" value="<?php echo e($coupon->percentage); ?>" disabled>
                            <span class="input-group-text bg-secondary-gradient pe-4 ps-4 disabled"><i
                                    class="fas fa-percent"></i></span>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Limit for each user')); ?> : <span
                                class="red">*</span></label>
                        <input type="number" name="limit" class="form-control form-control-lg" min="1"
                            placeholder="0" value="<?php echo e($coupon->limit); ?>" required>
                    </div>
                </div>
            </div>
        </div>
        <div class="card custom-card">
            <div class="card-body">
                <h5 class="card-title"><?php echo e(admin_lang('Usage details')); ?></h5>
                <p class="text-secondary">
                    <?php echo e(admin_lang('Set the usage details of the coupon, and set expiry date in minimum 5 minutes')); ?>

                </p>
                <div class="row g-3 mb-2">
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Plan')); ?> : <span class="red">*</span></label>
                        <select class="form-select form-control-lg" disabled>
                            <option value="0"><?php echo e(admin_lang('All plans')); ?></option>
                            <?php $__currentLoopData = $plans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($plan->id); ?>" <?php echo e($coupon->plan_id == $plan->id ? 'selected' : ''); ?>>
                                    <?php echo e($plan->name); ?>

                                    (<?php echo e(formatInterval($plan->interval)); ?>)
                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Action type')); ?> : <span class="red">*</span></label>
                        <select class="form-select form-control-lg" disabled>
                            <option value="0" <?php echo e($coupon->action_type == 0 ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('All actions')); ?>

                            </option>
                            <option value="1" <?php echo e($coupon->action_type == 1 ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Subscribing')); ?>

                            </option>
                            <option value="2" <?php echo e($coupon->action_type == 2 ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Renewal')); ?>

                            </option>
                            <option value="3" <?php echo e($coupon->action_type == 3 ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Upgrade')); ?>

                            </option>
                        </select>
                    </div>
                    <div class="col-lg-12">
                        <label class="form-label"><?php echo e(admin_lang('Expiry at')); ?> : <span class="red">*</span></label>
                        <input type="datetime-local" name="expiry_at" class="form-control form-control-lg"
                            value="<?php echo e(\Carbon\Carbon::parse($coupon->expiry_at)->format('Y-m-d\TH:i')); ?>" required>
                    </div>
                </div>
            </div>
        </div>
    </form>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/clipboard/clipboard.min.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\coupons\edit.blade.php ENDPATH**/ ?>