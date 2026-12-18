
<?php $__env->startSection('title', lang('Contact Us', 'pages')); ?>

<?php $__env->startSection('content'); ?>
    <?php echo ads_other_pages_top(); ?>

    
    <div class="row justify-content-center">
        <div class="col-lg-9 col-xl-8">
            <!-- Page Header -->
            <div class="legal-page-header mb-5">
                <h1 class="legal-page-title mb-3"><?php echo e(lang('Contact Us', 'pages')); ?></h1>
                <p class="legal-page-subtitle">
                    <?php echo e(str_replace('Tradeless', $settings->general->site_name ?? 'Tradeless', lang('Have questions about our scripts, pricing, tools, or your account? Send us a message and the Tradeless team will get back to you as soon as possible.', 'pages'))); ?>

                </p>
            </div>

            <!-- Contact Form Section -->
            <section class="legal-section">
                <div class="contact-form-card">
                    <form action="<?php echo e(route('contact')); ?>" method="POST">
                        <?php echo csrf_field(); ?>
                        <div class="row row-cols-1 g-3 row-cols-md-2 gx-3 mb-3">
                            <div class="col">
                                <label class="form-label"><?php echo e(lang('Name', 'forms')); ?></label>
                                <input type="text" name="name" class="form-control form-control-md"
                                    value="<?php echo e(authUser()->name ?? old('name')); ?>" required />
                            </div>
                            <div class="col">
                                <label class="form-label"><?php echo e(lang('Email address', 'forms')); ?></label>
                                <input type="email" name="email" class="form-control form-control-md"
                                    value="<?php echo e(authUser()->email ?? old('email')); ?>" required />
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(lang('Subject', 'forms')); ?></label>
                            <input type="text" name="subject" class="form-control form-control-md"
                                value="<?php echo e(old('subject')); ?>" required />
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(lang('Message', 'forms')); ?></label>
                            <textarea type="text" name="message" class="form-control" rows="8" required><?php echo e(old('message')); ?></textarea>
                        </div>
                        <?php if (isset($component)) { $__componentOriginalff0a9fdc5428085522b49c68070c11d6 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalff0a9fdc5428085522b49c68070c11d6 = $attributes; } ?>
<?php $component = App\View\Components\Captcha::resolve([] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('captcha'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\App\View\Components\Captcha::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalff0a9fdc5428085522b49c68070c11d6)): ?>
<?php $attributes = $__attributesOriginalff0a9fdc5428085522b49c68070c11d6; ?>
<?php unset($__attributesOriginalff0a9fdc5428085522b49c68070c11d6); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalff0a9fdc5428085522b49c68070c11d6)): ?>
<?php $component = $__componentOriginalff0a9fdc5428085522b49c68070c11d6; ?>
<?php unset($__componentOriginalff0a9fdc5428085522b49c68070c11d6); ?>
<?php endif; ?>
                        <button class="btn btn-primary ldp-btn-gradient btn-md">
                            <i class="far fa-paper-plane me-2"></i><?php echo e(lang('Send', 'pages')); ?>

                        </button>
                    </form>
                </div>
            </section>

            <!-- Return to Home Link -->
            <div class="text-center mt-5 pt-4">
                <a href="<?php echo e(route('home')); ?>" class="legal-link">
                    <i class="fa-solid fa-arrow-left me-2"></i>
                    Return to Home
                </a>
            </div>
        </div>
    </div>
    
    <?php echo ads_other_pages_bottom(); ?>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\contact.blade.php ENDPATH**/ ?>