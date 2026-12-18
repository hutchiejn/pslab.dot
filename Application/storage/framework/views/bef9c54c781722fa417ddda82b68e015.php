<?php $__env->startSection('title', lang('Dashboard', 'dashboard')); ?>
<?php $__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/extra/css/dashboard-trading.css')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/css/dashboard-trading.css'))); ?>">
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
    <?php echo $__env->make('user.gallery.partials.activation-dashboard', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php if(!empty($affiliatePromotion)): ?>
        <?php echo $__env->make('user.gallery.partials.affiliate-promotion', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php endif; ?>

    <?php echo e($generatedImages->links()); ?>

    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'editImageModal','showCloseButton' => false,'bodyClass' => '']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'editImageModal','showCloseButton' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(false),'bodyClass' => '']); ?>
        <form action="#" method="POST">
            <?php echo csrf_field(); ?>
            <div class="mb-3 text-center">
                <img src="" width="256" height="256" class="rounded-3">
            </div>
            <div class="mb-3">
                <label class="form-label"><?php echo e(lang('visibility', 'home page')); ?></label>
                <select name="visibility" class="form-select form-select-md w-100" required>
                    <option value="1">
                        <?php echo e(lang('Public', 'home page')); ?></option>
                    <option value="0">
                        <?php echo e(lang('Private', 'home page')); ?></option>
                </select>
            </div>
            <div class="d-flex justify-content-between">
                <button type="submit"
                    class="btn btn-primary ldp-btn-gradient btn-md w-100 me-2" data-processing-submit data-processing-text="Processing..."><?php echo e(lang('Save changes', 'account')); ?></button>
                <button type="button" class="btn btn-secondary btn-md w-100 ms-2"
                    data-bs-dismiss="modal"><?php echo e(lang('Close')); ?></button>
            </div>
        </form>
     <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/jquery/jquery.lazy.min.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/libs/chartjs/chart.min.js')); ?>"></script>
        
        <?php echo app('Illuminate\Foundation\Vite')('resources/js/user.js'); ?>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>


<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\gallery\index.blade.php ENDPATH**/ ?>