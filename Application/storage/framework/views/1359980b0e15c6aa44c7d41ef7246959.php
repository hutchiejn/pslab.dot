
<?php $__env->startSection('title', admin_lang('Affiliates')); ?>
<?php $__env->startSection('content'); ?>
    <div class="card custom-card">
        <div class="card-header"><?php echo e(admin_lang('Affiliate Users')); ?></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th><?php echo e(admin_lang('User')); ?></th>
                            <th><?php echo e(admin_lang('Referral Code')); ?></th>
                            <th><?php echo e(admin_lang('Custom %')); ?></th>
                            <th><?php echo e(admin_lang('Referred Users')); ?></th>
                            <th><?php echo e(admin_lang('Commission Total')); ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $affiliates; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $affiliate): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr>
                                <td><?php echo e($affiliate->id); ?></td>
                                <td>
                                    <div><?php echo e($affiliate->name); ?></div>
                                    <small class="text-muted"><?php echo e($affiliate->email); ?></small>
                                </td>
                                <td><?php echo e($affiliate->referral_code); ?></td>
                                <td><?php echo e(is_null($affiliate->affiliate_commission_percentage) ? 'Default' : $affiliate->affiliate_commission_percentage . '%'); ?></td>
                                <td><?php echo e($affiliate->referred_users_count); ?></td>
                                <td><?php echo e(priceCode((float) ($affiliate->affiliate_commissions_sum_commission_amount ?? 0))); ?></td>
                                <td>
                                    <a href="<?php echo e(route('admin.affiliates.show', $affiliate->id)); ?>" class="btn btn-sm btn-primary"><?php echo e(admin_lang('View')); ?></a>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted"><?php echo e(admin_lang('No affiliate users found')); ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer">
            <?php echo e($affiliates->links()); ?>

        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\affiliates\index.blade.php ENDPATH**/ ?>