

<?php $__env->startSection('title', admin_lang('Edit Exchange')); ?>

<?php $__env->startSection('content'); ?>
    <div class="card custom-card">
        <div class="card-header">
            <h6 class="card-title mb-0"><?php echo e(admin_lang('Edit Exchange')); ?>: <?php echo e($exchange->name); ?></h6>
            <p class="text-muted small mb-0 mt-1">
                <?php echo e(admin_lang('You can only edit the display name, logo, and visibility status.')); ?>

            </p>
        </div>
        <div class="card-body">
            <form action="<?php echo e(route('admin.exchanges.update', $exchange)); ?>" method="POST">
                <?php echo csrf_field(); ?>
                <?php echo method_field('POST'); ?>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label"><?php echo e(admin_lang('Name')); ?></label>
                        <input type="text" name="name" value="<?php echo e(old('name', $exchange->name)); ?>" class="form-control <?php $__errorArgs = ['name'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" required>
                        <?php $__errorArgs = ['name'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                            <span class="invalid-feedback"><?php echo e($message); ?></span>
                        <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label"><?php echo e(admin_lang('Logo URL')); ?></label>
                        <input type="url" name="logo_url" value="<?php echo e(old('logo_url', $exchange->logo_url)); ?>" class="form-control <?php $__errorArgs = ['logo_url'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" placeholder="https://example.com/logo.png">
                        <?php $__errorArgs = ['logo_url'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                            <span class="invalid-feedback"><?php echo e($message); ?></span>
                        <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        <?php if($exchange->logo_url): ?>
                            <div class="mt-2">
                                <img src="<?php echo e($exchange->logo_url); ?>" alt="<?php echo e($exchange->name); ?>" style="max-width: 64px; max-height: 64px; object-fit: contain;">
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-12">
                        <div class="form-check">
                            <input type="checkbox" name="is_visible" id="is_visible" class="form-check-input" value="1" <?php echo e(old('is_visible', $exchange->is_visible) ? 'checked' : ''); ?>>
                            <label class="form-check-label" for="is_visible">
                                <?php echo e(admin_lang('Visible to Users')); ?>

                            </label>
                            <p class="text-muted small"><?php echo e(admin_lang('When enabled, this exchange will be shown to users when they create exchange accounts.')); ?></p>
                        </div>
                    </div>

                    <div class="col-md-12">
                        <button type="submit" class="btn btn-primary"><?php echo e(admin_lang('Save Changes')); ?></button>
                        <a href="<?php echo e(route('admin.exchanges.index')); ?>" class="btn btn-secondary"><?php echo e(admin_lang('Cancel')); ?></a>
                    </div>
                </div>
            </form>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\exchanges\edit.blade.php ENDPATH**/ ?>