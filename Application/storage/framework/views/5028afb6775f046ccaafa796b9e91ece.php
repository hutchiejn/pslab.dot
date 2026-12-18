
<?php $__env->startSection('title', admin_lang('Transaction | #') . $transaction->id); ?>
<?php $__env->startSection('back', route('admin.transactions.index')); ?>
<?php $__env->startSection('content'); ?>
    <?php if($transaction->isCancelled()): ?>
        <div class="alert bg-danger text-white">
            <p class="mb-0"><?php echo e(admin_lang('Transaction has been canceled')); ?></p>
        </div>
    <?php endif; ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card custom-card">
                <div class="card-header bg-primary text-white">
                    <?php echo e(admin_lang('Transaction details')); ?>

                </div>
                <ul class="custom-list-group list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Transaction ID')); ?></strong></span>
                        <span>#<?php echo e($transaction->id); ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('User')); ?></strong></span>
                        <span><a href="<?php echo e(route('admin.users.edit', $transaction->user->id)); ?>" class="text-dark"><i
                                    class="fa fa-user me-2"></i>
                                <?php echo e($transaction->user->name); ?>

                            </a></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Plan Name')); ?></strong></span>
                        <span><a href="<?php echo e(route('admin.plans.edit', $transaction->plan->id)); ?>"><i
                                    class="far fa-gem me-2"></i>
                                <?php echo e($transaction->plan->name); ?>

                            </a></span>
                    </li>
                    <?php if($transaction->gateway): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                            <span><strong><?php echo e(admin_lang('Payment Gateway')); ?></strong></span>
                            <span><a href="<?php echo e(route('admin.settings.gateways.edit', $transaction->gateway->id)); ?>"
                                    class="text-dark"><i
                                        class="fas fa-external-link-alt me-2"></i><?php echo e($transaction->gateway->name); ?></a></span>
                        </li>
                    <?php endif; ?>
                    <?php if($transaction->payment_id): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                            <span><strong><?php echo e(admin_lang('Payment ID')); ?></strong></span>
                            <span><?php echo e($transaction->payment_id); ?></span>
                        </li>
                    <?php endif; ?>
                    <?php if($transaction->payer_id): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                            <span><strong><?php echo e(admin_lang('Payer ID')); ?></strong></span>
                            <span><?php echo e($transaction->payer_id); ?></span>
                        </li>
                    <?php endif; ?>
                    <?php if($transaction->payer_email): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                            <span><strong><?php echo e(admin_lang('Payer Email')); ?></strong></span>
                            <span><?php echo e($transaction->payer_email); ?></span>
                        </li>
                    <?php endif; ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Transaction Type')); ?></strong></span>
                        <span>
                            <?php if($transaction->type == 1): ?>
                                <span class="badge bg-lg-1"><?php echo e(admin_lang('Subscribe')); ?></span>
                            <?php elseif($transaction->type == 2): ?>
                                <span class="badge bg-lg-2"><?php echo e(admin_lang('Renew')); ?></span>
                            <?php elseif($transaction->type == 3): ?>
                                <span class="badge bg-lg-9"><?php echo e(admin_lang('Upgrade')); ?></span>
                            <?php elseif($transaction->type == 4): ?>
                                <span class="badge bg-lg-10"><?php echo e(admin_lang('Downgrade')); ?></span>
                            <?php endif; ?>
                        </span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Transaction Status')); ?></strong></span>
                        <?php if($transaction->isPaid()): ?>
                            <?php if($transaction->total > 0): ?>
                                <span class="badge bg-success"><?php echo e(lang('Paid', 'account')); ?></span>
                            <?php else: ?>
                                <span class="badge bg-primary"><?php echo e(lang('Done', 'account')); ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="badge bg-danger"><?php echo e(lang('Cancelled', 'account')); ?></span>
                        <?php endif; ?>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Transaction date')); ?></strong></span>
                        <span><strong><?php echo e(dateFormat($transaction->created_at)); ?></strong></span>
                    </li>
                </ul>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card custom-card mb-3">
                <div class="card-header bg-secondary text-white">
                    <?php echo e(admin_lang('Payment details')); ?>

                </div>
                <ul class="custom-list-group list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Plan Price')); ?></strong></span>
                        <span><strong><?php echo e(priceSymbol($transaction->details_before_discount->price)); ?></strong></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Taxes')); ?></strong></span>
                        <span><strong>+<?php echo e(priceSymbol($transaction->details_before_discount->tax)); ?></strong></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span><strong><?php echo e(admin_lang('Subtotal')); ?></strong></span>
                        <span><strong><?php echo e(priceSymbol($transaction->details_before_discount->total)); ?></strong></span>
                    </li>
                </ul>
            </div>
            <?php if($transaction->details_after_discount || $transaction->gateway): ?>
                <div class="card custom-card mb-3">
                    <ul class="custom-list-group list-group list-group-flush">
                        <?php if($transaction->details_after_discount): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                                <span><strong><?php echo e(admin_lang('Discount')); ?></strong>
                                    <?php if($transaction->coupon_id): ?>
                                        (<a
                                            href="<?php echo e(route('admin.coupons.edit', $transaction->coupon_id)); ?>"><?php echo e(admin_lang('View Coupon')); ?></a>)
                                    <?php endif; ?>
                                </span>
                                <span
                                    class="text-danger"><strong>-<?php echo e(priceSymbol($transaction->details_before_discount->total - $transaction->details_after_discount->total)); ?></strong></span>
                            </li>
                        <?php endif; ?>
                        <?php if($transaction->gateway): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                                <span><strong><?php echo e(admin_lang('Gateway Fees')); ?></strong></span>
                                <span><strong>+<?php echo e(priceSymbol($transaction->fees)); ?></strong></span>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <div class="card custom-card mb-3">
                <ul class="custom-list-group list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                        <span>
                            <h5 class="mb-0"><strong><?php echo e(admin_lang('Total')); ?></strong></h5>
                        </span>
                        <span>
                            <h5 class="mb-0">
                                <strong><?php echo e(priceSymbol($transaction->total)); ?></strong>
                            </h5>
                        </span>
                    </li>
                </ul>
            </div>
            <?php if($transaction->isPaid()): ?>
                <form action="<?php echo e(route('admin.transactions.update', $transaction->id)); ?>" method="POST">
                    <?php echo csrf_field(); ?>
                    <?php echo method_field('PUT'); ?>
                    <button class="btn btn-danger btn-lg w-100 vironeer-able-to-delete">
                        <i class="far fa-times-circle"></i>
                        <span><?php echo e(admin_lang('Cancel Transaction')); ?></span>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\transactions\edit.blade.php ENDPATH**/ ?>