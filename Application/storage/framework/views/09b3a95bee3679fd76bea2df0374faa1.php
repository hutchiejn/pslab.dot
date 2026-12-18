
<?php $__env->startSection('title', admin_lang('Users')); ?>
<?php $__env->startSection('link', route('admin.users.create')); ?>
<?php $__env->startSection('container', 'container-max-xxl'); ?>
<?php $__env->startSection('custom_buttons'); ?>
    <a href="<?php echo e(route('admin.users.impersonation.logs')); ?>" class="btn btn-secondary ms-2">
        <i class="fas fa-user-secret me-2"></i><?php echo e(admin_lang('Impersonation Logs')); ?>

    </a>
<?php $__env->stopSection(); ?>
<?php $__env->startSection('content'); ?>
    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-6 col-xxl-6">
            <div class="vironeer-counter-card bg-success">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-dollar-sign"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title"><?php echo e(admin_lang('Active Users')); ?></p>
                    <p class="vironeer-counter-card-number"><?php echo e(number_format($activeUsersCount)); ?></p>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-6 col-xxl-6">
            <div class="vironeer-counter-card bg-danger">
                <div class="vironeer-counter-card-icon">
                    <i class="fa-solid fa-dollar-sign"></i>
                </div>
                <div class="vironeer-counter-card-meta">
                    <p class="vironeer-counter-card-title"><?php echo e(admin_lang('Banned Users')); ?></p>
                    <p class="vironeer-counter-card-number"><?php echo e(number_format($bannedUserscount)); ?></p>
                </div>
            </div>
        </div>
    </div>
    <div class="custom-card card">
        <div class="card-header p-3 border-bottom-small">
            <form action="<?php echo e(request()->url()); ?>" method="GET">
                <div class="input-group vironeer-custom-input-group">
                    <input type="text" name="search" class="form-control"
                        placeholder="<?php echo e(admin_lang('Search on users...')); ?>" value="<?php echo e(request()->input('search') ?? ''); ?>"
                        required>
                    <button class="btn btn-secondary" type="submit">
                        <i class="fa fa-search"></i>
                    </button>
                    <button class="btn btn-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"
                        aria-expanded="false"><?php echo e(admin_lang('Filter')); ?></button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item"
                                href="<?php echo e(request()->url() . '?filter=active'); ?>"><?php echo e(admin_lang('Active')); ?></a></li>
                        <li><a class="dropdown-item"
                                href="<?php echo e(request()->url() . '?filter=banned'); ?>"><?php echo e(admin_lang('Banned')); ?></a></li>
                    </ul>
                </div>
            </form>
        </div>
        <div>
            <?php if($users->count() > 0): ?>
                <div class="table-responsive">
                    <table class="vironeer-normal-table table w-100">
                        <thead>
                            <tr>
                                <th class="tb-w-3x">#</th>
                                <th class="tb-w-20x"><?php echo e(admin_lang('User details')); ?></th>
                                <th class="tb-w-3x text-center"><?php echo e(admin_lang('Subscription')); ?></th>
                                <th class="tb-w-3x text-center"><?php echo e(admin_lang('Email status')); ?></th>
                                <th class="tb-w-3x text-center"><?php echo e(admin_lang('Account status')); ?></th>
                                <th class="tb-w-3x text-center"><?php echo e(admin_lang('Country')); ?></th>
                                <th class="tb-w-3x text-center"><?php echo e(admin_lang('Registred date')); ?></th>
                                <th class="text-end"><i class="fas fa-sliders-h me-1"></i></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $user): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr>
                                    <td><?php echo e($user->id); ?></td>
                                    <td>
                                        <div class="vironeer-user-box">
                                            <a class="vironeer-user-avatar"
                                                href="<?php echo e(route('admin.users.edit', $user->id)); ?>">
                                                <img src="<?php echo e(asset($user->avatar)); ?>" alt="User" />
                                            </a>
                                            <div>
                                                <a class="text-reset"
                                                    href="<?php echo e(route('admin.users.edit', $user->id)); ?>"><?php echo e($user->name); ?></a>
                                                <p class="text-muted mb-0"><?php echo e($user->email); ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <?php if($user->isSubscribed()): ?>
                                            <?php if($user->subscription->isCancelled()): ?>
                                                <div class="badge bg-lg-7"><?php echo e(admin_lang('Canceled')); ?></div>
                                            <?php elseif($user->subscription->isExpired()): ?>
                                                <div class="badge bg-danger"><?php echo e(admin_lang('Expired')); ?></div>
                                            <?php elseif($user->subscription->isOverdue()): ?>
                                                <div class="badge bg-warning"><?php echo e(admin_lang('Overdue')); ?></div>
                                            <?php else: ?>
                                                <span class="badge bg-lg-1"><?php echo e(admin_lang('Subscribed')); ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge bg-secondary"><?php echo e(admin_lang('Unsubscribed')); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if($user->email_verified_at): ?>
                                            <span class="badge bg-girl"><?php echo e(admin_lang('Verified')); ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary"><?php echo e(admin_lang('Unverified')); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if($user->status): ?>
                                            <span class="badge bg-success"><?php echo e(admin_lang('Active')); ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-danger"><?php echo e(admin_lang('Banned')); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center"><?php echo e($user->country_name ?? '-'); ?></td>
                                    <td class="text-center"><?php echo e(dateFormat($user->created_at)); ?></td>
                                    <td>
                                        <div class="text-end">
                                            <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                                aria-expanded="true">
                                                <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-lg dropdown-menu-sm-end"
                                                data-popper-placement="bottom-end">
                                                <li>
                                                    <a class="dropdown-item"
                                                        href="<?php echo e(route('admin.users.edit', $user->id)); ?>"><i
                                                            class="fas fa-edit me-2"></i><?php echo e(admin_lang('Edit Details')); ?></a>
                                                </li>
                                                <li>
                                                    <a class="dropdown-item"
                                                        href="<?php echo e(route('admin.images.index', 'user=' . $user->id)); ?>"><i
                                                            class="far fa-images me-2"></i><?php echo e(admin_lang('Images')); ?></a>
                                                </li>
                                                <li>
                                                    <a class="dropdown-item"
                                                        href="<?php echo e(route('admin.trading-bots.bots', ['user' => $user->id])); ?>"><i
                                                            class="fas fa-robot me-2"></i><?php echo e(admin_lang('Bots')); ?></a>
                                                </li>
                                                <li>
                                                    <form action="<?php echo e(route('admin.users.impersonate', $user->id)); ?>"
                                                        method="POST">
                                                        <?php echo csrf_field(); ?>
                                                        <button class="dropdown-item action-confirm" type="submit">
                                                            <i class="fas fa-user-secret me-2"></i><?php echo e(admin_lang('Impersonate')); ?>

                                                        </button>
                                                    </form>
                                                </li>
                                                <?php if($user->isSubscribed()): ?>
                                                    <li>
                                                        <a class="dropdown-item"
                                                            href="<?php echo e(route('admin.subscriptions.edit', $user->subscription->id)); ?>"><i
                                                                class="far fa-gem me-2"></i><?php echo e(admin_lang('Subscription')); ?></a>
                                                    </li>
                                                <?php endif; ?>
                                                <li>
                                                    <hr class="dropdown-divider" />
                                                </li>
                                                <li>
                                                    <form action="<?php echo e(route('admin.users.destroy', $user->id)); ?>"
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
            <?php else: ?>
                <?php echo $__env->make('admin.includes.empty', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php endif; ?>
        </div>
    </div>
    <?php echo e($users->links()); ?>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\users\index.blade.php ENDPATH**/ ?>