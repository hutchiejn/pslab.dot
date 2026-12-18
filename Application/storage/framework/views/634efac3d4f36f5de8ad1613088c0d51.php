
<?php $__env->startSection('html_class', 'psl-modal-stable pricing-page psl-automation-home'); ?>
<?php $__env->startSection('title', lang('Pricing', 'pages')); ?>
<?php $__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/home.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/home.css'))); ?>">
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
    <?php echo ads_other_pages_top(); ?>

    <div class="tl-pricing">
        <div class="pricing-redesign pricing-static-cards">
            <div class="row justify-content-center">
                <div class="col-lg-10 col-xl-9">
                    <div class="legal-page-header mb-5">
                        <h1 class="legal-page-title mb-3">Choose the Right Plan for Your Trading Workflow</h1>
                        <p class="legal-page-subtitle">Access the tools, strategies, and features you need to trade with more structure and confidence. Start with the plan that fits your goals, and upgrade anytime as your trading needs grow.</p>
                    </div>
                </div>
            </div>

            <?php
                $dailyPlanBucket = ($dailyPlans ?? collect())->values();
                $monthlyPlanBucket = ($monthlyPlans ?? collect())->values();
                $yearlyPlanBucket = ($yearlyPlans ?? collect())->values();

                $monthlyBucket = $monthlyPlanBucket->concat($dailyPlanBucket)->values();
                $yearlyBucket = $yearlyPlanBucket->values();

                $planGroups = collect([
                    ['key' => 'monthly', 'label' => 'Monthly', 'plans' => $monthlyBucket],
                    ['key' => 'yearly', 'label' => 'Yearly', 'plans' => $yearlyBucket],
                ])->filter(fn ($group) => $group['plans']->isNotEmpty())->values();
            ?>

            <?php if($planGroups->count() > 1): ?>
                <div class="tl-plan-switch-wrap">
                    <div class="plan-switcher pricing-switcher" aria-label="Billing period">
                        <?php $__currentLoopData = $planGroups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <button type="button" class="plan-switcher-item <?php echo e($loop->first ? 'active' : ''); ?>">
                                <span class="pricing-switch-label"><?php echo e($group['label']); ?></span>
                                <?php if($group['key'] === 'yearly' && ($planSavings['badge_percentage'] ?? null)): ?>
                                    <span class="pricing-switch-save">
                                        Save <?php echo e(($planSavings['badge_is_up_to'] ?? false) ? 'up to ' : ''); ?><?php echo e($planSavings['badge_percentage']); ?>%
                                    </span>
                                <?php endif; ?>
                            </button>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php echo $__env->make('partials.pricing.plan-cards', ['planGroups' => $planGroups], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </div>
    </div>

    <section class="tl-section tl-section-soft mt-5" aria-labelledby="pricing-setup-title">
        <div class="container">
            <div class="tl-section-head">
                <span class="tl-badge">Setup in minutes</span>
                <h2 id="pricing-setup-title">From plan to automated execution in four steps.</h2>
                <p>Choose your plan, connect an exchange, configure a bot, and route your TradingView alerts to it.</p>
            </div>

            <div class="tl-steps">
                <article class="tl-step-card">
                    <span class="tl-step-number">1</span>
                    <h3>Pick your plan</h3>
                    <p>Select the bot capacity, margin allowance, sharing, and exchange access that fit your workflow.</p>
                </article>
                <article class="tl-step-card">
                    <span class="tl-step-number">2</span>
                    <h3>Connect an exchange</h3>
                    <p>Add and verify a supported spot or futures account using your exchange API credentials.</p>
                </article>
                <article class="tl-step-card">
                    <span class="tl-step-number">3</span>
                    <h3>Create or copy a bot</h3>
                    <p>Set your symbol, position size, leverage, and risk rules, or copy a Public Bot.</p>
                </article>
                <article class="tl-step-card">
                    <span class="tl-step-number">4</span>
                    <h3>Add TradingView alerts</h3>
                    <p>Connect the secure bot webhook, then monitor executions, positions, SL/TP, and scheduled actions.</p>
                </article>
            </div>
        </div>
    </section>

    <?php echo ads_other_pages_bottom(); ?>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\pricing.blade.php ENDPATH**/ ?>