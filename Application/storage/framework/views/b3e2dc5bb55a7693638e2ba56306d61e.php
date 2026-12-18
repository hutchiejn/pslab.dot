
<?php $__env->startSection('title', admin_lang('Partial TradingView Access')); ?>

<?php $__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/admin/css/script-access-modal.css')); ?>">
<?php $__env->stopPush(); ?>

<?php $__env->startSection('content'); ?>

    <div class="card">
        <table class="datatable50 table w-100">
            <thead>
                <tr>
                    <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('User')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('TradingView Username')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Subscription')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Access Status')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Updated Date')); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $__empty_1 = true; $__currentLoopData = $tradingviewUsernames; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tradingviewUsername): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="item">
                        <td><?php echo e($tradingviewUsername->id); ?></td>
                        <td>
                            <div class="d-flex align-items-center">
                                <img src="<?php echo e(asset($tradingviewUsername->user->avatar ?? 'images/avatars/default.png')); ?>" 
                                     alt="<?php echo e($tradingviewUsername->user->name); ?>" 
                                     class="rounded-circle me-2" 
                                     width="32" height="32">
                                <div>
                                    <div class="fw-bold"><?php echo e($tradingviewUsername->user->name); ?></div>
                                    <small class="text-muted"><?php echo e($tradingviewUsername->user->email); ?></small>
                                </div>
                            </div>
                        </td>
                        <td>
                            <strong><?php echo e($tradingviewUsername->username); ?></strong>
                        </td>
                            <td>
                                <?php if($tradingviewUsername->user->subscription && $tradingviewUsername->user->subscription->isActive()): ?>
                                    <span class="badge bg-success"><?php echo e(admin_lang('Active')); ?></span>
                                    <small class="d-block text-muted"><?php echo e($tradingviewUsername->user->subscription->plan->name ?? 'N/A'); ?></small>
                                <?php elseif($tradingviewUsername->user->subscription): ?>
                                    <span class="badge bg-warning"><?php echo e(admin_lang('Inactive')); ?></span>
                                    <small class="d-block text-muted"><?php echo e($tradingviewUsername->user->subscription->plan->name ?? 'N/A'); ?></small>
                                <?php else: ?>
                                    <span class="badge bg-danger"><?php echo e(admin_lang('No Subscription')); ?></span>
                                <?php endif; ?>
                            </td>
                        <td>
                            <span class="badge bg-warning"><?php echo e(admin_lang('Partial')); ?></span>
                            <small class="d-block text-muted">
                                <?php echo e($tradingviewUsername->access_summary['granted']); ?> / <?php echo e($tradingviewUsername->access_summary['total']); ?> <?php echo e(admin_lang('scripts granted')); ?>

                            </small>
                        </td>
                        <td><?php echo e(dateFormat($tradingviewUsername->updated_at)); ?></td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <li>
                                        <button type="button" class="dropdown-item text-info view-script-access-btn" 
                                                data-tradingview-id="<?php echo e($tradingviewUsername->id); ?>">
                                            <i class="fas fa-code me-2"></i><?php echo e(admin_lang('Manage Script Access')); ?>

                                        </button>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="<?php echo e(route('admin.tradingview.remove', $tradingviewUsername)); ?>" method="POST" class="d-inline">
                                            <?php echo csrf_field(); ?>
                                            <button type="submit" class="dropdown-item text-danger" 
                                                    onclick="return confirm('<?php echo e(admin_lang('Are you sure you want to remove this access?')); ?>')">
                                                <i class="fas fa-trash me-2"></i><?php echo e(admin_lang('Remove Access')); ?>

                                            </button>
                                        </form>
                                    </li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5">
                            <i class="fas fa-adjust fa-3x text-muted mb-3 d-block"></i>
                            <h5 class="text-muted"><?php echo e(admin_lang('No partial TradingView access')); ?></h5>
                            <p class="text-muted"><?php echo e(admin_lang('No users currently have partial TradingView access.')); ?></p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php echo $__env->make('admin.tradingview.partials.script-access-modal', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
    <script src="<?php echo e(asset('assets/vendor/admin/js/script-access-manager.js')); ?>"></script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\tradingview\partial.blade.php ENDPATH**/ ?>