
<?php $__env->startSection('title', lang('Checkout', 'checkout')); ?>
<?php $__env->startSection('content'); ?>
    <div class="checkout">
        <?php if($transaction->type == 4): ?>
            <div class="alert alert-primary">
                <h5 class="alert-heading"><i
                        class="fa-regular fa-circle-question me-2"></i><?php echo e(lang('Important Notice !', 'checkout')); ?></h5>
                <p class="mb-0"> <?php echo e(lang('downgrading notice', 'checkout')); ?>

                </p>
            </div>
        <?php elseif($transaction->type == 3): ?>
            <div class="alert alert-primary">
                <h5 class="alert-heading mb-3"><i
                        class="fa-regular fa-circle-question me-2"></i><?php echo e(lang('Important Notice !', 'checkout')); ?></h5>
                <p class="mb-0"> <?php echo e(lang('upgrading notice', 'checkout')); ?>

                </p>
            </div>
        <?php endif; ?>
        <div class="row g-3">
            <div class="col-12 col-lg-7 col-xl-8 order-2 order-lg-1">
                <form id="checkoutForm" action="<?php echo e(route('checkout.proccess', $transaction->checkout_id)); ?>" method="POST"
                    data-checkout-plan="<?php echo e($transaction->plan_id); ?>" data-checkout-value="<?php echo e(round((float) $transaction->total, 2)); ?>"
                    data-checkout-currency="<?php echo e(strtoupper((string) (settings('currency')->code ?? ''))); ?>">
                    <?php echo csrf_field(); ?>
                    <?php if($transaction->trial_days > 0): ?>
                        <input type="hidden" name="trial_browser_fingerprint">
                    <?php endif; ?>
                    <div class="card-v mb-3">
                        <h6 class="fs-6 text-uppercase mb-4"><?php echo e(lang('Payment Methods', 'checkout')); ?></h6>
                        <?php if($transaction->total != 0 || $transaction->trial_days > 0): ?>
                            <div class="row row-cols-1 row-cols-md-2 g-3">
                                <?php $__empty_1 = true; $__currentLoopData = $paymentGateways; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $paymentGateway): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <div class="col">
                                        <div class="payment-method">
                                            <div class="payment-img">
                                                <img src="<?php echo e(asset($paymentGateway->logo)); ?>"
                                                    alt="<?php echo e($paymentGateway->name); ?>">
                                            </div>
                                            <span class="payment-title"><?php echo e($paymentGateway->name); ?></span>
                                            <input class="form-check-input" type="radio" name="payment_method"
                                                id="<?php echo e($paymentGateway->alias); ?>" value="<?php echo e($paymentGateway->id); ?>"
                                                <?php echo e($loop->first ? 'checked' : ''); ?>>
                                            <label class="form-check-label" for="<?php echo e($paymentGateway->alias); ?>"></label>
                                        </div>
                                    </div>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <div class="col-lg-12">
                                        <div class="alert alert-info mb-0">
                                            <?php echo e(lang('No payment methods available right now please try again later.', 'checkout')); ?>

                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info mb-0">
                                <?php echo e(lang('No payment method needed.', 'checkout')); ?>

                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-v">
                        <h6 class="fs-6 text-uppercase mb-4"><?php echo e(lang('Billing address', 'checkout')); ?></h6>
                        <div class="row row-cols-1 row-cols-sm-2 g-3 mb-3">
                            <div class="col">
                                <label class="form-label text-dark"><?php echo e(lang('First Name', 'forms')); ?> : </label>
                                <input type="firstname" name="firstname" class="form-control form-control-md"
                                    placeholder="<?php echo e(lang('First Name', 'forms')); ?>" value="<?php echo e($user->firstname); ?>"
                                    required>
                            </div>
                            <div class="col">
                                <label class="form-label text-dark"><?php echo e(lang('Last Name', 'forms')); ?> : </label>
                                <input type="lastname" name="lastname" class="form-control form-control-md"
                                    placeholder="<?php echo e(lang('Last Name', 'forms')); ?>" value="<?php echo e($user->lastname); ?>" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-dark"><?php echo e(lang('Address line 1', 'forms')); ?></label>
                            <input type="text" name="address_1" class="form-control form-control-md"
                                value="<?php echo e(@$user->address->address_1); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-dark"><?php echo e(lang('Address line 2', 'forms')); ?> :</label>
                            <input type="text" name="address_2" class="form-control form-control-md"
                                placeholder="<?php echo e(lang('Apartment, suite, etc. (optional)', 'checkout')); ?>"
                                value="<?php echo e(@$user->address->address_2); ?>">
                        </div>
                        <div class="row">
                            <div class="col-lg-4">
                                <div class="mb-3">
                                    <label class="form-label text-dark"><?php echo e(lang('City', 'forms')); ?></label>
                                    <input type="text" name="city" class="form-control form-control-md"
                                        value="<?php echo e(@$user->address->city); ?>" required>
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="mb-3">
                                    <label class="form-label text-dark"><?php echo e(lang('State', 'forms')); ?></label>
                                    <input type="text" name="state" class="form-control form-control-md"
                                        value="<?php echo e(@$user->address->state); ?>" required>
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="mb-3">
                                    <label class="form-label text-dark"><?php echo e(lang('Postal code', 'forms')); ?></label>
                                    <input type="text" name="zip" class="form-control form-control-md"
                                        value="<?php echo e(@$user->address->zip); ?>" required>
                                </div>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label text-dark"><?php echo e(lang('Country', 'forms')); ?></label>
                            <select name="country" class="form-select form-select-md" required>
                                <?php $__currentLoopData = countries(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $country): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($country->id); ?>"
                                        <?php echo e($country->id == $detectedCountryId ? 'selected' : ''); ?>>
                                        <?php echo e($country->name); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                    </div>
                </form>
                <div class="card-v mt-3 d-block d-lg-none">
                    <div class="protect">
                        <i class="fas fa-shield-alt"></i>
                        <div>
                            <span
                                class="h6 text-uppercase mb-2 d-block text-dark"><?php echo e(lang('SSL Secure Payment', 'checkout')); ?></span>
                            <p class="text-muted mb-0">
                                <?php echo e(lang('Your information is protected by 256-bit SSL encryption', 'checkout')); ?></p>
                        </div>
                    </div>
                </div>
                <div class="mt-3 d-flex d-lg-none">
                    <?php if($transaction->trial_days > 0): ?>
                        <button form="checkoutForm" class="btn btn-primary ldp-btn-gradient btn-lg w-100">Continue to Stripe</button>
                    <?php elseif($transaction->total != 0): ?>
                        <button form="checkoutForm"
                            class="btn btn-primary ldp-btn-gradient btn-lg w-100"><?php echo e(lang('Pay Now', 'checkout')); ?></button>
                    <?php else: ?>
                        <button form="checkoutForm"
                            class="btn btn-primary ldp-btn-gradient btn-lg w-100"><?php echo e(lang('Continue', 'checkout')); ?></button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-12 col-lg-5 col-xl-4 order-1 order-lg-2">
                <div class="card-v mb-3">
                    <h6 class="fs-6 text-uppercase mb-4"><?php echo e(lang('Order Summary', 'checkout')); ?></h6>
                    <div class="plan-payment">
                        <div class="plan-payment-body">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span class="text-dark"><?php echo e($transaction->plan->name . ' ' . lang('Plan', 'checkout')); ?>

                                    (<?php echo e(formatInterval($transaction->plan->interval)); ?>)</span>
                                <span
                                    class="h6 mb-0"><?php echo e(priceSymbol($transaction->details_before_discount->price)); ?></span>
                            </div>
                            <?php if($transaction->details_before_discount->tax != 0): ?>
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="text-dark"><?php echo e(lang('Tax', 'checkout')); ?></span>
                                    <span
                                        class="h6 mb-0">+<?php echo e(priceSymbol($transaction->details_before_discount->tax)); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if($transaction->coupon): ?>
                                <div class="total d-flex justify-content-between align-items-center mb-3">
                                    <span class="text-dark"><?php echo e(lang('Subtotal', 'checkout')); ?></span>
                                    <span
                                        class="h6 mb-0"><?php echo e(priceSymbol($transaction->details_before_discount->total)); ?></span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="text-success"><?php echo e(lang('Discount', 'checkout')); ?>

                                        (<?php echo e($transaction->coupon->percentage); ?>%)</span>
                                    <span
                                        class="h6 mb-0">-<?php echo e(priceSymbol($transaction->details_before_discount->total - $transaction->total)); ?></span>
                                </div>
                                <div class="total d-flex justify-content-between align-items-center">
                                    <span class="text-dark h5"><?php echo e($transaction->trial_days > 0 ? 'After trial' : lang('Total', 'checkout')); ?></span>
                                    <span class="h6 mb-0 h5"><?php echo e(priceSymbol($transaction->total)); ?></span>
                                </div>
                            <?php else: ?>
                                <div class="total d-flex justify-content-between align-items-center h6 mt-3 text-primary">
                                    <span class="mb-0 h5"><?php echo e($transaction->trial_days > 0 ? 'After trial' : lang('Total', 'checkout')); ?></span>
                                    <span class="mb-0 h5"><?php echo e(priceSymbol($transaction->total)); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if($transaction->trial_days > 0): ?>
                        <div class="alert alert-info mb-0 mt-4">
                            Your <?php echo e($transaction->trial_days); ?>-day trial starts with <?php echo e(priceSymbol(0)); ?> due today.
                            A card is required. If you complete checkout today, your first bill is expected on
                            <?php echo e(now()->addDays($transaction->trial_days)->format('M j, Y')); ?> unless you cancel before the trial ends.
                            Your trial starts after Stripe verifies your card and your eligibility is confirmed.
                        </div>
                    <?php elseif($transaction->total != 0): ?>
                        <div class="alert alert-warning mb-0 mt-4">
                            <span><?php echo e(lang('Payment gateways may charge extra fees', 'checkout')); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if(!$transaction->plan->isFree()): ?>
                    <div class="card-v mb-3">
                        <h6 class="fs-6 text-uppercase mb-3"><?php echo e(lang('Coupon Code', 'checkout')); ?></h6>
                        <?php if(!$transaction->coupon): ?>
                            <form action="<?php echo e(route('checkout.coupon.apply', $transaction->checkout_id)); ?>"
                                method="POST">
                                <?php echo csrf_field(); ?>
                                <div class="input-group">
                                    <input type="text" name="coupon_code" class="form-control form-control-md"
                                        placeholder="<?php echo e(lang('Enter coupon code', 'checkout')); ?>" max="20"
                                        value="<?php echo e(old('coupon_code')); ?>" required>
                                    <button
                                        class="btn btn-primary ldp-btn-gradient btn-md pe-3 ps-3"><?php echo e(lang('Apply', 'checkout')); ?></button>
                                </div>
                            </form>
                        <?php else: ?>
                            <div class="d-flex justify-content-between align-items-center alert alert-primary mb-0 py-2">
                                <span>
                                    <i class="fa-solid fa-ticket me-2"></i><?php echo e($transaction->coupon->code); ?>

                                </span>
                                <form action="<?php echo e(route('checkout.coupon.remove', $transaction->checkout_id)); ?>"
                                    method="POST">
                                    <?php echo csrf_field(); ?>
                                    <button class="btn btn-link ldp-btn-gradient p-0 m-0 text-danger action-confirm">
                                        <i class="fa fa-times"></i>
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="card-v d-none d-lg-block mb-3">
                    <div class="protect">
                        <i class="fas fa-shield-alt"></i>
                        <div>
                            <span
                                class="h6 text-uppercase mb-2 d-block text-dark"><?php echo e(lang('SSL Secure Payment', 'checkout')); ?></span>
                            <p class="text-muted mb-0">
                                <?php echo e(lang('Your information is protected by 256-bit SSL encryption', 'checkout')); ?></p>
                        </div>
                    </div>
                </div>
                <div class="d-none d-lg-flex">
                    <?php if($transaction->trial_days > 0): ?>
                        <button form="checkoutForm" class="btn btn-primary ldp-btn-gradient btn-lg w-100">Continue to Stripe</button>
                    <?php elseif($transaction->total != 0): ?>
                        <button form="checkoutForm"
                            class="btn btn-primary ldp-btn-gradient btn-lg w-100"><?php echo e(lang('Pay Now', 'checkout')); ?></button>
                    <?php else: ?>
                        <button form="checkoutForm"
                            class="btn btn-primary ldp-btn-gradient btn-lg w-100"><?php echo e(lang('Continue', 'checkout')); ?></button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/checkout.js'); ?>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\checkout.blade.php ENDPATH**/ ?>