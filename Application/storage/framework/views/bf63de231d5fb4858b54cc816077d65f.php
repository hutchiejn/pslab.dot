<header class="vironeer-page-header">
    <?php
        $impersonationService = app(\App\Services\Impersonation\ImpersonationService::class);
        $isImpersonatingSession = $impersonationService->isImpersonating(request());
        $impersonatedUser = $isImpersonatingSession ? $impersonationService->impersonatedUser(request()) : null;
    ?>
    <div class="vironeer-sibebar-icon me-auto">
        <i class="fa fa-bars fa-lg"></i>
    </div>
    <div class="row row-cols-auto g-3">
        <?php if($isImpersonatingSession): ?>
            <div class="col">
                <span class="btn btn-outline-warning rounded-3 pe-none">
                    <i class="fas fa-user-secret me-2"></i>
                    Impersonating: <?php echo e($impersonatedUser?->email ?? 'User #' . session('impersonation_target_user_id')); ?>

                </span>
            </div>
            <div class="col">
                <form action="<?php echo e(route('admin.users.impersonation.leave')); ?>" method="POST" class="d-inline">
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="btn btn-warning rounded-3">
                        <i class="fas fa-sign-out-alt me-2"></i><?php echo e(admin_lang('End Impersonation')); ?>

                    </button>
                </form>
            </div>
        <?php endif; ?>
        <div class="col">
            <a href="<?php echo e(route('admin.system.info.cache')); ?>"
                class="btn btn-outline-danger vironeer-link-confirm rounded-3"><i
                    class="fa-solid fa-broom me-2"></i><?php echo e(admin_lang('Clear Cache')); ?></a>
        </div>
        <div class="col">
            <a href="<?php echo e(url('/')); ?>" target="_blank" class="btn btn-outline-dark rounded-3"><i
                    class="fa fa-eye me-2"></i><?php echo e(admin_lang('Preview')); ?></a>
        </div>
    </div>
    <div class="vironeer-notifications ms-2" data-dropdown-v2>
        <div class="vironeer-notifications-title">
            <i class="far fa-bell"></i>
            <div class="counter"><?php echo e($unreadAdminNotifications ?? 0); ?></div>
        </div>

        <div class="vironeer-notifications-menu">
            <div class="vironeer-notifications-header">
                <p class="vironeer-notifications-header-title mb-0">
                    <?php echo e(admin_lang('Notifications')); ?> (<?php echo e($unreadAdminNotificationsAll ?? 0); ?>)</p>
                <?php if(!empty($unreadAdminNotifications)): ?>
                    <a href="<?php echo e(route('admin.notifications.readall')); ?>"
                        class="ms-auto vironeer-link-confirm"><?php echo e(admin_lang('Mark All as Read')); ?></a>
                <?php else: ?>
                    <span class="ms-auto text-muted"><?php echo e(admin_lang('Mark All as Read')); ?></span>
                <?php endif; ?>
            </div>
            <div class="vironeer-notifications-body">
                    <?php $__empty_1 = true; $__currentLoopData = ($adminNotifications ?? collect()); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $adminNotification): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <?php if($adminNotification->link): ?>
                        <a class="vironeer-notification"
                            href="<?php echo e(route('admin.notifications.view', hashid($adminNotification->id))); ?>">
                            <div class="vironeer-notification-image">
                                <img src="<?php echo e($adminNotification->image); ?>" alt="<?php echo e($adminNotification->title); ?>">
                            </div>
                            <div class="vironeer-notification-info">
                                <p
                                    class="vironeer-notification-title mb-0 d-flex justify-content-between align-items-center">
                                    <span><?php echo e(shortertext($adminNotification->title, 30)); ?></span>
                                    <?php if(!$adminNotification->status): ?>
                                        <span class="unread flashit"><i class="fas fa-circle"></i></span>
                                    <?php endif; ?>
                                </p>
                                <p class="vironeer-notification-text mb-0">
                                    <?php echo e($adminNotification->created_at->diffforhumans()); ?>

                                </p>
                            </div>
                        </a>
                    <?php else: ?>
                        <div class="vironeer-notification">
                            <div class="vironeer-notification-image">
                                <img src="<?php echo e($adminNotification->image); ?>" alt="<?php echo e($adminNotification->title); ?>">
                            </div>
                            <div class="vironeer-notification-info">
                                <p
                                    class="vironeer-notification-title mb-0 d-flex justify-content-between align-items-center">
                                    <span><?php echo e(shortertext($adminNotification->title, 30)); ?></span>
                                    <?php if(!$adminNotification->status): ?>
                                        <span class="unread flashit"><i class="fas fa-circle"></i></span>
                                    <?php endif; ?>
                                </p>
                                <p class="vironeer-notification-text mb-0">
                                    <?php echo e($adminNotification->created_at->diffforhumans()); ?>

                                </p>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <div class="empty">
                        <small class="text-muted mb-0"><?php echo e(admin_lang('No notifications found')); ?></small>
                    </div>
                <?php endif; ?>
            </div>
            <a class="vironeer-notifications-footer" href="<?php echo e(route('admin.notifications.index')); ?>">
                <?php echo e(admin_lang('View All')); ?>

            </a>
        </div>
    </div>

    <div class="vironeer-user-menu">
        <div class="vironeer-user" id="dropdownMenuButton" data-bs-toggle="dropdown">
            <div class="vironeer-user-avatar">
                <img src="<?php echo e(asset(authAdmin()->avatar)); ?>" alt="<?php echo e(authAdmin()->name); ?>" />
            </div>
            <div class="vironeer-user-info d-none d-md-block">
                <p class="vironeer-user-title mb-0"><?php echo e(authAdmin()->name); ?></p>
                <p class="vironeer-user-text mb-0"><?php echo e(authAdmin()->email); ?></p>
            </div>
        </div>
        <ul class="dropdown-menu" aria-labelledby="dropdownMenuButton">
            <li>
                <a class="dropdown-item" href="<?php echo e(route('admin.account.index')); ?>"><i
                        class="fa fa-cog me-2"></i><?php echo e(admin_lang('Settings')); ?></a>
            </li>
            <li>
                <form action="<?php echo e(route('admin.logout')); ?>" method="POST">
                    <?php echo csrf_field(); ?>
                    <button class="dropdown-item text-danger"><i
                            class="fas fa-sign-out-alt me-2"></i><?php echo e(admin_lang('Logout')); ?></button>
                </form>
            </li>
        </ul>
    </div>
</header>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\includes\header.blade.php ENDPATH**/ ?>