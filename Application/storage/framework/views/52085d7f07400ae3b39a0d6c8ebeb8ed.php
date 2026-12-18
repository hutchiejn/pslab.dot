
<?php $__env->startSection('section', admin_lang('Blog')); ?>
<?php $__env->startSection('title', $active . ' ' . admin_lang('Blog Categories')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('link', route('categories.create')); ?>
<?php $__env->startSection('language', true); ?>
<?php $__env->startSection('content'); ?>
    <div class="card">
        <table id="datatable" class="table w-100">
            <thead>
                <tr>
                    <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                    <th class="tb-w-2x"><?php echo e(admin_lang('Language')); ?></th>
                    <th class="tb-w-7x"><?php echo e(admin_lang('Name')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Views')); ?></th>
                    <th class="tb-w-7x"><?php echo e(admin_lang('Published date')); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $category): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr class="item">
                        <td><?php echo e($category->id); ?></td>
                        <td><a href="<?php echo e(route('admin.settings.languages.translates', $category->lang)); ?>"><i
                                    class="fas fa-language me-2"></i><?php echo e($category->language->name); ?></a>
                        </td>
                        <td><?php echo e($category->name); ?></td>
                        <td><span class="badge bg-dark"><?php echo e($category->views); ?></span></td>
                        <td><?php echo e(dateFormat($category->created_at)); ?></td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <li>
                                        <a class="dropdown-item" href="<?php echo e(route('blog.category', $category->slug)); ?>"
                                            target="_blank"><i class="fa fa-eye me-2"></i><?php echo e(admin_lang('View')); ?></a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="<?php echo e(route('categories.edit', $category->id)); ?>"><i
                                                class="fa fa-edit me-2"></i><?php echo e(admin_lang('Edit')); ?></a>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="<?php echo e(route('categories.destroy', $category->id)); ?>" method="POST">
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

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\blog\categories\index.blade.php ENDPATH**/ ?>