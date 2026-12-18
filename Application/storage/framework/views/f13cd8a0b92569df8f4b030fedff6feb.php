<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <?php echo $__env->make('global.theme-init', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <meta name="description" content="Learn how <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> collects, uses, and protects your personal information.">
    
    <title>Privacy Policy</title>
    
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
                    <h1 class="legal-page-title mb-3">Privacy Policy</h1>
                    <p class="legal-page-subtitle">How we collect, use, and protect your personal information</p>
                    <p class="legal-last-updated">
                        <i class="fa-regular fa-calendar me-2"></i>
                        Last Updated: November 30, 2026
                    </p>
                </div>

                <!-- Introduction -->
                <div class="legal-intro-section mb-5">
                    <p class="legal-intro-text">
                        At <?php echo e($settings->general->site_name ?? 'Tradeless'); ?>, we respect your privacy and are committed to protecting your personal data. This Privacy Policy explains how we collect, use, and safeguard your information when you visit our website or purchase our products.
                    </p>
                </div>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">1</span>
                        Information We Collect
                    </h2>
                    <p class="legal-section-text">We collect the following types of information:</p>
                    <ul class="legal-list">
                        <li><strong>Personal Information:</strong> Email address, name, TradingView username, and payment information when you register or make a purchase.</li>
                        <li><strong>Usage Data:</strong> Information about how you interact with our website, including pages visited and actions taken.</li>
                        <li><strong>Technical Data:</strong> IP address, browser type and version, device information, and other technology identifiers.</li>
                        <li><strong>Bot Terms Acceptance:</strong> When you create or copy a bot, we record the account, bot, acceptance time, accepted document revision, and IP address when available.</li>
                    </ul>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">2</span>
                        How We Use Your Information
                    </h2>
                    <p class="legal-section-text">We use your information for the following purposes:</p>
                    <ul class="legal-list">
                        <li>To provide and maintain our services</li>
                        <li>To process and fulfill your orders</li>
                        <li>To communicate with you about your account or purchases</li>
                        <li>To send you updates about our products and services</li>
                        <li>To improve our website and user experience</li>
                        <li>To protect against fraud and unauthorized access</li>
                        <li>To document bot terms acceptance and help resolve related disputes</li>
                    </ul>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">3</span>
                        Data Security
                    </h2>
                    <p class="legal-section-text">
                        We implement appropriate security measures to protect your personal information from unauthorized access, alteration, disclosure, or destruction. However, no method of transmission over the Internet or electronic storage is 100% secure.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">4</span>
                        Data Retention
                    </h2>
                    <p class="legal-section-text">
                        We will retain your personal information only for as long as necessary to fulfill the purposes outlined in this Privacy Policy, unless a longer retention period is required or permitted by law.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">5</span>
                        Third-Party Services
                    </h2>
                    <p class="legal-section-text">
                        We may use third-party services to help us operate our website or administer activities on our behalf. These third parties have access to your personal information only to perform specific tasks on our behalf and are obligated not to disclose or use it for any other purpose.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">6</span>
                        Your Rights
                    </h2>
                    <p class="legal-section-text">Depending on your location, you may have certain rights regarding your personal information, including:</p>
                    <ul class="legal-list">
                        <li>The right to access your personal information</li>
                        <li>The right to correct inaccurate or incomplete information</li>
                        <li>The right to request deletion of your personal information</li>
                        <li>The right to restrict or object to processing of your personal information</li>
                        <li>The right to data portability</li>
                    </ul>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">7</span>
                        Cookies
                    </h2>
                    <p class="legal-section-text">
                        We use cookies and similar tracking technologies to track activity on our website and store certain information. You can instruct your browser to refuse all cookies or to indicate when a cookie is being sent.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">8</span>
                        Changes to This Privacy Policy
                    </h2>
                    <p class="legal-section-text">
                        We may update our Privacy Policy from time to time. We will notify you of any changes by posting the new Privacy Policy on this page and updating the "Last Updated" date.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">9</span>
                        Agreement
                    </h2>
                    <p class="legal-section-text">
                        By using our services, you acknowledge that you have read and understood this Privacy Policy.
                    </p>
                </section>

                <section class="legal-section">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">10</span>
                        Contact Us
                    </h2>
                    <p class="legal-section-text">
                        If you have any questions about this Privacy Policy or how we handle your personal information, please <a href="<?php echo e(route('contact')); ?>" class="legal-link">contact us</a>.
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
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\pages\privacy.blade.php ENDPATH**/ ?>