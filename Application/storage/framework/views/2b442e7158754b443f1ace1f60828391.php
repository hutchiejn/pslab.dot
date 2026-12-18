<!DOCTYPE html>
<html lang="<?php echo e(getLang()); ?>" class="dash-page">

<head>
    <?php echo $__env->make('global.head', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php $__env->startPush('styles'); ?>
        <?php echo app('Illuminate\Foundation\Vite')('resources/css/main.css'); ?>
        <link rel="stylesheet"
            href="<?php echo e(asset('assets/extra/css/user-light-mode.css')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/css/user-light-mode.css'))); ?>">
        <style>
            [data-subscription-cancellation-notice] .btn-warning.text-white {
                background-color: #8a5a00;
                border-color: #8a5a00;
            }
            [data-subscription-cancellation-notice] .btn-warning.text-white:hover,
            [data-subscription-cancellation-notice] .btn-warning.text-white:focus {
                background-color: #754c00;
                border-color: #754c00;
            }
            [data-subscription-cancellation-notice] .btn-warning.text-white:active {
                background-color: #654200;
                border-color: #654200;
            }
            [data-subscription-cancellation-notice] .btn-warning.text-white:focus-visible {
                outline: 2px solid #b77900;
                outline-offset: 2px;
            }
        </style>
    <?php $__env->stopPush(); ?>
    <?php echo $__env->make('global.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</head>

<body class="dash">
    <?php echo $__env->make('user.includes.navbar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php
        $showFeatureChangesNotice = request()->routeIs('user.dashboard.index')
            || request()->routeIs('user.bots.*')
            || request()->routeIs('user.exchange-accounts.*');
        $needsAccountSubscriptionPayload = auth()->check() && !isset($accountSubscriptionDisplay);
        $accountSubscriptionPayload = $needsAccountSubscriptionPayload
            ? app(\App\Services\AccountSubscriptionDisplayService::class)->buildForUser(auth()->user())
            : null;
        $accountSubscriptionDisplay = $accountSubscriptionDisplay
            ?? data_get($accountSubscriptionPayload, 'display');
        $featureChangesNotice = $featureChangesNotice
            ?? data_get($accountSubscriptionPayload, 'pending_feature_changes_notice');
        $accountSubscriptionAction = $accountSubscriptionDisplay['action'] ?? null;
        $impersonationService = app(\App\Services\Impersonation\ImpersonationService::class);
        $isImpersonatingSession = $impersonationService->isImpersonating(request());
    ?>
    <div class="dash-shell">
        <main class="dash-content px-0">
            <div class="container-xxl">
                <div class="row row-cols-auto justify-content-between align-items-center g-2 mb-4 dash-page-header <?php if(request()->routeIs('checkout.index')): ?> checkout-page-header <?php endif; ?>">
                    <div class="col">
                        <?php if(!request()->routeIs('checkout.proccess')): ?>
                            <h4 class="mb-2"><?php echo $__env->yieldContent('title'); ?></h4>
                            <?php echo $__env->make('user.includes.breadcrumb', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        <?php endif; ?>
                    </div>
                    <?php if (! empty(trim($__env->yieldContent('back')))): ?>
                        <div class="col">
                            <a href="<?php echo $__env->yieldContent('back'); ?>" class="btn btn-light ldp-btn-gradient btn-md px-3"><i
                                    class="fas fa-arrow-left me-2"></i><?php echo e(lang('back', 'account')); ?></a>
                        </div>
                    <?php endif; ?>
                    <?php if(request()->routeIs('user.dashboard.index')): ?>
                        <div class="col">
                            <?php
                                $dashboardSubscriptionState = $accountSubscriptionDisplay['state'] ?? null;
                                ?>
                            <div class="d-flex gap-2 flex-wrap">
                                <?php if($user->isSubscribed() && $dashboardSubscriptionState === 'cancel-scheduled'): ?>
                                <span class="badge-soft badge-warn">Subscription: Active</span>
                                <?php elseif($user->isSubscribed() && $dashboardSubscriptionState === 'action-required'): ?>
                                <span class="badge-soft badge-warn">Subscription: Action required</span>
                                <?php elseif($user->isSubscribed() && $dashboardSubscriptionState === 'expired'): ?>
                                <span class="badge-soft badge-warn">Subscription: Expired</span>
                                <?php elseif($user->isSubscribed() && $dashboardSubscriptionState === 'overdue'): ?>
                                <span class="badge-soft badge-warn">Subscription: Overdue</span>
                                <?php elseif($user->isSubscribed() && $user->subscription->isActive()): ?>
                                <span class="badge-soft badge-ok">Subscription: Active</span>
                                <?php else: ?>
                                <span class="badge-soft badge-warn">Subscription: Inactive</span>
                                <?php endif; ?>

                              </div>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="dash-content-body">
                    <?php if($isImpersonatingSession && authAdmin()): ?>
                        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <p class="mb-0">
                                <i class="fa-solid fa-user-secret me-2"></i>
                                You are impersonating <strong><?php echo e(authUser()->email); ?></strong> as admin <strong><?php echo e(authAdmin()->email); ?></strong>.
                            </p>
                            <form action="<?php echo e(route('user.impersonation.leave')); ?>" method="POST" class="mb-0" data-ajax-submit>
                                <?php echo csrf_field(); ?>
                                <button type="submit" class="btn btn-sm btn-dark" data-processing-submit data-processing-text="Leaving...">Leave impersonation</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <?php if(!empty($featureChangesNotice) && $showFeatureChangesNotice): ?>
                        <?php echo $__env->make('user.includes.feature-changes-notice', [
                            'featureChangesNotice' => $featureChangesNotice,
                        ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    <?php endif; ?>

                    <?php if(!request()->routeIs('checkout.index') && auth()->user()->isSubscribed()): ?>
                        <?php if(($accountSubscriptionDisplay['state'] ?? null) === 'cancel-scheduled'): ?>
                            <?php
                                $cancellationDate = dateFormat($accountSubscriptionDisplay['date'] ?? null);
                                $isCancelledTrial = ($accountSubscriptionDisplay['reason'] ?? null) === 'trial_cancel_scheduled';
                            ?>
                            <div class="alert alert-warning d-flex flex-column flex-md-row align-items-md-center gap-3"
                                data-subscription-cancellation-notice>
                                <div class="flex-grow-1">
                                    <p class="fw-bold mb-1 text-dark"><i class="fa-solid fa-triangle-exclamation me-2 text-warning" aria-hidden="true"></i><?php echo e(lang('Action Required!', 'account')); ?></p>
                                    <p class="mb-0 text-dark">
                                        <?php echo e(lang('Auto-renew is off.', 'account')); ?>

                                        <?php if($cancellationDate): ?>
                                            <?php echo e($isCancelledTrial ? lang('Trial access ends on', 'account') : lang('Access ends on', 'account')); ?> <strong><?php echo e($cancellationDate); ?></strong>.
                                        <?php else: ?>
                                            <?php echo e(lang('Resume your plan to keep access.', 'account')); ?>

                                        <?php endif; ?>
                                    </p>
                                </div>
                                <?php if(($accountSubscriptionAction['type'] ?? null) === 'post'): ?>
                                    <form action="<?php echo e($accountSubscriptionAction['url']); ?>" method="POST" class="d-grid flex-shrink-0 mb-0">
                                        <?php echo csrf_field(); ?>
                                        <button type="button"
                                            class="btn btn-warning text-white fw-bold py-2 action-confirm-modal"
                                            data-confirm-title="<?php echo e($accountSubscriptionAction['confirm']['title'] ?? ''); ?>"
                                            data-confirm-text="<?php echo e($accountSubscriptionAction['confirm']['text'] ?? ''); ?>"
                                            data-confirm-button="<?php echo e($accountSubscriptionAction['confirm']['confirm_button'] ?? ''); ?>"
                                            data-cancel-button="<?php echo e($accountSubscriptionAction['confirm']['cancel_button'] ?? ''); ?>"><i class="<?php echo e($accountSubscriptionAction['icon'] ?? 'fa-solid fa-rotate-left'); ?> me-2" aria-hidden="true"></i><?php echo e($accountSubscriptionAction['label']); ?></button>
                                    </form>
                                <?php elseif(!empty($accountSubscriptionAction['url'])): ?>
                                    <div class="d-grid flex-shrink-0">
                                        <a href="<?php echo e($accountSubscriptionAction['url']); ?>"
                                            class="btn btn-warning text-white fw-bold py-2"><i class="<?php echo e($accountSubscriptionAction['icon'] ?? 'fa-solid fa-rotate-left'); ?> me-2" aria-hidden="true"></i><?php echo e($accountSubscriptionAction['label']); ?></a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php elseif(auth()->user()->subscription->isActive()): ?>
                            <?php if(auth()->user()->subscription->isPaymentActionRequired()): ?>
                                <div class="alert alert-warning">
                                    <h5 class="mb-3"><i
                                            class="fa-solid fa-triangle-exclamation me-2"></i><?php echo e(lang('Action Required!', 'account')); ?>

                                    </h5>
                                    <p class="mb-0">Stripe needs additional card authentication before the latest invoice can be collected. Open Billing Center and complete the verification step.</p>
                                </div>
                            <?php elseif(auth()->user()->subscription->isOverdue()): ?>
                                <div class="alert alert-warning">
                                    <h5 class="mb-3"><i
                                            class="fa-solid fa-triangle-exclamation me-2"></i><?php echo e(lang('Action Required!', 'account')); ?>

                                    </h5>
                                    <p class="mb-0"><?php echo e($accountSubscriptionDisplay['notice']['message']); ?></p>
                                </div>
                            <?php elseif(auth()->user()->subscription->isAboutToExpire()): ?>
                                <div class="alert alert-warning">
                                    <h5 class="mb-3"><i
                                            class="fa-solid fa-triangle-exclamation me-2"></i><?php echo e(lang('Action Required!', 'account')); ?>

                                    </h5>
                                    <p class="mb-0"><?php echo e(lang('subscription about to expire notice', 'account')); ?>

                                    </p>
                                </div>
                            <?php elseif(auth()->user()->subscription->isExpired()): ?>
                                <div class="alert alert-danger">
                                    <h5 class="mb-3"><i
                                        class="fa-solid fa-triangle-exclamation me-2"></i><?php echo e(lang('Action Required!', 'account')); ?>

                                </h5>
                                    <p class="mb-0">
                                        <?php echo e($accountSubscriptionDisplay['notice']['message']); ?>

                                    </p>
                                </div>
                            <?php endif; ?>
                        <?php elseif(auth()->user()->subscription->isExpired()): ?>
                            <div class="alert alert-danger d-flex flex-column flex-md-row align-items-md-center gap-3"
                                data-subscription-expired-notice>
                                <div class="flex-grow-1">
                                    <p class="fw-bold mb-1"><i class="fa-solid fa-triangle-exclamation me-2" aria-hidden="true"></i><?php echo e(lang('Action Required!', 'account')); ?></p>
                                    <p class="mb-0">Your subscription access expired after the billing grace period. Resubscribe to restore your subscription.</p>
                                </div>
                                <div class="d-grid flex-shrink-0">
                                    <a href="<?php echo e(route('user.settings.billing')); ?>"
                                        class="btn btn-danger fw-bold py-2"><i class="fa-solid fa-credit-card me-2" aria-hidden="true"></i><?php echo e(lang('Resubscribe', 'account')); ?></a>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="<?php echo e(data_get($accountSubscriptionDisplay, 'notice.class', 'alert alert-danger')); ?>">
                                <p class="mb-0"><i
                                        class="fa-solid fa-triangle-exclamation me-2"></i><?php echo e(data_get($accountSubscriptionDisplay, 'notice.message', lang('subscription cancelled notice', 'account'))); ?>

                                    <?php if(($accountSubscriptionAction['type'] ?? null) === 'post'): ?>
                                        <form action="<?php echo e($accountSubscriptionAction['url']); ?>" method="POST" class="d-inline-block ms-1">
                                            <?php echo csrf_field(); ?>
                                            <button type="button"
                                                class="alert-link account-alert-link fw-semibold text-decoration-underline bg-transparent border-0 p-0 action-confirm-modal"
                                                data-confirm-title="<?php echo e($accountSubscriptionAction['confirm']['title'] ?? ''); ?>"
                                                data-confirm-text="<?php echo e($accountSubscriptionAction['confirm']['text'] ?? ''); ?>"
                                                data-confirm-button="<?php echo e($accountSubscriptionAction['confirm']['confirm_button'] ?? ''); ?>"
                                                data-cancel-button="<?php echo e($accountSubscriptionAction['confirm']['cancel_button'] ?? ''); ?>"><?php echo e($accountSubscriptionAction['label']); ?></button>
                                        </form>
                                    <?php elseif(!empty($accountSubscriptionAction['url'])): ?>
                                        <a href="<?php echo e($accountSubscriptionAction['url']); ?>"
                                            class="alert-link account-alert-link fw-semibold text-decoration-underline ms-1"><?php echo e($accountSubscriptionAction['label']); ?></a>
                                    <?php endif; ?>
                                </p>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php echo $__env->yieldContent('content'); ?>
                </div>
            </div>
        </main>
        <?php echo $__env->yieldPushContent('modals'); ?>
        <?php echo $__env->make('user.includes.footer', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    </div>
    <?php $__env->startPush('scripts'); ?>
        
        <?php echo app('Illuminate\Foundation\Vite')('resources/js/main.js'); ?>
    <?php $__env->stopPush(); ?>
    <?php echo $__env->make('configurations.config', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('configurations.widgets', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('global.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</body>

</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\layouts\app.blade.php ENDPATH**/ ?>