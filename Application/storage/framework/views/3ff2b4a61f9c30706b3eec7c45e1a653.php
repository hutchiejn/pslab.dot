

<?php $__env->startSection('title'); ?>
<?php echo $__env->yieldContent('page-title', 'Scripts'); ?>
<?php $__env->stopSection(); ?>

<?php $__env->startSection('content'); ?>
<div class="section py-5">
    <div class="container">
        <div class="row">
            <div class="col-12">
                <?php echo $__env->yieldContent('breadcrumbs'); ?>
            </div>
        </div>
        
        <div class="row g-4 mt-2">
            <!-- Main Content -->
            <div class="col-lg-8">
                <?php echo $__env->yieldContent('script-content'); ?>
            </div>
            
            <!-- Sidebar -->
            <div class="col-lg-4">
                <?php echo $__env->yieldContent('sidebar'); ?>
            </div>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.front', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\layout.blade.php ENDPATH**/ ?>