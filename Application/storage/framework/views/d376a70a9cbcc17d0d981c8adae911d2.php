
<?php $__env->startSection('title', admin_lang('Editor Files')); ?>
<?php $__env->startSection('content'); ?>
    <div class="alert alert-warning">
        <i class="far fa-question-circle me-2"></i>
        <span>
            <?php echo e(admin_lang('Here you can manage the files that have been uploaded using the editor all over the website.')); ?></span>
    </div>
    <div class="card">
        <table id="datatable" class="table w-100">
            <thead>
                <tr>
                    <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                    <th class="tb-w-20x"><?php echo e(admin_lang('File')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Uploaded at')); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $files; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $file): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr class="item">
                        <td><?php echo e($file->id); ?></td>
                        <td>
                            <div class="vironeer-content-box">
                                <div class="vironeer-content-image">
                                    <img src="<?php echo e(asset($file->path)); ?>">
                                </div>
                                <div>
                                    <span class="text-reset"><?php echo e($file->path); ?></span>
                                    <p class="mb-0">
                                        <a class="text-muted" href="<?php echo e(asset($file->path)); ?>"
                                            target="_blank"><?php echo e(asset($file->path)); ?></a>
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td><?php echo e(dateFormat($file->created_at)); ?></td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <li>
                                        <form action="<?php echo e(route('admin.system.editor-files.destroy', $file->id)); ?>"
                                            method="POST">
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

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\system\editor-files.blade.php ENDPATH**/ ?>