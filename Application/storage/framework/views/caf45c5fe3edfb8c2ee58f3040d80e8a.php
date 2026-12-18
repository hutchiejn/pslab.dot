
<?php $__env->startSection('title', admin_lang('Taxes')); ?>
<?php $__env->startSection('section', admin_lang('Settings')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('link', route('admin.settings.taxes.create')); ?>
<?php $__env->startSection('content'); ?>
    <?php if(count($taxes) > 0): ?>
        <div class="card custom-card">
            <ul class="custom-list-group list-group list-group-flush">
                <?php $__currentLoopData = $taxes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tax): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div class="details">
                            <h5 class="m-0 d-inline">
                                <?php echo e(!$tax->country_id ? admin_lang('All countries') : $tax->country->name); ?>

                            </h5>
                            <i class="fas fa-chevron-right me-1 ms-1"></i>
                            <span class="text-muted">(<?php echo e($tax->percentage); ?>%)</span>
                        </div>
                        <div class="buttons">
                            <a href="<?php echo e(route('admin.settings.taxes.edit', $tax->id)); ?>" class="btn btn-dark btn-sm me-2"><i
                                    class="fa fa-edit"></i></a>
                            <form class="d-inline" action="<?php echo e(route('admin.settings.taxes.destroy', $tax->id)); ?>"
                                method="POST">
                                <?php echo method_field('DELETE'); ?>
                                <?php echo csrf_field(); ?>
                                <button class="vironeer-able-to-delete btn btn-danger btn-sm"><i
                                        class="far fa-trash-alt"></i></button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </ul>
        </div>
        <?php echo e($taxes->links()); ?>

    <?php else: ?>
        <div class="card">
            <div class="card-body">
                <?php echo $__env->make('admin.includes.empty', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            </div>
        </div>
    <?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\settings\taxes\index.blade.php ENDPATH**/ ?>