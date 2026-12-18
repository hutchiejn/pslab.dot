
<?php
    $variant = $variant ?? 'light'; // Default to light variant
    $sectionClass = $variant === 'dark' ? 'how-it-works-dark-section' : 'how-it-works-section';
    $cardClass = $variant === 'dark' ? 'how-it-works-dark-card' : 'how-it-works-card';
    $badgeClass = $variant === 'dark' ? 'dark-step-number-badge' : 'step-number-badge';
    $numberClass = $variant === 'dark' ? 'dark-step-number' : 'step-number';
    $iconClass = $variant === 'dark' ? 'dark-step-icon' : 'step-icon';
    $iconWrapperClass = $variant === 'dark' ? 'dark-icon-circle' : 'icon-wrapper';
    $titleClass = $variant === 'dark' ? 'dark-step-title' : 'step-title';
    $descriptionClass = $variant === 'dark' ? 'dark-step-description' : 'step-description';
    $showHeader = $showHeader ?? ($variant === 'light'); // Show header only for light variant by default
?>

<div class="<?php echo e($sectionClass); ?>">
    <div class="container">
        <?php if($showHeader): ?>
        <div class="text-center mb-5">
            <h2 class="section-title mb-3"><?php echo e(lang('How it works')); ?></h2>
            <p class="section-subtitle text-muted">
                <?php echo e(lang('It was never so easy to get access to professional, backtested trading strategies:')); ?>

            </p>
        </div>
        <?php endif; ?>

        <div class="row g-4">
            
            <div class="col-12 col-md-4">
                <div class="<?php echo e($cardClass); ?> text-center">
                    <div class="<?php echo e($badgeClass); ?> mb-3">
                        <span class="<?php echo e($numberClass); ?>">01</span>
                    </div>
                    <div class="<?php echo e($iconClass); ?> mb-3">
                        <div class="<?php echo e($iconWrapperClass); ?>">
                            <i class="fa-solid fa-shopping-cart fa-2x"></i>
                        </div>
                    </div>
                    <h4 class="<?php echo e($titleClass); ?> mb-3"><?php echo e(lang('Test it 30 days risk free')); ?></h4>
                    <p class="<?php echo e($descriptionClass); ?>">
                        <?php echo e(lang('Subscribe to an indicator/strategy and test it risk-free with 30-day money-back guarantee (cancel anytime)')); ?>

                    </p>
                </div>
            </div>

            
            <div class="col-12 col-md-4">
                <div class="<?php echo e($cardClass); ?> text-center">
                    <div class="<?php echo e($badgeClass); ?> mb-3">
                        <span class="<?php echo e($numberClass); ?>">02</span>
                    </div>
                    <div class="<?php echo e($iconClass); ?> mb-3">
                        <div class="<?php echo e($iconWrapperClass); ?>">
                            <i class="fa-solid fa-chart-line fa-2x"></i>
                        </div>
                    </div>
                    <h4 class="<?php echo e($titleClass); ?> mb-3"><?php echo e(lang('Add it to your chart')); ?></h4>
                    <p class="<?php echo e($descriptionClass); ?>">
                        <?php echo e(lang('Go to TradingView')); ?> 
                        <a href="<?php echo e(tradingviewAffiliateUrl('https://www.tradingview.com')); ?>" target="_blank" rel="noopener" class="text-primary">(<?php echo e(lang('open an account')); ?>)</a> 
                        <?php echo e(lang('and add the strategy/indicator to your chart')); ?>

                    </p>
                </div>
            </div>

            
            <div class="col-12 col-md-4">
                <div class="<?php echo e($cardClass); ?> text-center">
                    <div class="<?php echo e($badgeClass); ?> mb-3">
                        <span class="<?php echo e($numberClass); ?>">03</span>
                    </div>
                    <div class="<?php echo e($iconClass); ?> mb-3">
                        <div class="<?php echo e($iconWrapperClass); ?>">
                            <i class="fa-solid fa-rocket fa-2x"></i>
                        </div>
                    </div>
                    <h4 class="<?php echo e($titleClass); ?> mb-3"><?php echo e(lang('Grow your account!')); ?></h4>
                    <p class="<?php echo e($descriptionClass); ?>">
                        <?php echo e(lang('Set up alerts and/or automate your strategy with our own strategy automation service.')); ?>

                    </p>
                </div>
            </div>
        </div>

        
        <div class="text-center mt-5">
            <a href="<?php echo e(route('pricing')); ?>" class="btn btn-primary ldp-btn-gradient btn-lg px-5">
                <i class="fa-solid fa-rocket me-2"></i>
                <?php echo e(lang('Get Started Now')); ?>

            </a>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\how-it-works-section.blade.php ENDPATH**/ ?>