
<?php $__env->startSection('title', lang('Settings', 'account')); ?>
<?php $__env->startSection('container', 'dash-container-small'); ?>
<?php $__env->startSection('content'); ?>
    <div class="settings">
        <div class="row g-3">
            <?php echo $__env->make('user.includes.settings-sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <div class="col-lg-8 col-xxl-9">
                <div class="card-v p-0">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0"><?php echo e(lang('Change Password', 'account')); ?></h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <form id="deatilsForm" action="<?php echo e(route('user.settings.password.update')); ?>" method="POST">
                                <?php echo csrf_field(); ?>
                                <div class="mb-3">
                                    <label class="form-label"><?php echo e(lang('Password', 'forms')); ?></label>
                                    <input type="password" class="form-control form-control-md" name="current-password"
                                        required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label"><?php echo e(lang('New Password', 'forms')); ?></label>
                                    <input type="password" class="form-control form-control-md" name="new-password"
                                        required>
                                </div>
                                <div class="mb-4">
                                    <label class="form-label"><?php echo e(lang('Confirm New Password', 'forms')); ?></label>
                                    <input type="password" class="form-control form-control-md"
                                        name="new-password_confirmation" required>
                                </div>
                                <button class="btn btn-primary ldp-btn-gradient btn-md"><?php echo e(lang('Save Changes', 'account')); ?></button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\settings\password.blade.php ENDPATH**/ ?>