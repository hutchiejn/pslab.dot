<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>" class="psl-modal-stable psl-public-modal-theme">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <meta name="description" content="Connect your exchange, create an automation bot, run TradingView webhook signals, and privately share automations with other <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> users.">
    <meta name="keywords" content="automated trading, TradingView webhooks, trading bots, copy trading, exchange automation">
    <meta name="author" content="<?php echo e($settings->general->site_name ?? 'Tradeless'); ?>">
    <meta name="google-site-verification" content="erF7wF3FDNm2Rra4V0OhZODMZ9eeNT49fodpsl3x3mw" />
    
    <!-- Open Graph meta tags -->
    <meta property="og:title" content="<?php echo e($settings->general->site_name ?? 'Tradeless'); ?> - Automated Trading, Simplified">
    <meta property="og:description" content="Turn TradingView alerts into automated exchange orders and privately share your trading automations.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo e(url()->current()); ?>">
    <?php if(isset($settings->media->og_image)): ?>
    <meta property="og:image" content="<?php echo e(asset($settings->media->og_image)); ?>">
    <?php endif; ?>
    
    <!-- Twitter Card meta tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo e($settings->general->site_name ?? 'Tradeless'); ?> - Automated Trading, Simplified">
    <meta name="twitter:description" content="Turn TradingView alerts into automated exchange orders and privately share your trading automations.">
    
    <title><?php echo e($settings->general->site_name ?? 'Tradeless'); ?> - Automated Trading, Simplified</title>
    
    <!-- Preconnect to external domains -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://cdnjs.cloudflare.com">
    
    <!-- DNS Prefetch -->
    <link rel="dns-prefetch" href="https://fonts.googleapis.com">
    <link rel="dns-prefetch" href="https://cdnjs.cloudflare.com">
    
    <!-- Favicon -->
    <?php if(isset($settings->media->favicon)): ?>
    <link rel="icon" href="<?php echo e(asset($settings->media->favicon)); ?>">
    <?php endif; ?>

    <script>
        (function() {
            var storageKey = 'pscriptlab.theme';
            var stored = null;
            var theme = null;

            try {
                stored = window.localStorage ? window.localStorage.getItem(storageKey) : null;
            } catch (error) {
                stored = null;
            }

            if (stored === 'dark' || stored === 'light') {
                theme = stored;
            } else {
                var cookieMatch = document.cookie.match(/(?:^|;\s*)Theme=(dark|light)(?:;|$)/);
                theme = cookieMatch
                    ? cookieMatch[1]
                    : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            }

            document.documentElement.dataset.theme = theme;
            document.documentElement.classList.toggle('dark', theme === 'dark');
            document.documentElement.classList.toggle('light', theme === 'light');
        })();
    </script>
    
    <!-- Bootstrap 5 (required for layout) -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome (required for icons) -->
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/fontawesome/fontawesome.min.css')); ?>">

    <!-- Toast notifications -->
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/vironeer/toastr/css/vironeer-toastr.min.css')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/extra/css/toasts.css')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/css/toasts.css'))); ?>">
    
    <!-- Global CSS Bundle: Bootstrap, FontAwesome, Toastr, AOS, Colors, Extra, Custom -->
    <?php echo app('Illuminate\Foundation\Vite')('resources/css/app.css'); ?>
    
    <!-- Main app styles (required for navbar) -->
    <?php echo app('Illuminate\Foundation\Vite')('resources/css/main.css'); ?>

    <!-- Homepage layout; colors continue to come from the configured site theme -->
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/home.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/home.css'))); ?>">
    
    <!-- Structured Data - WebSite -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "WebSite",
        "name": "<?php echo e($settings->general->site_name ?? 'Tradeless'); ?>",
        "url": "<?php echo e(url('/')); ?>"<?php if($marketplaceAvailable): ?>,
        "potentialAction": {
            "@type": "SearchAction",
            "target": "<?php echo e(route('public-bots.index')); ?>?search=<?php echo e(rawurlencode('{search_term_string}')); ?>",
            "query-input": "required name=search_term_string"
        }<?php endif; ?>
    }
    </script>
    
    <!-- Structured Data - Organization -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "Organization",
        "name": "<?php echo e($settings->general->site_name ?? 'Tradeless'); ?>",
        "url": "<?php echo e(url('/')); ?>"
    }
    </script>
<?php echo $__env->make('global.apple-touch-icon', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</head>
<body class="psl-landing psl-automation-home">
    <!-- Skip to main content link for accessibility -->
    <a href="#main-content" class="ldp-skip-link">Skip to main content</a>
    
    <!-- Old Navbar -->
    <?php echo $__env->make('includes.navbar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    

    <!-- Background grid -->
    <div class="ldp-bg-grid" aria-hidden="true"></div>
    
    <!-- Floating blobs -->
    <div class="ldp-blob ldp-blob-1" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-2" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-3" aria-hidden="true"></div>
    
    <!-- Main content -->
    <main id="main-content">
        <?php echo $__env->make('landing.partials.automation-home', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    </main>
    
    <!-- Footer -->
    <?php echo $__env->make('landing.partials.footer', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    
    <!-- Mobile Sticky CTA -->
    <?php echo $__env->make('landing.partials.mobile-cta', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    

    <!-- Subscription Required Modal -->
    <?php echo $__env->make('landing.components.subscription-modal', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Global scripts (jQuery, toastr, etc.) -->
    <?php echo $__env->make('global.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    
    <!-- Configuration (required for app.js) -->
    <?php echo $__env->make('configurations.config', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <?php echo $__env->make('configurations.widgets', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    
    <!-- Main app scripts (required for navbar) -->
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/main.js'); ?>
    

    
    
</body>
</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\index.blade.php ENDPATH**/ ?>