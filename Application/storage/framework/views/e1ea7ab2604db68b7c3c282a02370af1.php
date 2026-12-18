<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <?php echo $__env->make('global.theme-init', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <meta name="description" content="Learn about <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> trading automation, exchange connections, TradingView alerts, and private copy trading.">

    <title>Frequently Asked Questions</title>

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
                <div class="legal-page-header mb-5">
                    <h1 class="legal-page-title mb-3">Frequently Asked Questions</h1>
                    <p class="legal-page-subtitle">
                        Browse the same FAQ content featured on our homepage, covering trading automation,
                        exchange connections, TradingView alerts, and private copy trading.
                    </p>
                </div>

                <div class="legal-intro-section mb-5">
                    <p class="legal-intro-text">
                        These answers explain how <?php echo e($settings->general->site_name ?? 'Tradeless'); ?> connects your signals to your exchange,
                        how copying works, and how your exchange credentials stay private.
                    </p>
                </div>

                <section class="legal-section" id="faq-overview">
                    <h2 class="legal-section-title">
                        <span class="legal-section-number">1</span>
                        Common Questions
                    </h2>

                    <?php if(!empty($faqs)): ?>
                        <div class="accordion ldp-accordion mt-4" id="faqAccordionPage">
                            <?php $__currentLoopData = $faqs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $faq): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <div class="accordion-item ldp-accordion-item mb-3">
                                    <h3 class="accordion-header" id="faqPageHeading<?php echo e($index); ?>">
                                        <button
                                            class="accordion-button ldp-accordion-button <?php echo e($index !== 0 ? 'collapsed' : ''); ?>"
                                            type="button"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#faqPageCollapse<?php echo e($index); ?>"
                                            aria-expanded="<?php echo e($index === 0 ? 'true' : 'false'); ?>"
                                            aria-controls="faqPageCollapse<?php echo e($index); ?>">
                                            <?php echo e($faq['question']); ?>

                                        </button>
                                    </h3>
                                    <div
                                        id="faqPageCollapse<?php echo e($index); ?>"
                                        class="accordion-collapse collapse <?php echo e($index === 0 ? 'show' : ''); ?>"
                                        aria-labelledby="faqPageHeading<?php echo e($index); ?>"
                                        data-bs-parent="#faqAccordionPage">
                                        <div class="accordion-body ldp-accordion-body">
                                            <?php echo e($faq['answer']); ?>

                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    <?php else: ?>
                        <p class="legal-section-text mb-0">
                            No FAQs are available right now. Please check back shortly.
                        </p>
                    <?php endif; ?>
                </section>

                <div class="text-center mt-5 pt-4">
                    <a href="<?php echo e(route('home')); ?>" class="legal-link">
                        <i class="fa-solid fa-arrow-left me-2"></i>
                        Return to Home
                    </a>
                </div>
            </div>
        </article>
    </main>

    <?php if(!empty($faqs)): ?>
        <script type="application/ld+json">
            {
                "@context": "https://schema.org",
                "@type": "FAQPage",
                "mainEntity": [
                    <?php $__currentLoopData = $faqs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $faq): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    {
                        "@type": "Question",
                        "name": <?php echo e(json_encode($faq['question'])); ?>,
                        "acceptedAnswer": {
                            "@type": "Answer",
                            "text": <?php echo e(json_encode($faq['answer'])); ?>

                        }
                    }<?php echo e($index < count($faqs) - 1 ? ',' : ''); ?>

                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                ]
            }
        </script>
    <?php endif; ?>

    <?php echo $__env->make('landing.partials.footer', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php echo $__env->make('configurations.config', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('configurations.meta-pixel', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('global.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/main.js'); ?>
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/legal.js'); ?>
</body>
</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\pages\faq.blade.php ENDPATH**/ ?>