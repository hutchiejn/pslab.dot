
<section id="pricing" class="ldp-section py-5">
  <div class="container">
    <div class="pricing-redesign">
      <div class="legal-page-header mb-5">
        <h2 class="legal-page-title mb-3">Choose the Right Plan for Your Trading Workflow</h2>
        <p class="legal-page-subtitle">Access the tools, strategies, and features you need to trade with more structure and confidence. Start with the plan that fits your goals, and upgrade anytime as your trading needs grow.</p>
      </div>

      <?php
        $dailyPlans = $plans->where('interval', \App\Models\Plan::INTERVAL_DAILY)->values();
        $monthlyPlans = $plans->where('interval', \App\Models\Plan::INTERVAL_MONTHLY)->values();
        $yearlyPlans = $plans->where('interval', \App\Models\Plan::INTERVAL_YEARLY)->values();

        $monthlyBucket = $monthlyPlans->concat($dailyPlans)->values();
        $yearlyBucket = $yearlyPlans->values();

        $planGroups = collect([
          ['key' => 'monthly', 'label' => 'Monthly', 'plans' => $monthlyBucket],
          ['key' => 'yearly', 'label' => 'Yearly', 'plans' => $yearlyBucket],
        ])->filter(fn ($group) => $group['plans']->isNotEmpty())->values();
      ?>

      <?php if($planGroups->count() > 1): ?>
        <div class="d-flex justify-content-center mb-5">
          <div class="plan-switcher pricing-switcher">
            <?php $__currentLoopData = $planGroups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
              <span class="plan-switcher-item <?php echo e($loop->first ? 'active' : ''); ?>">
                <span class="pricing-switch-label"><?php echo e($group['label']); ?></span>
                <?php if($group['key'] === 'yearly' && ($planSavings['badge_percentage'] ?? null)): ?>
                  <span class="pricing-switch-save">
                    Save <?php echo e(($planSavings['badge_is_up_to'] ?? false) ? 'up to ' : ''); ?><?php echo e($planSavings['badge_percentage']); ?>%
                  </span>
                <?php endif; ?>
              </span>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
          </div>
        </div>
      <?php endif; ?>

      <?php echo $__env->make('partials.pricing.plan-cards', ['planGroups' => $planGroups], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    </div>

    
    <div class="mt-5 pt-4">
      <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-4">
        <div>
          <h2 class="ldp-section-title h3 mb-1">Setup in minutes</h2>
          <p class="ldp-section-sub mb-0">Subscribe → submit TradingView username → approval → add script + alerts.</p>
        </div>
      </div>

      <div class="row g-3">
        <div class="col-md-6 col-lg-3">
          <div class="ldp-glass p-4 h-100">
            <div class="ldp-chip mb-3">Step 1</div>
            <h3 class="h5 fw-semibold">Subscribe to a plan</h3>
            <p class="ldp-tiny mb-0">Choose a plan based on how many strategies you want access to.</p>
          </div>
        </div>

        <div class="col-md-6 col-lg-3">
          <div class="ldp-glass p-4 h-100">
            <div class="ldp-chip mb-3">Step 2</div>
            <h3 class="h5 fw-semibold">Enter your TradingView username</h3>
            <p class="ldp-tiny mb-0">We use it to grant access to invite-only scripts included in your plan.</p>
          </div>
        </div>

        <div class="col-md-6 col-lg-3">
          <div class="ldp-glass p-4 h-100">
            <div class="ldp-chip mb-3">Step 3</div>
            <h3 class="h5 fw-semibold">Admin approval → access granted</h3>
            <p class="ldp-tiny mb-0">Your request is reviewed, then your plan's strategies are enabled for your username.</p>
          </div>
        </div>

        <div class="col-md-6 col-lg-3">
          <div class="ldp-glass p-4 h-100">
            <div class="ldp-chip mb-3">Step 4</div>
            <h3 class="h5 fw-semibold">Add on TradingView + set alerts</h3>
            <p class="ldp-tiny mb-0">Add the strategy to your chart, then create alerts for manual trading or webhook automation.</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\partials\pricing.blade.php ENDPATH**/ ?>