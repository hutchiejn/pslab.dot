
<?php $__env->startSection('title', installer_trans('Database')); ?>
<?php $__env->startSection('content'); ?>
    <div class="vironeer-steps-body">
        <p class="vironeer-form-info-text">
            <?php echo e(installer_trans('Enter your database details. You can read the docs included with the script files to learn how to create the database, please do not use the hashtag "#" or spaces on the database details.')); ?>

        </p>
        <form action="<?php echo e(route('install.database.details')); ?>" method="POST">
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label class="form-label"><?php echo e(installer_trans('Database host')); ?> : <span class="required">*</span></label>
                <div class="input-group">
                    <input type="text" name="db_host" class="form-control form-control-md remove-spaces"
                        placeholder="<?php echo e(installer_trans('Enter database host')); ?>"
                        value="<?php echo e(old('db_host') ?? 'localhost'); ?>" required>
                    <span class="input-group-text"><i class="fas fa-server"></i></span>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label"><?php echo e(installer_trans('Database name')); ?> : <span class="required">*</span></label>
                <div class="input-group">
                    <input type="text" name="db_name" class="form-control form-control-md remove-spaces"
                        placeholder="<?php echo e(installer_trans('Enter database name')); ?>" value="<?php echo e(old('db_name')); ?>"
                        autocomplete="off" required>
                    <span class="input-group-text"><i class="fas fa-question-circle"></i></span>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label"><?php echo e(installer_trans('Database username')); ?> : <span
                        class="required">*</span></label>
                <div class="input-group">
                    <input type="text" name="db_user" class="form-control form-control-md remove-spaces"
                        placeholder="<?php echo e(installer_trans('Enter database username')); ?>" value="<?php echo e(old('db_user')); ?>"
                        autocomplete="off" required>
                    <span class="input-group-text"><i class="fa fa-user"></i></span>
                </div>
            </div>
            <div class="mb-4">
                <label class="form-label"><?php echo e(installer_trans('Database password')); ?> </label>
                <div class="input-group">
                    <input type="password" name="db_pass" class="form-control form-control-md remove-spaces"
                        placeholder="<?php echo e(installer_trans('Enter database password')); ?>" autocomplete="off">
                    <span class="input-group-text"><i class="fa fa-lock"></i></span>
                </div>
            </div>
            <button class="btn btn-primary btn-md"><?php echo e(installer_trans('Continue')); ?><i
                    class="fas fa-arrow-right ms-2"></i></button>
        </form>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('vironeer::layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\vironeer\Installer\resources\views\database\details.blade.php ENDPATH**/ ?>