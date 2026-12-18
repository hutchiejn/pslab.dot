<?php $__env->startPush('modals'); ?>
    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'affiliatePromotionModal','theme' => 'dark','backdrop' => 'true','keyboard' => true,'headerBg' => false,'bodyClass' => '']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'affiliatePromotionModal','theme' => 'dark','backdrop' => 'true','keyboard' => true,'headerBg' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(false),'bodyClass' => '']); ?>
         <?php $__env->slot('header', null, []); ?> 
            <span class="affiliate-promo-kicker">TRADELESS AFFILIATE PROGRAM</span>
         <?php $__env->endSlot(); ?>
        <div class="affiliate-promo-icon" aria-hidden="true"><i class="fas fa-link"></i></div>
        <h2 id="affiliatePromotionModalLabel">Share Tradeless.<br><span>Earn <?php echo e($affiliatePromotion['percentage']); ?>% commission.</span></h2>
        <p class="affiliate-promo-intro">Turn your network into new opportunities. Invite others with your personal referral link and earn on eligible subscription payments.</p>
        <div class="affiliate-promo-link">
            <label for="dashboardReferralUrl">Your personal referral link</label>
            <input id="dashboardReferralUrl" class="form-control" type="text" value="<?php echo e($affiliatePromotion['referral_url']); ?>" readonly>
        </div>
        <p class="affiliate-promo-details">Your Affiliate Center has referral tracking, commission details, and ready-to-share marketing materials.</p>
        <div class="affiliate-promo-actions">
            <a href="<?php echo e(route('user.settings.affiliate')); ?>" class="btn btn-primary">Open Affiliate Center <i class="fas fa-arrow-right ms-2" aria-hidden="true"></i></a>
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Maybe later</button>
        </div>
        <p class="affiliate-promo-fineprint">Commission eligibility and program terms apply. Earnings are not guaranteed. <a href="<?php echo e(route('affiliates.terms')); ?>">View program terms</a></p>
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
<?php $__env->stopPush(); ?>
<?php $__env->startPush('scripts'); ?>
    <script>
        (function () {
            function initAffiliatePromotion() {
                const element = document.getElementById('affiliatePromotionModal');
                if (!element || !window.bootstrap?.Modal) return;
                let opened = false;
                function showPromotion() {
                    if (opened || document.querySelector('.modal.show')) return;
                    opened = true;
                    document.removeEventListener('hidden.bs.modal', showPromotion);
                    window.bootstrap.Modal.getOrCreateInstance(element).show();
                }
                document.addEventListener('hidden.bs.modal', showPromotion);
                showPromotion();
            }
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initAffiliatePromotion, { once: true });
            else initAffiliatePromotion();
        })();
    </script>
<?php $__env->stopPush(); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\gallery\partials\affiliate-promotion.blade.php ENDPATH**/ ?>