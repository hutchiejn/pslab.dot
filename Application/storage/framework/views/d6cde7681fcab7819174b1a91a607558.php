
<?php $__env->startSection('title', admin_lang('Affiliate Commissions')); ?>
<?php $__env->startSection('content'); ?>
    <div class="card custom-card">
        <div class="card-header"><?php echo e(admin_lang('Commission Records')); ?></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th><?php echo e(admin_lang('Affiliate')); ?></th>
                            <th><?php echo e(admin_lang('Referred User')); ?></th>
                            <th><?php echo e(admin_lang('Amount Paid')); ?></th>
                            <th><?php echo e(admin_lang('Commission')); ?></th>
                            <th><?php echo e(admin_lang('Period')); ?></th>
                            <th><?php echo e(admin_lang('Payout Request')); ?></th>
                            <th><?php echo e(admin_lang('Status')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $commissions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $commission): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr>
                                <td><?php echo e($commission->id); ?></td>
                                <td>
                                    <div><?php echo e($commission->affiliateUser->name ?? '--'); ?></div>
                                    <small class="text-muted"><?php echo e($commission->affiliateUser->email ?? ''); ?></small>
                                </td>
                                <td>
                                    <div><?php echo e($commission->referredUser->name ?? '--'); ?></div>
                                    <small class="text-muted"><?php echo e($commission->referredUser->email ?? ''); ?></small>
                                </td>
                                <td><?php echo e(priceCode($commission->amount_paid)); ?></td>
                                <td><?php echo e(priceCode($commission->commission_amount)); ?> (<?php echo e($commission->commission_percentage); ?>%)</td>
                                <td><?php echo e(str_replace('_', ' ', $commission->eligible_period)); ?></td>
                                <td>
                                    <?php if($commission->payoutRequest): ?>
                                        <a href="<?php echo e(route('admin.affiliates.payout-requests.show', $commission->payoutRequest->id)); ?>"
                                            class="btn btn-sm btn-outline-primary">
                                            #<?php echo e($commission->payoutRequest->id); ?> - <?php echo e(ucfirst($commission->payoutRequest->status)); ?>

                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted"><?php echo e(admin_lang('Not requested')); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if($commission->affiliate_payout_request_id): ?>
                                        <span class="badge bg-light text-dark border text-uppercase"><?php echo e($commission->status); ?></span>
                                    <?php else: ?>
                                        <form action="<?php echo e(route('admin.affiliates.commissions.status', $commission->id)); ?>" method="POST" class="d-flex gap-2">
                                            <?php echo csrf_field(); ?>
                                            <select name="status" class="form-select form-select-sm">
                                                <?php $__currentLoopData = ['pending', 'approved', 'rejected', 'cancelled']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                    <option value="<?php echo e($status); ?>" <?php echo e($commission->status === $status ? 'selected' : ''); ?>><?php echo e(ucfirst($status)); ?></option>
                                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                            </select>
                                            <button class="btn btn-sm btn-primary"><?php echo e(admin_lang('Save')); ?></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted"><?php echo e(admin_lang('No commission records found')); ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer border-top">
            <small class="text-muted"><?php echo e(admin_lang('Approve commissions here, but fulfill affiliate payouts from the dedicated payout requests page.')); ?></small>
        </div>
        <div class="card-footer">
            <?php echo e($commissions->links()); ?>

        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\affiliates\commissions.blade.php ENDPATH**/ ?>