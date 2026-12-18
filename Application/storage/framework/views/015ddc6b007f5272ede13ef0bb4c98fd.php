<?php if (! $__env->hasRenderedOnce('d072239e-8ec6-4257-be4e-a0691ca36995')): $__env->markAsRenderedOnce('d072239e-8ec6-4257-be4e-a0691ca36995'); ?>
    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'planActionConfirmModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'planActionConfirmModal','theme' => 'dark','footerAlign' => 'end']); ?>
        <p class="bot-muted mb-0" id="planActionConfirmModalText"></p>

         <?php $__env->slot('footer', null, []); ?> 
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary ldp-btn-gradient btn-sm px-4" id="planActionConfirmSubmit" data-processing-submit data-processing-text="Processing...">Continue</button>
         <?php $__env->endSlot(); ?>
     <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>

    <?php $__env->startPush('scripts'); ?>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const modal = document.getElementById('planActionConfirmModal');
                const title = document.getElementById('planActionConfirmModalLabel');
                const text = document.getElementById('planActionConfirmModalText');
                const submit = document.getElementById('planActionConfirmSubmit');
                let trigger = null;
                let planActionFormSequence = 0;

                document.body.appendChild(modal);

                modal.addEventListener('show.bs.modal', function (event) {
                    trigger = event.relatedTarget;
                    const action = trigger.textContent.trim() || 'Continue';
                    const plan = trigger.dataset.planName || 'selected';
                    const form = trigger.closest('form');
                    const trialDays = Number(trigger.dataset.planTrialDays);

                    title.textContent = trialDays > 0 ? action : 'Confirm plan selection';
                    text.textContent = trialDays > 0
                        ? 'Continue with the ' + plan + ' trial. Stripe requires a card. Review your trial and billing terms at checkout.'
                        : 'Continue with the ' + plan + ' plan? You can review the payment details before completing this change.';
                    submit.textContent = action;

                    if (form) {
                        if (!form.id) {
                            planActionFormSequence += 1;
                            form.id = 'planActionConfirmForm-' + planActionFormSequence;
                        }

                        submit.setAttribute('form', form.id);
                    } else {
                        submit.removeAttribute('form');
                    }
                });

                modal.addEventListener('hidden.bs.modal', function () {
                    trigger = null;
                });

                submit.addEventListener('click', function () {
                    if (!trigger) {
                        return;
                    }

                    const eventName = trigger.dataset.metaPixelEvent;
                    const payload = trigger.dataset.metaPixelPayload;
                    if (eventName && typeof window.trackMetaPixelEvent === 'function') {
                        try {
                            window.trackMetaPixelEvent(eventName, payload ? JSON.parse(payload) : {});
                        } catch (error) {
                            window.trackMetaPixelEvent(eventName, {});
                        }
                    }
                });
            });
        </script>
    <?php $__env->stopPush(); ?>
<?php endif; ?>

<?php
    $pricingUser = authUser();
    $pricingTrials = app(\App\Services\PlanDisplayService::class)->getPricingTrialDays($planGroups, $pricingUser);
