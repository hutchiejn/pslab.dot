
<?php $__env->startSection('title', admin_lang('Affiliate Payout Requests')); ?>
<?php $__env->startSection('content'); ?>
    <div class="card custom-card">
        <div class="card-header"><?php echo e(admin_lang('Payout Requests')); ?></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th><?php echo e(admin_lang('Affiliate')); ?></th>
                            <th><?php echo e(admin_lang('Amount')); ?></th>
                            <th><?php echo e(admin_lang('Method')); ?></th>
                            <th><?php echo e(admin_lang('Commissions')); ?></th>
                            <th><?php echo e(admin_lang('Requested')); ?></th>
                            <th><?php echo e(admin_lang('Status')); ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $payoutRequests; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $payoutRequest): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr>
                                <td><?php echo e($payoutRequest->id); ?></td>
                                <td>
                                    <div><?php echo e($payoutRequest->affiliateUser->name ?? '--'); ?></div>
                                    <small class="text-muted"><?php echo e($payoutRequest->affiliateUser->email ?? ''); ?></small>
                                </td>
                                <td><?php echo e(priceCode($payoutRequest->total_amount)); ?></td>
                                <td><?php echo e(ucfirst(str_replace('_', ' ', $payoutRequest->payout_method))); ?></td>
                                <td><?php echo e($payoutRequest->commissions->count()); ?></td>
                                <td><?php echo e($payoutRequest->requested_at ? dateFormat($payoutRequest->requested_at) : dateFormat($payoutRequest->created_at)); ?></td>
                                <td><span class="badge bg-secondary text-uppercase"><?php echo e($payoutRequest->status); ?></span></td>
                                <td>
                                    <a href="<?php echo e(route('admin.affiliates.payout-requests.show', $payoutRequest->id)); ?>"
                                        class="btn btn-sm btn-primary"><?php echo e(admin_lang('View')); ?></a>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted"><?php echo e(admin_lang('No payout requests found')); ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer">
            <?php echo e($payoutRequests->links()); ?>

        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\affiliates\payout-requests.blade.php ENDPATH**/ ?>