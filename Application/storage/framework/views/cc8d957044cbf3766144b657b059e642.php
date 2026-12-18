
<?php $__env->startSection('title', lang('Payment confirm', 'checkout')); ?>
<?php $__env->startSection('content'); ?>
    <div class="checkout my-5">
        <div class="row">
            <div class="col-lg-6 m-auto">
                <div class="card-v mb-4">
                    <h5 class="mb-3"><?php echo e(lang('Payment deatils', 'checkout')); ?></h5>
                    <table class="table table-bordered table-striped shadow-none mb-3">
                        <tbody>
                            <tr>
                                <td class="p-3"><strong><?php echo e(lang('Plan price', 'checkout')); ?></strong></td>
                                <td class="p-3"><?php echo e(priceSymbol($trx->details_before_discount->price)); ?></td>
                            </tr>
                            <tr>
                                <td class="p-3"><strong><?php echo e(lang('Tax', 'checkout')); ?></strong></td>
                                <td class="p-3"><?php echo e(priceSymbol($trx->details_before_discount->tax)); ?></td>
                            </tr>
                            <tr>
                                <td class="p-3">
                                    <h6 class="mb-0"><strong><?php echo e(lang('Subtotal', 'checkout')); ?></strong></h6>
                                </td>
                                <td class="p-3">
                                    <h6 class="mb-0">
                                        <strong><?php echo e(priceSymbol($trx->details_before_discount->total)); ?></strong>
                                    </h6>
                                </td>
                            </tr>
                            <?php if(!is_null($trx->coupon_id)): ?>
                                <tr>
                                    <td class="p-3"><strong><?php echo e(lang('Discount', 'checkout')); ?></strong>
                                        (<?php echo e($trx->coupon->percentage); ?>%)</td>
                                    <td class="p-3 text-danger">
                                        -<?php echo e(priceSymbol($trx->details_before_discount->total - $trx->details_after_discount->total)); ?>

                                    </td>
                                </tr>
                            <?php endif; ?>
                            <tr>
                                <td class="p-3"><strong><?php echo e(lang('Gateway fees', 'checkout')); ?></strong></td>
                                <td class="p-3">
                                    +<?php echo e(priceSymbol($trx->fees)); ?>

                                </td>
                            </tr>
                            <tr>
                                <td class="p-3">
                                    <h5 class="mb-0"><strong><?php echo e(lang('Total', 'checkout')); ?></strong></h5>
                                </td>
                                <td class="p-3">
                                    <h5 class="mb-0">
                                        <strong><?php echo e(priceSymbol($trx->total + $trx->fees)); ?></strong>
                                    </h5>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <form action="<?php echo e(route('ipn.razorpay')); ?>" method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="checkout_id" value="<?php echo e($trx->checkout_id); ?>">
                        <script src="https://checkout.razorpay.com/v1/checkout.js"
                            <?php $__currentLoopData = $details; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                data-<?php echo e($key); ?>="<?php echo e($value); ?>" <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>>
                        </script>
                    </form>
                    <a href="<?php echo e(route('user.settings.subscription')); ?>"
                        class="btn btn-outline-primary ldp-btn-gradient btn-lg w-100 mt-3"><?php echo e(lang('Cancel Payment', 'checkout')); ?></a>
                </div>
            </div>
        </div>
    </div>
    <?php $__env->startPush('scripts'); ?>
        <script>
            "use strict";
            let razorpayPaymentButton = $('.razorpay-payment-button');
            razorpayPaymentButton.addClass('btn btn-primary btn-lg w-100');
        </script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\gateways\razorpay.blade.php ENDPATH**/ ?>