
<section id="faq" class="ldp-section py-5">
    <div class="container">
        
        <div class="text-center mb-5">
            <h2 class="ldp-section-title">Frequently Asked Questions</h2>
            <p class="ldp-section-sub">Everything you need to know about <?php echo e($settings->general->site_name ?? 'Tradeless'); ?></p>
        </div>
        
        
        <?php if(!empty($faqs) && count($faqs) > 0): ?>
            <div class="row justify-content-center">
                <div class="col-lg-10">
                    <div class="accordion ldp-accordion" id="faqAccordion">
                        <?php $__currentLoopData = $faqs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $faq): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="accordion-item ldp-accordion-item mb-3">
                                <h3 class="accordion-header" id="faqHeading<?php echo e($index); ?>">
                                    <button class="accordion-button ldp-accordion-button <?php echo e($index !== 0 ? 'collapsed' : ''); ?>" 
                                            type="button"
                                            data-bs-toggle="collapse" 
                                            data-bs-target="#faqCollapse<?php echo e($index); ?>"
                                            aria-expanded="<?php echo e($index === 0 ? 'true' : 'false'); ?>"
                                            aria-controls="faqCollapse<?php echo e($index); ?>">
                                        <?php echo e($faq['question']); ?>

                                    </button>
                                </h3>
                                <div id="faqCollapse<?php echo e($index); ?>" 
                                     class="accordion-collapse collapse <?php echo e($index === 0 ? 'show' : ''); ?>"
                                     aria-labelledby="faqHeading<?php echo e($index); ?>"
                                     data-bs-parent="#faqAccordion">
                                    <div class="accordion-body ldp-accordion-body">
                                        <?php echo e($faq['answer']); ?>

                                    </div>
                                </div>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="text-center ldp-muted">
                <p>No FAQs available at this time.</p>
            </div>
        <?php endif; ?>
    </div>
    
    
    <?php if(!empty($faqs) && count($faqs) > 0): ?>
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
</section>


<section class="ldp-section py-5">
    <div class="container">
        
        <div class="ldp-glass p-4 ldp-cta-border">
            <div class="row align-items-center g-3">
                <div class="<?php echo e($marketplaceAvailable ? 'col-lg-9' : 'col-lg-12'); ?>">
                    <h3 class="h5 fw-semibold mb-2">Build a system you can repeat.</h3>
                    <p class="ldp-section-sub mb-0">
                        Stop guessing. Use rule-based Pine Scripts for TradingView—designed for cleaner signals, consistent execution, and alert-ready workflows.
                    </p>
                </div>
                <?php if($marketplaceAvailable): ?>
                    <div class="col-lg-3 text-lg-end">
                        <a href="<?php echo e(route('public-bots.index')); ?>" class="btn ldp-btn-gradient ldp-btn-gradient btn-lg px-4">Browse Marketplace</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        
        <p class="ldp-tiny mt-3 mb-0 text-center ldp-disclaimer">
            Disclaimer: Educational only, not financial advice. Trading involves risk. Past performance is not indicative of future results.
        </p>
    </div>
</section>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\partials\faq.blade.php ENDPATH**/ ?>