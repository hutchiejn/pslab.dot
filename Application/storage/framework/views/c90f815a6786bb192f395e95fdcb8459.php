
<?php $__env->startSection('title', lang('features', 'pages')); ?>
<?php $__env->startSection('content'); ?>
    <?php echo ads_other_pages_top(); ?>

    <div class="section-header mb-5">
        <h1 class="mb-3"><?php echo e(lang('Features', 'pages')); ?></h1>
        <p class="fw-light text-muted col-lg-7 mb-0">
            <?php echo e(lang('Features description', 'pages')); ?>

        </p>
    </div>
    <div class="section-body">
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 justify-content-center g-4">
            <?php $__currentLoopData = $features; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $feature): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="col">
                    <div class="feature h-100">
                        <div class="card-v align-items-center text-center h-100">
                            <div class="card-v-icon">
                                <img src="<?php echo e(asset($feature->image)); ?>" alt="<?php echo e($feature->title); ?>" />
                            </div>
                            <h5 class="card-v-title"><?php echo e($feature->title); ?></h5>
                            <p class="card-v-text"><?php echo e($feature->content); ?></p>
                        </div>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </div>
    <?php echo ads_other_pages_bottom(); ?>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\features.blade.php ENDPATH**/ ?>