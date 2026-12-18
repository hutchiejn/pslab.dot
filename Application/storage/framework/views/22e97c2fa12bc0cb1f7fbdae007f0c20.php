
<?php $__env->startSection('title', $affiliate->name . ' | ' . admin_lang('Affiliate Details')); ?>
<?php $__env->startSection('back', route('admin.affiliates.index')); ?>
<?php $__env->startSection('content'); ?>
    <?php
        $payoutMethod = optional($affiliate->affiliatePayoutDetail)->payout_method;
        $referredUsersCount = (int) ($affiliate->referred_users_count ?? 0);
        $totalCommissionAmount = (float) ($affiliate->affiliate_commissions_sum_commission_amount ?? 0);
    ?>

    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 mb-3">
        <div class="col">
            <div class="vironeer-counter-card bg-c17">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-user-plus"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title"><?php echo e(admin_lang('Referred Users')); ?></p>
                    <p class="vironeer-counter-card-number"><?php echo e(number_format($referredUsersCount)); ?></p>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="vironeer-counter-card bg-c23">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-coins"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title"><?php echo e(admin_lang('Total Commission')); ?></p>
                    <p class="vironeer-counter-card-number"><?php echo e(priceCode($totalCommissionAmount)); ?></p>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="vironeer-counter-card bg-c10">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-hourglass-half"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title"><?php echo e(admin_lang('Pending')); ?></p>
                    <p class="vironeer-counter-card-number"><?php echo e(priceCode($summary['pending_commissions'])); ?></p>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="vironeer-counter-card bg-c11">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title"><?php echo e(admin_lang('Paid')); ?></p>
                    <p class="vironeer-counter-card-number"><?php echo e(priceCode($summary['paid_commissions'])); ?></p>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-5">
            <div class="card custom-card h-100">
                <div class="card-header"><?php echo e(admin_lang('Affiliate Summary')); ?></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label"><?php echo e(admin_lang('User')); ?> :</label>
                        <input type="text" class="form-control form-control-lg" value="<?php echo e($affiliate->name); ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?php echo e(admin_lang('Email')); ?> :</label>
                        <input type="text" class="form-control form-control-lg" value="<?php echo e($affiliate->email); ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?php echo e(admin_lang('Referral Code')); ?> :</label>
                        <input type="text" class="form-control form-control-lg" value="<?php echo e($affiliate->referral_code); ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?php echo e(admin_lang('Saved Payout Method')); ?> :</label>
                        <input type="text" class="form-control form-control-lg"
                            value="<?php echo e($payoutMethod ? ucfirst(str_replace('_', ' ', $payoutMethod)) : admin_lang('Not set')); ?>" readonly>
                    </div>
                    <div class="mb-0">
                        <label class="form-label"><?php echo e(admin_lang('Referral URL')); ?> :</label>
                        <input type="text" class="form-control form-control-lg" value="<?php echo e($affiliate->referral_url); ?>" readonly>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card custom-card h-100">
                <div class="card-header"><?php echo e(admin_lang('Recent Commissions')); ?></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th><?php echo e(admin_lang('Referred User')); ?></th>
                                    <th><?php echo e(admin_lang('Amount Paid')); ?></th>
                                    <th><?php echo e(admin_lang('Commission')); ?></th>
                                    <th><?php echo e(admin_lang('Status')); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $__empty_1 = true; $__currentLoopData = $commissions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $commission): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <tr>
                                        <td>
                                            <div><?php echo e($commission->referredUser->name ?? $commission->referredUser->email); ?></div>
                                            <small class="text-muted"><?php echo e($commission->referredUser->email ?? ''); ?></small>
                                        </td>
                                        <td><?php echo e(priceCode($commission->amount_paid)); ?></td>
                                        <td><?php echo e(priceCode($commission->commission_amount)); ?></td>
                                        <td>
                                            <?php
                                                $statusClass = match (strtolower($commission->status)) {
                                                    'paid' => 'bg-success',
                                                    'approved' => 'bg-primary',
                                                    'rejected', 'cancelled' => 'bg-danger',
                                                    default => 'bg-warning text-dark',
                                                };
                                            ?>
                                            <span class="badge <?php echo e($statusClass); ?>"><?php echo e(ucfirst($commission->status)); ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <tr>
                                        <td colspan="4" class="text-center py-5 text-muted"><?php echo e(admin_lang('No commissions yet')); ?></td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <strong class="d-block"><?php echo e(admin_lang('Approved Balance')); ?></strong>
                            <span class="text-muted"><?php echo e(priceCode($summary['approved_commissions'])); ?></span>
                        </div>
                        <div class="col-md-4">
                            <strong class="d-block"><?php echo e(admin_lang('Pending Balance')); ?></strong>
                            <span class="text-muted"><?php echo e(priceCode($summary['pending_commissions'])); ?></span>
                        </div>
                        <div class="col-md-4">
                            <strong class="d-block"><?php echo e(admin_lang('Paid Balance')); ?></strong>
                            <span class="text-muted"><?php echo e(priceCode($summary['paid_commissions'])); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card custom-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><?php echo e(admin_lang('Referred Users')); ?></span>
            <span class="badge bg-light text-dark"><?php echo e(number_format($referredUsersCount)); ?></span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th><?php echo e(admin_lang('User')); ?></th>
                            <th><?php echo e(admin_lang('Registered')); ?></th>
                            <th><?php echo e(admin_lang('Plan')); ?></th>
                            <th class="text-end"><?php echo e(admin_lang('Action')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $referredUsers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $referredUser): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr>
                                <td>
                                    <div><?php echo e($referredUser->name); ?></div>
                                    <small class="text-muted"><?php echo e($referredUser->email); ?></small>
                                </td>
                                <td><?php echo e($referredUser->referred_at ? dateFormat($referredUser->referred_at) : '--'); ?></td>
                                <td>
                                    <?php if(optional(optional($referredUser->subscription)->plan)->name): ?>
                                        <span class="badge bg-primary"><?php echo e(optional(optional($referredUser->subscription)->plan)->name); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">--</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo e(route('admin.users.edit', $referredUser->id)); ?>" class="btn btn-sm btn-outline-primary">
                                        <?php echo e(admin_lang('Open User')); ?>

                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr>
                                <td colspan="4" class="text-center py-5 text-muted"><?php echo e(admin_lang('No referred users yet')); ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer">
            <?php echo e($referredUsers->links()); ?>

        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\affiliates\show.blade.php ENDPATH**/ ?>