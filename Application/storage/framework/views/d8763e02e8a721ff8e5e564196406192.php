<div class="custom-card card mb-3">
    <div class="card-body text-center">
        <form id="changeUserAvatarForm" action="#" method="POST" enctype="multipart/form-data">
            <div class="avatar mb-3">
                <img id="filePreview" src="<?php echo e(asset($user->avatar)); ?>" class="rounded-circle border" width="150"
                    height="150">
                <input id="selectedFileInput" data-id="<?php echo e($user->id); ?>" class="vironeer-user-avatar" type="file"
                    name="avatar" accept="image/png, image/jpg, image/jpeg" hidden>
                <span class="image-error-icon error-icon d-none"><i class="far fa-times-circle"></i></span>
            </div>
        </form>
        <div class="buttons">
            <button id="selectFileBtn" type="button" class="btn btn-secondary me-2"><i
                    class="fas fa-sync-alt me-2"></i><?php echo e(admin_lang('Change')); ?></button>
            <form class="d-inline" action="<?php echo e(route('admin.users.deleteAvatar', $user->id)); ?>" method="POST">
                <?php echo csrf_field(); ?>
                <?php echo method_field('DELETE'); ?>
                <button class="vironeer-able-to-delete btn btn-danger"><i
                        class="fas fa-times me-2"></i><?php echo e(admin_lang('Remove')); ?></button>
            </form>
        </div>
    </div>
    <ul class="custom-list-group list-group list-group-flush border-top">
        <li class="list-group-item d-flex justify-content-between"><span><?php echo e(admin_lang('Email ')); ?> :</span>
            <strong><?php echo e($user->email); ?></strong>
        </li>
        <li class="list-group-item d-flex justify-content-between"><span><?php echo e(admin_lang('Joined at')); ?> :</span>
            <strong><?php echo e(dateFormat($user->created_at)); ?></strong>
        </li>
    </ul>
</div>
<div class="custom-card card mb-3">
    <div class="custom-list-group list-group list-group-flush">
        <a href="<?php echo e(route('admin.users.edit', $user->id)); ?>"
            class="list-group-item list-group-item-action d-flex justify-content-between <?php echo e(request()->routeIs('admin.users.edit') ? 'active' : ''); ?>">
            <span><i class="fa fa-edit me-2"></i><?php echo e(admin_lang('Account details')); ?></span>
            <span><i class="fas fa-angle-right"></i></span>
        </a>
        <a href="<?php echo e(route('admin.images.index', 'user=' . $user->id)); ?>"
            class="list-group-item list-group-item-action d-flex justify-content-between">
            <span><i class="far fa-images me-2"></i><?php echo e(admin_lang('Generated Images')); ?></span>
            <span><i class="fas fa-angle-right"></i></span>
        </a>
        <?php if($user->isSubscribed()): ?>
            <a class="list-group-item list-group-item-action d-flex justify-content-between"
                href="<?php echo e(route('admin.subscriptions.edit', $user->subscription->id)); ?>">
                <span><i class="far fa-gem me-2"></i><?php echo e(admin_lang('Subscription')); ?></span>
                <span><i class="fas fa-angle-right"></i></span>
            </a>
        <?php endif; ?>
        <a href="<?php echo e(route('admin.users.logs', $user->id)); ?>"
            class="list-group-item list-group-item-action d-flex justify-content-between <?php echo e(request()->routeIs('admin.users.logs') ? 'active' : ''); ?>">
            <span><i class="fas fa-list-ul me-2"></i><?php echo e(admin_lang('Login logs')); ?></span>
            <span><i class="fas fa-angle-right"></i></span>
        </a>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\includes\userlist.blade.php ENDPATH**/ ?>