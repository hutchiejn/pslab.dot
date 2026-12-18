<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <?php echo $__env->make('global.theme-init', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <meta name="description" content="Learn about the refund policy for <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> subscriptions and purchases.">
    
    <title>Refund Policy</title>
    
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
                    <h1 class="legal-page-title mb-3">Refund Policy</h1>
                    <p class="legal-page-subtitle">Understanding our no-refund policy for digital products</p>
                    <p class="legal-last-updated">
                        <i class="fa-regular fa-calendar me-2"></i>
                        Last Updated: January 17, 2026
                    </p>
                </div>

                <!-- Introduction -->
                <div class="legal-intro-section mb-5">
                    <p class="legal-intro-text">
                        Thank you for purchasing from <?php echo e($settings->general->site_name ?? 'Tradeless'); ?>. Please read our refund policy carefully before making a purchase, as it outlines our approach to refunds for our digital products.
                    </p>
                </div>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">1</span>
                        No Refund Policy
                    </h2>
                    <p class="legal-section-text">
                        Due to the digital nature of our products and the potential for abuse, we do not offer refunds on any purchases made through <?php echo e($settings->general->site_name ?? 'Tradeless'); ?>. Once a purchase is completed, it is final and non-refundable.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">2</span>
                        Rationale for Our Policy
                    </h2>
                    <p class="legal-section-text">Our no-refund policy exists for the following reasons:</p>
                    <ul class="legal-list">
                        <li><strong>Digital Product Nature:</strong> Our products are digital goods that can be downloaded or accessed immediately after purchase. Once delivered, they cannot be "returned" in the traditional sense.</li>
                        <li><strong>Intellectual Property Protection:</strong> Our indicators and tools represent significant intellectual property that could be copied or misused if a refund system were abused.</li>
                        <li><strong>Prevention of Abuse:</strong> Unfortunately, the digital product industry experiences high rates of fraud where customers purchase products, copy them, and then request refunds.</li>
                    </ul>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">3</span>
                        Pre-Purchase Considerations
                    </h2>
                    <p class="legal-section-text">To ensure you make an informed purchase decision, we recommend:</p>
                    <ul class="legal-list">
                        <li>Thoroughly reviewing all product descriptions, features, and requirements before purchasing</li>
                        <li>Watching any available demo videos or tutorials</li>
                        <li>Contacting our support team with any questions about functionality or compatibility</li>
                        <li>Understanding that trading indicators are tools to assist your trading decisions, not guaranteed profit systems</li>
                    </ul>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">4</span>
                        Technical Support
                    </h2>
                    <p class="legal-section-text">
                        While we do not offer refunds, we are committed to providing excellent technical support for our products. If you experience technical issues with any of our indicators or tools, please contact our support team, and we will work diligently to resolve the issue.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">5</span>
                        Exceptional Circumstances
                    </h2>
                    <p class="legal-section-text">
                        In rare cases where a product is demonstrably non-functional and cannot be fixed through technical support, we may, at our sole discretion, offer an alternative solution such as a product exchange or account credit. These situations are evaluated on a case-by-case basis.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">6</span>
                        Agreement
                    </h2>
                    <p class="legal-section-text">
                        By making a purchase on <?php echo e($settings->general->site_name ?? 'Tradeless'); ?>, you acknowledge that you have read, understood, and agree to this Refund Policy.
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
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\pages\refund.blade.php ENDPATH**/ ?>