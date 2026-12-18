
<?php $__env->startSection('title', $active . ' ' . admin_lang('Features')); ?>
<?php $__env->startSection('link', route('admin.features.create')); ?>
<?php $__env->startSection('language', true); ?>
<?php $__env->startSection('content'); ?>
    <div class="card">
        <table id="datatable" class="table w-100">
            <thead>
                <tr>
                    <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Language')); ?></th>
                    <th class="tb-w-20x"><?php echo e(admin_lang('Details')); ?></th>
                    <th class="tb-w-7x"><?php echo e(admin_lang('Published date')); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $features; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $feature): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr class="item">
                        <td><?php echo e($feature->id); ?></td>
                        <td><a href="<?php echo e(route('admin.settings.languages.translates', $feature->lang)); ?>"><i
                                    class="fas fa-language me-2"></i><?php echo e($feature->language->name); ?></a>
                        </td>
                        <td>
                            <div class="vironeer-content-box">
                                <a class="vironeer-content-image" href="<?php echo e(route('admin.features.edit', $feature->id)); ?>">
                                    <img src="<?php echo e(asset($feature->image)); ?>">
                                </a>
                                <div>
                                    <a class="text-reset"
                                        href="<?php echo e(route('admin.features.edit', $feature->id)); ?>"><?php echo e(shortertext($feature->title, 40)); ?></a>
                                    <p class="text-muted mb-0"><?php echo e(shortertext($feature->content, 50)); ?></p>
                                </div>
                            </div>
                        </td>
                        <td><?php echo e(dateFormat($feature->created_at)); ?></td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <li>
                                        <a class="dropdown-item" href="<?php echo e(route('admin.features.edit', $feature->id)); ?>"><i
                                                class="fa fa-edit me-2"></i><?php echo e(admin_lang('Edit')); ?></a>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="<?php echo e(route('admin.features.destroy', $feature->id)); ?>" method="POST">
                                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                            <button class="vironeer-able-to-delete dropdown-item text-danger"><i
                                                    class="far fa-trash-alt me-2"></i><?php echo e(admin_lang('Delete')); ?></button>
                                        </form>
                                    </li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\others\features\index.blade.php ENDPATH**/ ?>