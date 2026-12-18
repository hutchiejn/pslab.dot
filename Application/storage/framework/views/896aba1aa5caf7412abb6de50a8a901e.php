<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <?php echo $__env->make('global.theme-init', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <meta name="description" content="Important disclaimer and risk disclosure for using <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> trading strategies and tools.">
    
    <title>Disclaimer</title>
    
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
<body class="legal-page">
    <a href="#main-content" class="ldp-skip-link">Skip to main content</a>
    
    <?php echo $__env->make('includes.navbar', ['navbarScrolling' => true], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    
    <div class="ldp-bg-grid" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-1" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-2" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-3" aria-hidden="true"></div>
    
    <main id="main-content" class="container py-5">
        <article class="row justify-content-center">
            <div class="col-lg-9 col-xl-8">
                <!-- Page Header -->
                <div class="legal-page-header mb-5">
                    <h1 class="legal-page-title mb-3">Trading Disclaimer</h1>
                    <p class="legal-page-subtitle">Important information regarding trading risks and tool usage</p>
                    <p class="legal-last-updated">
                        <i class="fa-regular fa-calendar me-2"></i>
                        Last Updated: January 17, 2026
                    </p>
                </div>

                <!-- Introduction -->
                <div class="legal-intro-section mb-5">
                    <p class="legal-intro-text">
                        Please read this Trading Disclaimer carefully before using any <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> products or services. This disclaimer outlines important information regarding the risks associated with trading and the use of our indicators and tools.
                    </p>
                </div>

                <!-- Risk Warning Banner -->
                <div class="legal-warning-banner mb-5">
                    <div class="legal-warning-icon">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>
                    <div class="legal-warning-content">
                        <h3 class="legal-warning-title">Risk Warning</h3>
                        <p class="legal-warning-text">Trading in financial markets involves substantial risk of loss and is not suitable for all investors. The high degree of leverage that is often obtainable in financial trading can work against you as well as for you.</p>
                    </div>
                </div>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">1</span>
                        No Investment Advice
                    </h2>
                    <p class="legal-section-text">
                        <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> does not provide investment advice, financial advice, or trading recommendations. Our indicators, tools, and educational materials are for informational and educational purposes only. Any decisions you make regarding your trading or investments are solely your responsibility.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">2</span>
                        No Guarantees
                    </h2>
                    <p class="legal-section-text">Our products and services do not guarantee:</p>
                    <ul class="legal-list">
                        <li>Profitable trades or investment returns</li>
                        <li>Accuracy of signals or indicators</li>
                        <li>Suitability for any particular trading strategy</li>
                        <li>Freedom from errors or technical issues</li>
                    </ul>
                    <p class="legal-section-text mt-3">
                        Past performance of any trading system or methodology is not necessarily indicative of future results. No representation is being made that any account will or is likely to achieve profits or losses similar to those shown in any materials or demonstrations.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">3</span>
                        User Responsibility
                    </h2>
                    <p class="legal-section-text">As a user of our products, you acknowledge and agree that:</p>
                    <ul class="legal-list">
                        <li>You will use our tools as just one component of your overall trading decision process</li>
                        <li>You will conduct your own research and due diligence before making any trading decisions</li>
                        <li>You will develop and test your trading strategy thoroughly before risking real capital</li>
                        <li>You will use proper risk management techniques, including appropriate position sizing and stop-loss orders</li>
                        <li>You will never risk more than you can afford to lose</li>
                    </ul>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">4</span>
                        Technical Limitations
                    </h2>
                    <p class="legal-section-text">Our indicators and tools may be subject to technical limitations, including but not limited to:</p>
                    <ul class="legal-list">
                        <li>Delays in data processing or transmission</li>
                        <li>Calculation errors or anomalies</li>
                        <li>Compatibility issues with certain platforms or devices</li>
                        <li>Performance variations based on market conditions</li>
                    </ul>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">5</span>
                        External Factors
                    </h2>
                    <p class="legal-section-text">
                        Market conditions are influenced by numerous external factors beyond our control, including economic events, political developments, regulatory changes, and market sentiment. These factors can significantly impact trading outcomes regardless of the tools or indicators used.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">6</span>
                        Limitation of Liability
                    </h2>
                    <p class="legal-section-text">
                        To the maximum extent permitted by law, <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> and its owners, employees, affiliates, and partners shall not be liable for any direct, indirect, incidental, special, consequential, or exemplary damages resulting from your use of our products or services, including but not limited to trading losses, lost profits, or other financial damages.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">7</span>
                        Agreement
                    </h2>
                    <p class="legal-section-text">
                        By using our products and services, you acknowledge that you have read, understood, and agree to this Trading Disclaimer.
                    </p>
                </section>

                <!-- Return to Home Link -->
                <div class="text-center mt-5 pt-4">
                    <a href="<?php echo e(route('home')); ?>" class="legal-link">
                        <i class="fa-solid fa-arrow-left me-2"></i>
                        Return to Home
                    </a>
                </div>
            </div>
        </article>
    </main>

    <?php echo $__env->make('landing.partials.footer', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php echo $__env->make('configurations.config', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('configurations.meta-pixel', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('global.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/main.js'); ?>
    
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/legal.js'); ?>
</body>
</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\pages\disclaimer.blade.php ENDPATH**/ ?>