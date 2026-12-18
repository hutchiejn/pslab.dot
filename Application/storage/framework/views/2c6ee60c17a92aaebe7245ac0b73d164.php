
<?php $__env->startSection('title', $confirmed ? 'Checkout complete' : 'Confirming payment'); ?>
<?php $__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/extra/css/checkout-success.css')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/css/checkout-success.css'))); ?>">
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
    <section class="card-v p-0 checkout-result" aria-labelledby="checkout-result-title">
        <div class="settings-box-header border-bottom px-4 py-4 checkout-result__header">
            <h6 class="mb-0"><?php echo e($confirmed ? 'Checkout complete' : 'Confirming payment'); ?></h6>
            <span class="badge <?php echo e($confirmed ? 'bg-success' : 'bg-warning text-dark'); ?>"><?php echo e($confirmed ? ($transaction->total > 0 ? 'Paid' : 'Complete') : 'Pending'); ?></span>
        </div>
        <div class="checkout-result__body">
            <div class="checkout-result__main">
                <div class="checkout-result__icon <?php echo e($confirmed ? 'text-success' : 'text-warning'); ?>" aria-hidden="true">
                    <i class="fa-solid <?php echo e($confirmed ? 'fa-check' : 'fa-clock'); ?>"></i>
                </div>
                <p class="text-muted mb-2">
                    <?php echo e($confirmed ? ($transaction->total > 0 ? 'Payment confirmed' : 'Checkout complete') : 'Awaiting confirmation'); ?>

                </p>
                <h1 class="h4 mb-3" id="checkout-result-title"><?php echo e($confirmed ? ($transaction->total > 0 ? 'Thank you for your purchase' : ($transaction->trial_days > 0 ? 'Your free trial is ready' : 'Your subscription is ready')) : 'We are confirming your payment'); ?></h1>
                <p class="text-muted mb-0 checkout-result__description">
                    <?php echo e($confirmed ? 'Your checkout is complete. You can review your subscription or continue to your dashboard.' : 'Your payment provider has not confirmed this transaction yet. This page will check again shortly. You can also check the status below.'); ?>

                </p>
                <div class="checkout-result__actions">
                    <?php if($confirmed): ?>
                        <a href="<?php echo e(route('user.dashboard.index')); ?>" class="btn btn-primary ldp-btn-gradient">
                            Go to dashboard <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                        </a>
                    <?php else: ?>
                        <a href="<?php echo e(route('user.settings.subscription.success', $transaction->checkout_id)); ?>" class="btn btn-primary ldp-btn-gradient">
                            Check payment status <i class="fa-solid fa-arrow-rotate-right" aria-hidden="true"></i>
                        </a>
                        <a href="<?php echo e(route('user.dashboard.index')); ?>">Go to dashboard</a>
                    <?php endif; ?>
                    <a href="<?php echo e(route('user.settings.subscription')); ?>" class="btn btn-outline-primary">View subscription</a>
                </div>
            </div>
            <aside class="checkout-result__receipt border" aria-label="Order summary">
                <div class="checkout-result__receipt-header">
                    <h6 class="mb-0"><i class="fa-solid fa-receipt me-2" aria-hidden="true"></i>Order summary</h6>
                </div>
                <div class="checkout-result__amount">
                    <span class="text-muted"><?php echo e($confirmed ? 'Amount paid' : 'Order total'); ?></span>
                    <strong class="h3 mb-0"><?php echo e(priceSymbol($transaction->total)); ?></strong>
                </div>
                <dl class="checkout-result__details">
                    <div>
                        <dt class="text-muted">Plan</dt>
                        <dd><span class="h6 mb-0"><?php echo e($transaction->plan->name); ?></span></dd>
                    </div>
                    <div>
                        <dt class="text-muted">Reference</dt>
                        <dd class="checkout-result__reference"><span class="h6 mb-0">#<?php echo e($transaction->id); ?></span></dd>
                    </div>
                </dl>
                <a href="<?php echo e(route('user.settings.payment-history')); ?>" class="checkout-result__history">
                    View payment history <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </a>
            </aside>
        </div>
    </section>
<?php $__env->stopSection(); ?>
<?php $__env->startPush('scripts'); ?>
    <?php
        $googleAnalytics = extension('google_analytics');
        $metaPixel = extension('meta_pixel');
        $trackingData = [
            'purchase' => $purchase,
            'trial' => $trial,
            'pending' => !$confirmed,
            'reference' => $transaction->checkout_id,
            'google' => $googleAnalytics?->status ? ($googleAnalytics->credentials->measurement_id ?? null) : null,
            'meta' => $metaPixel?->status ? ($metaPixel->credentials->pixel_id ?? null) : null,
        ];
    ?>
    <script id="purchase-success-data" type="application/json"><?php echo json_encode($trackingData, 15, 512) ?></script>
    <script src="<?php echo e(asset('assets/extra/js/purchase-success.js')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/js/purchase-success.js'))); ?>"></script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\settings\subscription-success.blade.php ENDPATH**/ ?>