<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <?php echo $__env->make('global.theme-init', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <meta name="description" content="Connect TradingView alerts to your exchange accounts, automate bot execution, and privately share automations with other traders.">
    <meta name="keywords" content="about, trading automation, tradingview webhooks, exchange connections, private copy trading">
    
    <!-- Open Graph meta tags -->
    <meta property="og:title" content="About <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> - Trading Automation">
    <meta property="og:description" content="Connect TradingView alerts to your exchange accounts, automate bot execution, and privately share automations with other traders.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo e(url()->current()); ?>">
    
    <title>About <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> - Trading Automation</title>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://cdnjs.cloudflare.com">
    <link rel="dns-prefetch" href="https://fonts.googleapis.com">
    <link rel="dns-prefetch" href="https://cdnjs.cloudflare.com">
    
    <?php if(isset($settings->media->favicon)): ?>
    <link rel="icon" href="<?php echo e(asset($settings->media->favicon)); ?>">
    <?php endif; ?>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <?php echo $__env->make('global.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo app('Illuminate\Foundation\Vite')('resources/css/main.css'); ?>
<?php echo $__env->make('global.apple-touch-icon', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</head>
<body class="about-page">
    <a href="#main-content" class="ldp-skip-link">Skip to main content</a>
    
    <?php echo $__env->make('includes.navbar', ['navbarScrolling' => true], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    
    <div class="ldp-bg-grid" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-1" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-2" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-3" aria-hidden="true"></div>
    
    <main id="main-content">
        
        <section class="ldp-section pt-5 pb-3">
            <div class="container">
                <div class="ldp-glass p-4 p-md-5 mb-4 about-hero-card">
                    <div class="row align-items-center g-5">
                        <div class="col-lg-7 order-2 order-lg-1">
                            <h1 class="display-4 fw-bold mb-3 about-hero-title">
                                About <?php echo e($settings->general->site_name ?? 'Tradeless'); ?>

                            </h1>
                            <p class="lead mb-4 about-hero-lead">
                                We connect your TradingView alerts to your exchange accounts so you can automate execution, monitor your bots, and privately share automations. You choose the signals, position sizes, and risk rules. Each user trades through their own exchange credentials and capital.
                            </p>
                            <div class="d-flex flex-wrap gap-3">
                                <?php if($marketplaceAvailable): ?>
                                    <a href="<?php echo e(route('public-bots.index')); ?>" class="btn ldp-btn-gradient btn-lg px-4">
                                        Explore Marketplace <i class="fas fa-arrow-right ms-2"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if(Route::has('blog.index')): ?>
                                <a href="<?php echo e(route('blog.index')); ?>" class="btn ldp-btn-outline btn-lg px-4">
                                    Trading Resources <i class="fas fa-external-link-alt ms-2"></i>
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-lg-5 text-center">
                            <div class="position-relative about-logo-frame-wrap">
                                <div class="p-4 about-logo-frame">
                                    <img src="<?php echo e(asset($settings->media->dark_logo)); ?>"
                                         alt="<?php echo e($settings->general->site_name ?? 'Tradeless'); ?>"
                                         class="about-logo-image logo-dark">
                                    <img src="<?php echo e(asset($settings->media->light_logo)); ?>"
                                         alt="<?php echo e($settings->general->site_name ?? 'Tradeless'); ?>"
                                         class="about-logo-image logo-light d-none">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        
        <section class="ldp-section py-5">
            <div class="container">
                <div class="text-center mb-4">
                    <h2 class="ldp-section-title h2 mb-4">Our Core Values</h2>
                </div>
                
                <div class="ldp-glass p-4">
                    
                    <ul class="nav nav-tabs nav-tabs-purple justify-content-center mb-4" id="coreValuesTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="transparency-tab" data-bs-toggle="tab" data-bs-target="#transparency" type="button" role="tab" aria-controls="transparency" aria-selected="true">
                                Transparency
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="innovation-tab" data-bs-toggle="tab" data-bs-target="#innovation" type="button" role="tab" aria-controls="innovation" aria-selected="false">
                                Innovation
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="integrity-tab" data-bs-toggle="tab" data-bs-target="#integrity" type="button" role="tab" aria-controls="integrity" aria-selected="false">
                                Integrity
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="community-tab" data-bs-toggle="tab" data-bs-target="#community" type="button" role="tab" aria-controls="community" aria-selected="false">
                                Community
                            </button>
                        </li>
                    </ul>

                    
                    <div class="tab-content" id="coreValuesTabContent">
                        
                        <div class="tab-pane fade show active" id="transparency" role="tabpanel" aria-labelledby="transparency-tab">
                            <div class="text-center py-4">
                                <div class="mb-3">
                                    <i class="fas fa-eye text-purple about-value-icon"></i>
                                </div>
                                <h3 class="h4 fw-semibold mb-3">
                                    Radical Transparency
                                </h3>
                                <p class="ldp-section-sub mb-0 about-value-copy">
                                    Clear rules and visible activity help you understand what your automation is doing. Review webhook events, execution history, positions, and performance alongside the bot settings you control.
                                </p>
                            </div>
                        </div>

                        
                        <div class="tab-pane fade" id="innovation" role="tabpanel" aria-labelledby="innovation-tab">
                            <div class="text-center py-4">
                                <div class="mb-3">
                                    <i class="fas fa-lightbulb text-purple about-value-icon"></i>
                                </div>
                                <h3 class="h4 fw-semibold mb-3">
                                    Continuous Innovation
                                </h3>
                                <p class="ldp-section-sub mb-0 about-value-copy">
                                    Trading workflows evolve. We improve exchange connections, bot controls, copying, and analysis tools around practical needs, from configuring an alert to reviewing an execution.
                                </p>
                            </div>
                        </div>

                        
                        <div class="tab-pane fade" id="integrity" role="tabpanel" aria-labelledby="integrity-tab">
                            <div class="text-center py-4">
                                <div class="mb-3">
                                    <i class="fas fa-shield-alt text-purple about-value-icon"></i>
                                </div>
                                <h3 class="h4 fw-semibold mb-3">
                                    Unwavering Integrity
                                </h3>
                                <p class="ldp-section-sub mb-0 about-value-copy">
                                    Automation follows the signals and rules you configure. It does not remove trading risk or guarantee returns. Keep control of your exchange account, review your settings, and test your workflow before allowing live trading actions.
                                </p>
                            </div>
                        </div>

                        
                        <div class="tab-pane fade" id="community" role="tabpanel" aria-labelledby="community-tab">
                            <div class="text-center py-4">
                                <div class="mb-3">
                                    <i class="fas fa-users text-purple about-value-icon"></i>
                                </div>
                                <h3 class="h4 fw-semibold mb-3">
                                    Trader-Focused Community
                                </h3>
                                <p class="ldp-section-sub mb-0 about-value-copy">
                                    <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> is built for traders who value discipline, process, and continuous improvement. We listen to feedback, study real workflow problems, and create solutions that support both manual traders and automation-focused users. The community helps shape what we build next.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        
        <section class="ldp-section py-5">
            <div class="container">
                <div class="text-center mb-5">
                    <h2 class="ldp-section-title h2 mb-2">What Sets Us Apart</h2>
                </div>

                <div class="row g-4">
                    
                    <div class="col-md-6">
                        <div class="ldp-glass p-4 h-100">
                            <div class="text-center mb-3">
                                <div class="d-inline-flex align-items-center justify-content-center about-feature-icon-wrap">
                                    <i class="fas fa-clock text-purple about-feature-icon"></i>
                                </div>
                            </div>
                            <h3 class="h5 fw-semibold mb-3 text-center">24/7 Market Coverage</h3>
                            <p class="ldp-section-sub text-center mb-0">
                                Run configured bots across supported symbols and spot or futures markets, subject to your plan and exchange capabilities.
                            </p>
                        </div>
                    </div>

                    
                    <div class="col-md-6">
                        <div class="ldp-glass p-4 h-100">
                            <div class="text-center mb-3">
                                <div class="d-inline-flex align-items-center justify-content-center about-feature-icon-wrap">
                                    <i class="fas fa-award text-purple about-feature-icon"></i>
                                </div>
                            </div>
                            <h3 class="h5 fw-semibold mb-3 text-center">Professional Grade</h3>
                            <p class="ldp-section-sub text-center mb-0">
                                Configure position sizing, leverage, stop loss, take profit, and scheduled actions, then review executions and bot activity in one place.
                            </p>
                        </div>
                    </div>

                    
                    <div class="col-md-6">
                        <div class="ldp-glass p-4 h-100">
                            <div class="text-center mb-3">
                                <div class="d-inline-flex align-items-center justify-content-center about-feature-icon-wrap">
                                    <i class="fas fa-users text-purple about-feature-icon"></i>
                                </div>
                            </div>
                            <h3 class="h5 fw-semibold mb-3 text-center">Growing Community</h3>
                            <p class="ldp-section-sub text-center mb-0">
                                Share a bot privately with other <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> users. Each copier connects their own exchange account and chooses their own investment settings.
                            </p>
                        </div>
                    </div>

                    
                    <div class="col-md-6">
                        <div class="ldp-glass p-4 h-100">
                            <div class="text-center mb-3">
                                <div class="d-inline-flex align-items-center justify-content-center about-feature-icon-wrap">
                                    <i class="fas fa-headset text-purple about-feature-icon"></i>
                                </div>
                            </div>
                            <h3 class="h5 fw-semibold mb-3 text-center">Global Support</h3>
                            <p class="ldp-section-sub text-center mb-0">
                                Wherever you trade, our platform is built to be accessible and useful for traders working across different time zones and schedules.
                            </p>
                        </div>
                    </div>

                    
                    <div class="col-md-6">
                        <div class="ldp-glass p-4 h-100">
                            <div class="text-center mb-3">
                                <div class="d-inline-flex align-items-center justify-content-center about-feature-icon-wrap">
                                    <i class="fas fa-plug text-purple about-feature-icon"></i>
                                </div>
                            </div>
                            <h3 class="h5 fw-semibold mb-3 text-center">Seamless Integration</h3>
                            <p class="ldp-section-sub text-center mb-0">
                                Connect TradingView strategy or indicator alerts to your bot's secure webhook, then let the bot apply its execution and risk rules.
                            </p>
                        </div>
                    </div>

                    
                    <div class="col-md-6">
                        <div class="ldp-glass p-4 h-100">
                            <div class="text-center mb-3">
                                <div class="d-inline-flex align-items-center justify-content-center about-feature-icon-wrap">
                                    <i class="fas fa-book-open text-purple about-feature-icon"></i>
                                </div>
                            </div>
                            <h3 class="h5 fw-semibold mb-3 text-center">Trading Education</h3>
                            <p class="ldp-section-sub text-center mb-0">
                                We believe better tools work best when paired with better understanding. Our platform supports traders who want to improve not just their setup, but also their decision-making process.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        
        <section class="ldp-section py-5">
            <div class="container">
                <div class="ldp-glass p-5 ldp-cta-border text-center">
                    <h2 class="h3 fw-semibold mb-3">Ready to elevate your trading?</h2>
                    <p class="ldp-section-sub mb-4 about-cta-copy">
                        Choose a plan, connect your exchange, and configure a bot to run your TradingView alerts with the execution controls you choose.
                    </p>
                    <div class="d-flex flex-column flex-sm-row gap-3 justify-content-center">
                        <?php if($marketplaceAvailable): ?>
                            <a href="<?php echo e(route('public-bots.index')); ?>" class="btn ldp-btn-gradient btn-lg px-5">
                                View Marketplace <i class="fas fa-arrow-right ms-2"></i>
                            </a>
                        <?php endif; ?>
                        <a href="<?php echo e(route('pricing')); ?>" class="btn ldp-btn-outline btn-lg px-5">
                            See Pricing
                        </a>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <?php echo $__env->make('landing.partials.footer', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php echo $__env->make('configurations.config', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('configurations.meta-pixel', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('global.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/main.js'); ?>
</body>
</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\pages\about.blade.php ENDPATH**/ ?>