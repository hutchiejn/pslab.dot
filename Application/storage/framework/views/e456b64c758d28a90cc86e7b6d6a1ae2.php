
<?php $__env->startSection('title', admin_lang('Payout Request') . ' #' . $payoutRequest->id); ?>
<?php $__env->startSection('back', route('admin.affiliates.payout-requests')); ?>
<?php $__env->startSection('content'); ?>
    <?php
        $statusOptions = match ($payoutRequest->status) {
            'processing' => ['pending', 'processing', 'paid', 'rejected'],
            'paid' => ['paid'],
            'rejected' => ['rejected'],
            default => ['pending', 'processing', 'rejected'],
        };
        $statusBadgeClass = match ($payoutRequest->status) {
            'paid' => 'bg-success',
            'processing' => 'bg-primary',
            'rejected' => 'bg-danger',
            default => 'bg-warning text-dark',
        };
        $methodLabel = ucfirst(str_replace('_', ' ', $payoutRequest->payout_method));
        $includedCommissionsCount = $payoutRequest->commissions->count();
        $firstRequestedAt = $payoutRequest->requested_at ? dateFormat($payoutRequest->requested_at) : dateFormat($payoutRequest->created_at);
    ?>

    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 mb-3">
        <div class="col">
            <div class="vironeer-counter-card bg-c17">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-sack-dollar"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title"><?php echo e(admin_lang('Request Amount')); ?></p>
                    <p class="vironeer-counter-card-number"><?php echo e(priceCode($payoutRequest->total_amount)); ?></p>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="vironeer-counter-card bg-c23">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-wallet"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title"><?php echo e(admin_lang('Payout Method')); ?></p>
                    <p class="vironeer-counter-card-number fs-5"><?php echo e($methodLabel); ?></p>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="vironeer-counter-card bg-c10">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-receipt"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title"><?php echo e(admin_lang('Commissions')); ?></p>
                    <p class="vironeer-counter-card-number"><?php echo e(number_format($includedCommissionsCount)); ?></p>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="vironeer-counter-card bg-c11">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-clipboard-check"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title"><?php echo e(admin_lang('Status')); ?></p>
                    <p class="vironeer-counter-card-number fs-5"><?php echo e(ucfirst($payoutRequest->status)); ?></p>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card custom-card mb-3">
                <div class="card-header"><?php echo e(admin_lang('Request Summary')); ?></div>
                <ul class="custom-list-group list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Affiliate')); ?></strong></span>
                        <span><?php echo e($payoutRequest->affiliateUser->name ?? '--'); ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Email')); ?></strong></span>
                        <span><?php echo e($payoutRequest->affiliateUser->email ?? '--'); ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Amount')); ?></strong></span>
                        <span><strong><?php echo e(priceCode($payoutRequest->total_amount)); ?></strong></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Payout Method')); ?></strong></span>
                        <span><?php echo e($methodLabel); ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Requested')); ?></strong></span>
                        <span><?php echo e($firstRequestedAt); ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Status')); ?></strong></span>
                        <span class="badge <?php echo e($statusBadgeClass); ?>"><?php echo e(ucfirst($payoutRequest->status)); ?></span>
                    </li>
                    <?php if($payoutRequest->payout_reference): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                            <span><strong><?php echo e(admin_lang('Payout Reference')); ?></strong></span>
                            <span><?php echo e($payoutRequest->payout_reference); ?></span>
                        </li>
                    <?php endif; ?>
                    <?php if($payoutRequest->paid_at): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                            <span><strong><?php echo e(admin_lang('Paid At')); ?></strong></span>
                            <span><?php echo e(dateFormat($payoutRequest->paid_at)); ?></span>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="card custom-card mb-3">
                <div class="card-header"><?php echo e(admin_lang('Payout Details Snapshot')); ?></div>
                <div class="card-body p-0">
                    <?php
                        $snapshot = collect((array) $payoutRequest->payout_details_snapshot)
                            ->reject(fn ($value, $key) => $key === 'details' || blank($value));
                    ?>
                    <?php if($snapshot->isNotEmpty()): ?>
                        <ul class="custom-list-group list-group list-group-flush">
                            <?php $__currentLoopData = $snapshot; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                                    <span><strong><?php echo e(ucwords(str_replace(['_', '-'], ' ', $key))); ?></strong></span>
                                    <span><?php echo e(is_array($value) ? json_encode($value) : $value); ?></span>
                                </li>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </ul>
                    <?php else: ?>
                        <div class="card-body">
                            <p class="text-muted mb-0"><?php echo e(admin_lang('No payout details snapshot stored')); ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card custom-card">
                <div class="card-header"><?php echo e(admin_lang('Update Request')); ?></div>
                <div class="card-body">
                    <form action="<?php echo e(route('admin.affiliates.payout-requests.status', $payoutRequest->id)); ?>" method="POST">
                        <?php echo csrf_field(); ?>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Status')); ?></label>
                            <select name="status" class="form-select form-control-lg">
                                <?php $__currentLoopData = $statusOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($status); ?>" <?php echo e($payoutRequest->status === $status ? 'selected' : ''); ?>><?php echo e(ucfirst($status)); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Payout Reference')); ?></label>
                            <input type="text" name="payout_reference" class="form-control form-control-lg"
                                value="<?php echo e(old('payout_reference', $payoutRequest->payout_reference)); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Admin Notes')); ?></label>
                            <textarea name="admin_notes" rows="5" class="form-control form-control-lg"><?php echo e(old('admin_notes', $payoutRequest->admin_notes)); ?></textarea>
                        </div>
                        <button class="btn btn-primary"><?php echo e(admin_lang('Save')); ?></button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card custom-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><?php echo e(admin_lang('Included Commissions')); ?></span>
                    <span class="badge bg-light text-dark"><?php echo e(number_format($includedCommissionsCount)); ?></span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th><?php echo e(admin_lang('Referred User')); ?></th>
                                    <th><?php echo e(admin_lang('Amount Paid')); ?></th>
                                    <th><?php echo e(admin_lang('Commission')); ?></th>
                                    <th><?php echo e(admin_lang('Status')); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $__empty_1 = true; $__currentLoopData = $payoutRequest->commissions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $commission): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <tr>
                                        <td><?php echo e($commission->id); ?></td>
                                        <td>
                                            <div><?php echo e($commission->referredUser->name ?? $commission->referredUser->email); ?></div>
                                            <small class="text-muted"><?php echo e($commission->referredUser->email ?? ''); ?></small>
                                        </td>
                                        <td><?php echo e(priceCode($commission->amount_paid)); ?></td>
                                        <td><?php echo e(priceCode($commission->commission_amount)); ?></td>
                                        <td>
                                            <?php
                                                $commissionStatusClass = match (strtolower($commission->status)) {
                                                    'paid' => 'bg-success',
                                                    'approved' => 'bg-primary',
                                                    'rejected', 'cancelled' => 'bg-danger',
                                                    default => 'bg-warning text-dark',
                                                };
                                            ?>
                                            <span class="badge <?php echo e($commissionStatusClass); ?>"><?php echo e(ucfirst($commission->status)); ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <tr>
                                        <td colspan="5" class="text-center py-5 text-muted"><?php echo e(admin_lang('No linked commissions found')); ?></td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php if($payoutRequest->admin_notes): ?>
                    <div class="card-footer">
                        <strong class="d-block mb-1"><?php echo e(admin_lang('Current Admin Notes')); ?></strong>
                        <span class="text-muted"><?php echo e($payoutRequest->admin_notes); ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\affiliates\payout-request-show.blade.php ENDPATH**/ ?>