?>
<div class="plans">
    <?php $__currentLoopData = $planGroups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <?php
            $currencySymbol = settings('currency')->symbol ?? '$';
            $currencyIsLeading = (int) (settings('currency')->position ?? 1) === 1;
            $metaPixelPlanViewPayload = [
                'content_ids' => $group['plans']->pluck('id')->map(fn ($id) => (string) $id)->values()->all(),
                'content_name' => isset($group['label']) ? $group['label'] . ' subscription plans' : 'Subscription plans',
                'content_type' => 'product',
                'currency' => strtoupper((string) (settings('currency')->code ?? '')),
            ];
        ?>
        <div class="plans-item <?php echo e($loop->first ? 'active' : ''); ?>" data-meta-pixel-view-content='<?php echo json_encode($metaPixelPlanViewPayload, 15, 512) ?>'>
            <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 justify-content-center align-items-stretch g-3">
                <?php $__currentLoopData = $group['plans']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php
                        $yearlySaving = $plan->isYearly()
                            ? ($planSavings['by_plan_id'][(int) $plan->getKey()] ?? null)
                            : null;
                        $displayPrice = $yearlySaving['monthly_equivalent'] ?? $plan->price;
                        $formattedPrice = $plan->isFree() ? null : price($displayPrice);
                        $priceParts = $formattedPrice ? explode('.', $formattedPrice, 2) : [null, null];
                        $priceWhole = $priceParts[0] ?? null;
                        $priceCents = $priceParts[1] ?? '00';
                        $billingUnit = $plan->interval_unit;
                        $trialDays = $pricingTrials->get($plan->id, 0);
                        $billingPrice = preg_replace('/\.00$/', '', price($plan->price));
                        $billingAmount = $currencyIsLeading ? $currencySymbol . $billingPrice : $billingPrice . $currencySymbol;
                        $description = trim((string) $plan->short_description);
                        if ($plan->isDaily() && ($description === '' || strcasecmp(rtrim($description, '.'), 'Full access to all features, billed daily') === 0)) {
                            $description = 'Powerful trading automation with flexible daily billing.';
                        }
                        $exchangesByMarket = collect($plan->getAllowedExchangeDisplayItems())->groupBy('market_types');
                        $exchangeAccountsPerBot = $plan->maxExchangeTargetsPerBot();
                        $supportsMultiExchange = $exchangeAccountsPerBot > 1;

                        $formattedBotLimit = str_replace(
                            ['Unlimited Active Bots', ' Active Bots', ' Active Bot'],
                            ['Unlimited Active Trading Bots', ' Active Trading Bots', ' Active Trading Bot'],
                            $plan->getFormattedBotLimit()
                        );
                    ?>
                    <div class="col">
                        <div class="plan-outer <?php echo e($plan->isFeatured() ? 'has-popular-badge' : ''); ?>">
                            <?php if($plan->isFeatured()): ?>
                                <span class="plan-popular-badge">Most Popular</span>
                            <?php endif; ?>
                            <div class="plan <?php echo e($plan->isFeatured() ? 'pro is-featured' : ''); ?>">
                                <div class="plan-header">
                                    <div class="plan-title-row">
                                        <h3 class="pricing-plan-title"><?php echo e($plan->name); ?></h3>
                                        <?php if($trialDays > 0): ?>
                                            <span class="plan-trial-badge">
                                                <i class="fa-regular fa-clock" aria-hidden="true"></i>
                                                <?php echo e($trialDays); ?>-day free trial
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="plan-subtitle"><?php echo e($description ?: 'Trading automation with plan-based bot and exchange access.'); ?></p>
                                </div>
                                <div class="plan-body">
                                    <div class="plan-price">
                                        <div class="plan-price-main">
                                            <?php if($plan->isFree()): ?>
                                                <p class="mb-0 plan-price-free"><?php echo e(lang('Free', 'plans')); ?></p>
                                            <?php else: ?>
                                                <p class="mb-0">
                                                    <?php if($currencyIsLeading): ?>
                                                        <span class="plan-price-currency"><?php echo e($currencySymbol); ?></span>
                                                    <?php endif; ?>
                                                    <span class="plan-price-amount">
                                                            <span class="plan-price-whole"><?php echo e($priceWhole); ?></span><?php if($priceCents !== '00'): ?><span class="plan-price-cents">.<?php echo e($priceCents); ?></span><?php endif; ?>
                                                    </span>
                                                    <?php if (! ($currencyIsLeading)): ?>
                                                        <span class="plan-price-currency plan-price-currency-trailing"><?php echo e($currencySymbol); ?></span>
                                                    <?php endif; ?>
                                                </p>
                                                <span class="plan-price-period">/ <?php echo e($yearlySaving ? 'month' : $billingUnit); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (! ($plan->isFree())): ?>
                                            <?php if($yearlySaving): ?>
                                                <div
                                                    class="plan-yearly-summary"
                                                    role="group"
                                                    aria-label="Yearly billing summary"
                                                >
                                                    <span class="plan-yearly-charge">
                                                        Billed annually:
                                                        <strong><?php echo e(priceSymbol($yearlySaving['annual_price'])); ?>/year</strong>
                                                    </span>
                                                    <span class="plan-yearly-saving">
                                                        <strong class="plan-yearly-percentage">Save <?php echo e($yearlySaving['percentage']); ?>%</strong>
                                                        <span aria-hidden="true">·</span>
                                                        <span class="plan-yearly-amount">You save <?php echo e(priceSymbol($yearlySaving['annual_savings'])); ?>/year</span>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="plan-script-list-shell plan-feature-list-shell">
                                        <div class="plan-script-list-title">Plan includes</div>
                                        <ul class="plan-script-list plan-feature-list mb-0">
                                            <?php if(!$plan->advertisements): ?>
                                                <li class="plan-script-item plan-feature-item">
                                                    <i class="fa fa-check-circle"></i>
                                                    <span class="plan-script-name"><?php echo e(lang('Ad-free experience', 'plans')); ?></span>
                                                </li>
                                            <?php endif; ?>
                                            <li class="plan-script-item plan-feature-item">
                                                <i class="fa fa-check-circle"></i>
                                                <span class="plan-script-name"><?php echo e($formattedBotLimit); ?></span>
                                            </li>
                                            <li class="plan-script-item plan-feature-item">
                                                <i class="fa fa-check-circle"></i>
                                                <span class="plan-script-name"><?php echo e($plan->getFormattedBotMarginLimit()); ?></span>
                                            </li>
                                            <?php if($supportsMultiExchange): ?>
                                                <li class="plan-script-item plan-feature-item align-items-center">
                                                    <i class="fa fa-check-circle" aria-hidden="true"></i>
                                                    <span class="d-flex flex-grow-1 flex-wrap align-items-center justify-content-between gap-1">
                                                        <span class="fw-bold">Multi-Exchange Bots</span>
                                                        <span class="plan-exchange-limit">
                                                            Up to <?php echo e($exchangeAccountsPerBot); ?> accounts per bot
                                                        </span>
                                                    </span>
                                                </li>
                                            <?php endif; ?>
                                            <?php if($plan->allowsBotSharing()): ?>
                                                <li class="plan-script-item plan-feature-item">
                                                    <i class="fa fa-check-circle"></i>
                                                    <span class="plan-script-name">Share Bots with Users</span>
                                                    <span
                                                        class="ms-1"
                                                        role="img"
                                                        aria-label="Allows you to share selected trading bots with other <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> users."
                                                        title="Allows you to share selected trading bots with other <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> users."
                                                    >
                                                        <i class="fa fa-info-circle"></i>
                                                    </span>
                                                </li>
                                            <?php endif; ?>
                                            <?php if($plan->custom_features): ?>
                                                <?php $__currentLoopData = $plan->custom_features; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $customFeature): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                    <li class="plan-script-item plan-feature-item">
                                                        <i class="fa fa-check-circle"></i>
                                                        <span class="plan-script-name"><?php echo e(is_object($customFeature) ? $customFeature->name : $customFeature); ?></span>
                                                    </li>
                                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                            <?php endif; ?>
                                        </ul>
                                    </div>
                                    <?php if (! ($supportsMultiExchange)): ?>
                                        <div class="plan-limitations">
                                            <i class="fa fa-info-circle" aria-hidden="true"></i>
                                            <div>
                                                <strong>Plan limitations</strong>
                                                <div>One exchange account per bot. Multi-exchange bots are unavailable.</div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    <div class="plan-script-list-shell plan-exchange-access-shell">
                                        <div class="plan-exchange-heading">
                                            <div class="plan-script-list-title">Supported exchanges</div>
                                        </div>
                                        <?php if($exchangesByMarket->isNotEmpty()): ?>
                                            <?php $__currentLoopData = ['spot' => 'Spot', 'futures' => 'Futures']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $market => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <?php if($exchanges = $exchangesByMarket->get($market)): ?>
                                                    <div class="plan-exchange-group">
                                                        <span class="plan-exchange-market"><?php echo e($label); ?></span>
                                                        <ul class="plan-exchange-list mb-0" aria-label="<?php echo e($label); ?> exchanges">
                                                            <?php $__currentLoopData = $exchanges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $exchange): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                                <li class="plan-exchange-item">
                                                                    <span class="plan-exchange-chip" aria-hidden="true">
                                                                        <?php if(!empty($exchange['logo_url'])): ?>
                                                                            <img src="<?php echo e($exchange['logo_url']); ?>" alt="">
                                                                        <?php else: ?>
                                                                            <span><?php echo e(substr($exchange['label'], 0, 1)); ?></span>
                                                                        <?php endif; ?>
                                                                    </span>
                                                                    <span class="plan-exchange-name"><?php echo e($exchange['label']); ?></span>
                                                                </li>
                                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                        </ul>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        <?php else: ?>
                                            <span class="plan-exchange-summary">No exchanges listed</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="plan-footer">
                                    <?php echo planButton($plan, $trialDays); ?>

                                    <?php if($trialDays > 0): ?>
                                        <p class="plan-billing-note">
                                            <?php if (! ($pricingUser)): ?> For eligible subscribers. <?php endif; ?>
                                            Card required. <?php echo e($billingAmount); ?> per <?php echo e($billingUnit); ?> plus applicable tax after the trial unless you cancel before it ends.
                                        </p>
                                    <?php elseif(!$plan->isFree()): ?>
                                        <p class="plan-billing-note">Billed per <?php echo e($billingUnit); ?>. Applicable taxes are shown at checkout.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        </div>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\partials\pricing\plan-cards.blade.php ENDPATH**/ ?>