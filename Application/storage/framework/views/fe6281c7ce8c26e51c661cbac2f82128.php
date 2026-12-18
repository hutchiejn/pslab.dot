
<?php $__env->startSection('section', admin_lang('Settings')); ?>
<?php $__env->startSection('title', admin_lang('OAuth Providers')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('content'); ?>
    <div class="card">
        <table id="datatable" class="table w-100">
            <thead>
                <tr>
                    <th class="tb-w-1x">#</th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Logo')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('name')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Status')); ?></th>
                    <th class="tb-w-7x"><?php echo e(admin_lang('Last Update')); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $oauthProviders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $oauthProvider): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr>
                        <td><?php echo e($oauthProvider->id); ?></td>
                        <td>
                            <a href="<?php echo e(route('admin.settings.oauth-providers.edit', $oauthProvider->id)); ?>">
                                <img src="<?php echo e(asset($oauthProvider->logo)); ?>" height="40px" width="40px">
                            </a>
                        </td>
                        <td>
                            <a href="<?php echo e(route('admin.settings.oauth-providers.edit', $oauthProvider->id)); ?>"
                                class="text-dark">
                                <i class="<?php echo e($oauthProvider->icon); ?> me-2"></i>
                                <?php echo e(admin_lang($oauthProvider->name)); ?>

                            </a>
                        </td>
                        <td>
                            <?php if($oauthProvider->isActive()): ?>
                                <span class="badge bg-success"><?php echo e(admin_lang('Enabled')); ?></span>
                            <?php else: ?>
                                <span class="badge bg-danger"><?php echo e(admin_lang('Disabled')); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e(dateFormat($oauthProvider->updated_at)); ?></td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <li>
                                        <a class="dropdown-item"
                                            href="<?php echo e(route('admin.settings.oauth-providers.edit', $oauthProvider->id)); ?>"><i
                                                class="fa-regular fa-pen-to-square me-2"></i><?php echo e(admin_lang('Edit')); ?></a>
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

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\settings\oauth-providers\index.blade.php ENDPATH**/ ?>