
<?php $__env->startSection('title', $active . ' ' . admin_lang('Mail Templates')); ?>
<?php $__env->startSection('section', admin_lang('Settings')); ?>
<?php $__env->startSection('language', true); ?>
<?php $__env->startSection('content'); ?>
    <div class="card">
        <table class="table ask-datatable w-100">
            <thead>
                <tr>
                    <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                    <th class="tb-w-2x"><?php echo e(admin_lang('Language')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Name')); ?></th>
                    <th class="tb-w-7x"><?php echo e(admin_lang('Subject')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Status')); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $mailTemplates; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $mailTemplate): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr class="item">
                        <td><?php echo e($mailTemplate->id); ?></td>
                        <td><a href="<?php echo e(route('admin.settings.languages.translates', $mailTemplate->lang)); ?>"><i
                                    class="fas fa-language me-2"></i><?php echo e($mailTemplate->language->name); ?></a>
                        </td>
                        <td>
                            <a href="<?php echo e(route('admin.settings.mailtemplates.edit', $mailTemplate->id)); ?>"
                                class="text-dark"><i class="fas fa-envelope me-2"></i><?php echo e($mailTemplate->name); ?></a>
                        </td>
                        <td><?php echo e($mailTemplate->subject); ?></td>
                        <td>
                            <?php if($mailTemplate->status): ?>
                                <span class="badge bg-success"><?php echo e(admin_lang('Active')); ?></span>
                            <?php else: ?>
                                <span class="badge bg-danger"><?php echo e(admin_lang('Disabled')); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <li>
                                        <a class="dropdown-item"
                                            href="<?php echo e(route('admin.settings.mailtemplates.edit', $mailTemplate->id)); ?>"><i
                                                class="fa fa-edit me-2"></i><?php echo e(admin_lang('Edit')); ?></a>
                                    </li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>
    </div>
    <?php $__env->startPush('styles_libs'); ?>
        <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/bootstrap-colorpicker/bootstrap-colorpicker.min.css')); ?>">
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/autosize/autosize.min.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/libs/bootstrap-colorpicker/bootstrap-colorpicker.min.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('scripts'); ?>
        <script>
            $(function() {
                autosize($('textarea'));
                $('.vironeer-color-picker').colorpicker();
            });
        </script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\settings\mailtemplates\index.blade.php ENDPATH**/ ?>