
<?php $__env->startSection('section', admin_lang('Users')); ?>
<?php $__env->startSection('title', admin_lang('Add new user')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('back', route('admin.users.index')); ?>
<?php $__env->startSection('content'); ?>
    <div class="card">
        <div class="card-header bg-primary text-white">
            <?php echo e(admin_lang('User details')); ?>

        </div>
        <div class="card-body">
            <form id="vironeer-submited-form" action="<?php echo e(route('admin.users.store')); ?>" method="POST"
                enctype="multipart/form-data">
                <?php echo csrf_field(); ?>
                <div class="avatar text-center py-4">
                    <img id="filePreview" src="<?php echo e(asset('images/avatars/default.png')); ?>" class="rounded-circle mb-3"
                        width="140" height="140">
                    <button id="selectFileBtn" type="button"
                        class="btn btn-secondary d-flex btn-lg m-auto"><?php echo e(admin_lang('Choose Image')); ?></button>
                    <input id="selectedFileInput" type="file" name="avatar" accept="image/png, image/jpg, image/jpeg"
                        hidden>
                </div>
                <div class="row">
                    <div class="col-lg-6">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('First Name')); ?> : <span class="red">*</span></label>
                            <input type="firstname" name="firstname" class="form-control form-control-lg" required>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Last Name')); ?> : <span class="red">*</span></label>
                            <input type="lastname" name="lastname" class="form-control form-control-lg" required>
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('E-mail Address')); ?> : <span class="red">*</span></label>
                    <input type="email" name="email" class="form-control form-control-lg" required>
                </div>
                <div class="mb-2">
                    <label class="form-label"><?php echo e(admin_lang('Password')); ?> : <span class="red">*</span></label>
                    <input type="text" name="password" class="form-control form-control-lg" value="<?php echo e($password); ?>"
                        required>
                </div>
            </form>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\users\create.blade.php ENDPATH**/ ?>