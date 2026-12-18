
<?php $__env->startSection('title', $page->title); ?>
<?php $__env->startSection('description', $page->short_description); ?>
<?php $__env->startSection('content'); ?>
    <?php echo ads_other_pages_top(); ?>

    <div class="section-header mb-5">
        <h1 class="mb-3"><?php echo e($page->title); ?></h1>
    </div>
    <div class="section-body">
        <div class="card-v page-content">
            <?php echo $page->content; ?>

        </div>
    </div>
    <?php echo ads_other_pages_bottom(); ?>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\page.blade.php ENDPATH**/ ?>