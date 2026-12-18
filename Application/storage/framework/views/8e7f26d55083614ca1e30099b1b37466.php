
<?php $__env->startSection('title', 'Admin | ' . $admin->firstname . ' ' . $admin->lastname); ?>
<?php $__env->startSection('section', admin_lang('Settings')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('back', route('admin.settings.admins.index')); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.settings.admins.update', $admin->id)); ?>" method="POST"
        enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <?php echo method_field('PUT'); ?>
        <div class="card p-2">
            <div class="card-body">
                <div class="avatar text-center py-4">
                    <img id="filePreview" src="<?php echo e(asset($admin->avatar)); ?>" class="rounded-circle mb-3" width="120px"
                        height="120px">
                    <button id="selectFileBtn" type="button"
                        class="btn btn-secondary d-flex m-auto"><?php echo e(admin_lang('Choose Image')); ?></button>
                    <input id="selectedFileInput" type="file" name="avatar" accept="image/png, image/jpg, image/jpeg"
                        hidden>
                </div>
                <div class="row">
                    <div class="col-lg-6">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('First Name')); ?> : <span class="red">*</span></label>
                            <input type="firstname" class="form-control" name="firstname" value="<?php echo e($admin->firstname); ?>"
                                required>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Last Name')); ?> : <span class="red">*</span></label>
                            <input type="lastname" class="form-control" name="lastname" value="<?php echo e($admin->lastname); ?>"
                                required>
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Email Address')); ?> : <span class="red">*</span></label>
                    <input type="email" class="form-control" name="email" value="<?php echo e($admin->email); ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('New Password')); ?> : </label>
                    <input type="text" class="form-control" name="password">
                    <small
                        class="text-muted"><?php echo e(admin_lang("Leave it empty if you don't want to change password")); ?></small>
                </div>
            </div>
        </div>
    </form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\settings\admins\edit.blade.php ENDPATH**/ ?>