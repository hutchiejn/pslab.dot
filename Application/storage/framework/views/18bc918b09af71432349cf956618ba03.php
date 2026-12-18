
<?php $__env->startSection('html_class', 'psl-automation-home psl-affiliates-page'); ?>
<?php $__env->startSection('title', 'Affiliate Program Terms'); ?>
<?php $__env->startSection('default_theme', 'light'); ?>
<?php $__env->startSection('canonical', route('affiliates.terms')); ?>
<?php $__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/home.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/home.css'))); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/affiliate-program.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/affiliate-program.css'))); ?>">
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
    <?php
        $siteName = data_get($settings ?? null, 'general.site_name', 'Tradeless');
        $rate = rtrim(rtrim(number_format($affiliateProgram['default_commission_percentage'], 2, '.', ''), '0'), '.');
        $recurring = $affiliateProgram['commission_duration_model'] === \App\Services\AffiliateSettingsService::COMMISSION_MODEL_RECURRING;
        $earningWindow = match ($affiliateProgram['commission_duration_model']) {
            \App\Services\AffiliateSettingsService::COMMISSION_MODEL_FIRST_WEEK => 'Qualifying payments within one week of the referred customer’s first paid transaction.',
            \App\Services\AffiliateSettingsService::COMMISSION_MODEL_FIRST_MONTH => 'The referred customer’s first qualifying paid transaction only.',
            \App\Services\AffiliateSettingsService::COMMISSION_MODEL_FIRST_THREE_MONTHS => 'Qualifying payments within three months of the referred customer’s first paid transaction.',
            \App\Services\AffiliateSettingsService::COMMISSION_MODEL_FIRST_YEAR => 'Qualifying payments within one year of the referred customer’s first paid transaction.',
            default => 'Qualifying subscription payments for as long as your referred customer keeps making them. There is no fixed earning window.',
        };
        $registrationEnabled = (bool) data_get($settings ?? null, 'actions.registration_status', false);
        $joinUrl = auth()->check() ? route('user.settings.affiliate') : ($registrationEnabled ? route('register') : route('login'));
        $joinLabel = auth()->check() ? 'Go to Affiliate Center' : ($registrationEnabled ? 'Become an Affiliate' : 'Sign In to Get Started');
        $methodNames = collect($payoutMethodLabels)->only($affiliateProgram['allowed_payout_methods'])->values();
    ?>
    <main id="main-content" class="tl-home" data-affiliate-landing>
        <header class="legal-page-header"><span class="af-program-label"><?php echo e($siteName); ?> Affiliate Program</span><h1 class="legal-page-title">Affiliate Program Terms & Conditions</h1><p class="legal-page-subtitle">The current commission, attribution, payout and responsible-promotion conditions.</p></header>
        <section class="tl-section af-terms-summary"><h2>Current program settings</h2><p><?php echo e($rate); ?>% public default commission. <?php echo e($earningWindow); ?> Individual assigned rates may differ.</p><p>Referral cookie: <?php echo e($affiliateProgram['referral_cookie_duration_days']); ?> days. Minimum payout request: <?php echo e(priceCode($affiliateProgram['minimum_payout_request_amount'])); ?>. Requests are manually reviewed; there is no fixed automatic payout date.</p></section>
        <?php echo $__env->make('landing.partials.affiliate-conditions', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        <p class="tl-disclaimer">Trading involves risk. Commission eligibility is separate from trading performance. These program conditions apply alongside the <a href="<?php echo e(route('terms')); ?>">Terms of Service</a> and <a href="<?php echo e(route('privacy')); ?>">Privacy Policy</a>.</p>
        <a class="tl-button ldp-btn-outline" href="<?php echo e(route('affiliates')); ?>">Back to Affiliate Program</a>
    </main>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\pages\affiliate-terms.blade.php ENDPATH**/ ?>