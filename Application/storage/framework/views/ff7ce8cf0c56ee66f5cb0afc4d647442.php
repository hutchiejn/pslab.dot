
<?php $__env->startSection('title', lang('Explore All Generated Images', 'images')); ?>
<?php $__env->startSection('content'); ?>
    <?php echo ads_home_page_top(); ?>

    <header class="header my-5">
        <div class="container">
            <h1 class="mb-5 text-center"><?php echo e(lang('Explore All Generated Images', 'images')); ?></h1>
            <div class="card-v">
                <form action="<?php echo e(route('images.index')); ?>" method="GET">
                    <div class="row g-3 align-items-center">
                        <div class="col-lg-9">
                            <input type="text" name="search" class="form-control form-control-lg"
                                placeholder="<?php echo e(lang('Type what you want search for...', 'images')); ?>"
                                value="<?php echo e(request('search') ?? ''); ?>" />
                        </div>
                        <div class="col">
                            <button class="btn btn-primary btn-lg w-100"><i class="fa fa-search"></i></button>
                        </div>
                        <div class="col">
                            <button type="button" class="btn btn-light btn-lg w-100"
                                onclick="window.location.href='<?php echo e(route('images.index')); ?>'"><i
                                    class="fa-solid fa-rotate"></i></button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </header>
    <?php echo ads_home_page_center(); ?>

    <?php if($generatedImages->count() > 0): ?>
        <div class="section pt-0">
            <div class="container">
                <div class="section-inner">
                    <div class="section-body">
                        <div class="row justify-content-center row-cols-1 row-cols-md-2 row-cols-lg-3 row-cols-xxl-4 g-3">
                            <?php $__currentLoopData = $generatedImages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $generatedImage): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <div class="col" data-aos="zoom-in" data-aos-duration="1000">
                                    <div class="ai-image">
                                        <img class="lazy" data-src="<?php echo e($generatedImage->getThumbnailLink()); ?>"
                                            alt="<?php echo e($generatedImage->prompt); ?>" />
                                        <div class="spinner-border"></div>
                                        <div class="ai-image-hover">
                                            <p class="mb-0"><?php echo e($generatedImage->prompt); ?></p>
                                            <div class="row g-2 alig-items-center">
                                                <div class="col">
                                                    <a href="<?php echo e(route('images.show', hashid($generatedImage->id))); ?>"
                                                        target="_blank"
                                                        class="btn btn-primary btn-md w-100"><?php echo e(lang('View Image')); ?></a>
                                                </div>
                                                <div class="col-auto">
                                                    <a href="<?php echo e(route('images.download', [hashid($generatedImage->id), $generatedImage->getMainImageName()])); ?>"
                                                        class="btn btn-light btn-md px-3"><i
                                                            class="fas fa-download"></i></a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>
                </div>
                <div class="mt-5">
                    <?php echo e($generatedImages->appends(request()->input())->links()); ?>

                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="section pt-0">
            <div class="container">
                <div class="card-v text-center">
                    <p class="text-muted mb-0"><?php echo e(lang('No Images Found', 'images')); ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <?php echo $__env->make('includes.faqs', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('includes.articles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo ads_home_page_bottom(); ?>

    <?php $__env->startPush('styles_libs'); ?>
        <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/aos/aos.min.css')); ?>">
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/aos/aos.min.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/libs/jquery/jquery.lazy.min.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/libs/clipboard/clipboard.min.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.front', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\images\index.blade.php ENDPATH**/ ?>