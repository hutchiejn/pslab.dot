<section class="tl-feature-card af-estimator" aria-labelledby="affiliate-estimator-title" data-affiliate-estimator data-rate="<?php echo e($affiliateProgram['default_commission_percentage']); ?>" data-currency="<?php echo e(settings('currency')->code); ?>" data-currency-position="<?php echo e(settings('currency')->position); ?>" hidden>
    <h3 id="affiliate-estimator-title">Commission estimator</h3>
    <?php if($estimatorPlans->isNotEmpty()): ?>
        <div class="af-estimator-plan-fields">
            <div>
                <label for="referral-estimate-interval">Billing period</label>
                <select id="referral-estimate-interval">
                    <?php $__currentLoopData = $estimatorPlans->pluck('interval')->unique(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $interval): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($interval); ?>"><?php echo e($interval === \App\Models\Plan::INTERVAL_MONTHLY ? 'Monthly' : 'Yearly'); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div>
                <label for="referral-estimate-plan">Plan</label>
                <select id="referral-estimate-plan">
                    <?php $__currentLoopData = $estimatorPlans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($plan['id']); ?>" data-interval="<?php echo e($plan['interval']); ?>" data-tier="<?php echo e($plan['tier']); ?>" data-price="<?php echo e($plan['price']); ?>"><?php echo e($plan['name']); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    <option value="">Custom payment</option>
                </select>
            </div>
        </div>
    <?php endif; ?>

    <div class="af-estimator-heading af-estimator-payment">
        <label for="referral-estimate-amount">Payment amount (<?php echo e(settings('currency')->code); ?>)</label>
        <input id="referral-estimate-amount" type="number" min="0" max="100000" step="0.01" value="100" required aria-describedby="affiliate-estimate-help">
    </div>
    <div class="af-estimator-heading">
        <label for="referral-estimate-count">Qualifying payments</label>
        <output for="referral-estimate-count" data-estimate-count>50</output>
    </div>
    <div class="af-estimator-presets" role="group" aria-label="Quick payment counts">
        <?php $__currentLoopData = [5, 10, 25]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $paymentCount): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <button type="button" data-estimate-preset="<?php echo e($paymentCount); ?>" aria-label="<?php echo e($paymentCount); ?> payments" aria-pressed="false" aria-controls="referral-estimate-count"><?php echo e($paymentCount); ?></button>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>
    <input id="referral-estimate-count" type="range" min="5" max="250" step="5" value="50" aria-describedby="affiliate-estimate-help">

    <div class="af-estimator-result">
        <span>Estimated commission</span>
        <output for="referral-estimate-count referral-estimate-amount" aria-live="polite" data-estimate-result></output>
    </div>
    <p id="affiliate-estimate-help">This example uses the public default rate and assumes every payment you enter qualifies. Actual payouts depend on approved commissions.</p>
</section>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\partials\affiliate-estimator.blade.php ENDPATH**/ ?>