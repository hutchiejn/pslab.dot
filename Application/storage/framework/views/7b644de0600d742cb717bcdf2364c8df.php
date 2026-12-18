
<?php $__env->startSection('title', admin_lang('Mail Templates') . ' | ' . $mailTemplate->name); ?>
<?php $__env->startSection('section', admin_lang('Settings')); ?>
<?php $__env->startSection('back', route('admin.settings.mailtemplates.index')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.settings.mailtemplates.update', $mailTemplate->id)); ?>"
        method="POST">
        <?php echo csrf_field(); ?>
        <div class="card">
            <div class="card-header bg-lg-3 text-white"><?php echo e(admin_lang('Template')); ?></div>
            <div class="card-body">
                <div class="row g-3 mb-4">
                    <div class="<?php echo e($mailTemplate->undisable() ? 'col-lg-12' : 'col-lg-8'); ?>">
                        <label class="form-label"><?php echo e(admin_lang('Subject')); ?> : <span class="red">*</span></label>
                        <input type="text" name="subject" class="form-control" value="<?php echo e($mailTemplate->subject); ?>"
                            required>
                    </div>
                    <?php if(!$mailTemplate->undisable()): ?>
                        <div class="col-lg-4">
                            <label class="form-label"><?php echo e(admin_lang('Status')); ?> :</label>
                            <input type="checkbox" name="status" data-toggle="toggle"
                                <?php echo e($mailTemplate->status ? 'checked' : ''); ?>>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Body')); ?> : <span class="red">*</span></label>
                    <textarea name="body" class="ckeditor"><?php echo e($mailTemplate->body); ?></textarea>
                </div>
                <div class="alert alert-secondary mb-0">
                    <p class="mb-0"><strong><?php echo e(admin_lang('Short Codes')); ?></strong></p>
                    <?php $__currentLoopData = $mailTemplate->shortcodes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <li class="mt-2"><strong><?php echo str("{{ ". $key ." }}")->replace(' ', '') ?></strong> : <?php echo e($value); ?></li>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
        </div>
    </form>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/ckeditor/ckeditor.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/libs/ckeditor/plugins/uploadAdapterPlugin.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\settings\mailtemplates\edit.blade.php ENDPATH**/ ?>