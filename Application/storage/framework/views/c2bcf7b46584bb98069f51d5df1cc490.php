
<?php $__env->startSection('title', lang('FAQs', 'pages')); ?>
<?php $__env->startSection('content'); ?>
    <?php echo ads_other_pages_top(); ?>

    <div class="section-header mb-5">
        <h1 class="mb-3"><?php echo e(lang('FAQs', 'pages')); ?></h1>
        <p class="fw-light text-muted col-lg-7 mb-0"><?php echo e(lang('faqs description', 'pages')); ?></p>
    </div>
    <div class="section-body">
        <div class="faqs aos-init aos-animate">
            <div class="accordion-custom">
                <div class="accordion" id="accordion">
                    <?php $__currentLoopData = $faqs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $faq): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="heading<?php echo e(hashid($faq->id)); ?>">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                    data-bs-target="#collapse<?php echo e(hashid($faq->id)); ?>" aria-expanded="false"
                                    aria-controls="flush-collapseOne">
                                    <?php echo e($faq->title); ?>

                                </button>
                            </h2>
                            <div id="collapse<?php echo e(hashid($faq->id)); ?>" class="accordion-collapse collapse"
                                aria-labelledby="heading<?php echo e(hashid($faq->id)); ?>" data-bs-parent="#accordion">
                                <div class="accordion-body">
                                    <div class="mb-0"><?php echo $faq->content; ?></div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
            <?php echo e($faqs->links()); ?>

        </div>
    </div>
    <?php echo ads_other_pages_bottom(); ?>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\faqs.blade.php ENDPATH**/ ?>