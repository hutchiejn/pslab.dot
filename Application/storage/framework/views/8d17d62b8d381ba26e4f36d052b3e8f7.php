<div class="affiliate-demo affiliate-ui" aria-label="Illustrative Affiliate Center preview">
    <div class="affiliate-demo__header"><strong><span class="affiliate-demo__brand-icon" aria-hidden="true"><i class="fa-solid fa-link"></i></span>Affiliate Center</strong><span class="affiliate-demo__label">Demo data</span></div>
    <span class="affiliate-kicker"><?php echo e(auth()->check() ? 'Your referral link' : 'Example referral link'); ?></span>
    <div class="affiliate-demo__link"><code id="<?php echo e($previewId); ?>"><?php echo e($referralUrl); ?></code><button type="button" data-copy-target="<?php echo e($previewId); ?>" aria-label="<?php echo e(auth()->check() ? 'Copy your referral link' : 'Copy example referral link'); ?>">Copy Link</button></div>
    <div class="affiliate-demo__stats">
        <div><span>Referred Users</span><strong>24</strong></div>
        <div><span>Pending Commission</span><strong><?php echo e(priceCode(48)); ?></strong></div>
        <div><span>Paid Commission</span><strong><?php echo e(priceCode(96)); ?></strong></div>
        <div><span>Total Earned</span><strong><?php echo e(priceCode(176)); ?></strong></div>
        <div><span>Available for Payout</span><strong><?php echo e(priceCode(32)); ?></strong></div>
    </div>
    <div class="affiliate-demo__activity"><p><span>Referral activity · illustrative</span><span>Last 6 months</span></p><div class="affiliate-demo__chart" role="img" aria-label="Example referral activity chart, not actual account performance"><?php $__currentLoopData = [25,42,35,65,53,86]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $bar): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><span style="--bar:<?php echo e($bar); ?>%"></span><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></div></div>
    <p class="affiliate-demo__note">Statistics are illustrative, not actual earnings or expected results. <?php echo e(auth()->check() ? 'Your referral link is real and ready to share.' : 'Example link does not attribute referrals.'); ?></p>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\partials\affiliate-dashboard-preview.blade.php ENDPATH**/ ?>