
<?php $__env->startSection('title', 'Translate > ' . $language->name); ?>
<?php $__env->startSection('section', admin_lang('Settings')); ?>
<?php $__env->startSection('back', route('admin.settings.languages.index')); ?>
<?php $__env->startSection('content'); ?>
    <div class="note note-warning d-flex">
        <div class="icon">
            <i class="fas fa-exclamation-circle"></i>
        </div>
        <div>
            <strong><?php echo e(admin_lang('Important!')); ?></strong><br>
            <small><?php echo e(admin_lang('There are some words that should not be translated that start with some tags or are inside a tag')); ?>

                <strong><?php echo e(admin_lang(':value, :seconds, :min, ::max, {username}')); ?></strong>
                <?php echo e(admin_lang('etc...')); ?></small>
        </div>
    </div>
    <div class="mb-3">
        <form class="d-inline" action="<?php echo e(route('admin.settings.languages.translates.export', $language->code)); ?>"
            method="POST">
            <?php echo csrf_field(); ?>
            <button class="btn btn-success btn-lg me-2"><i
                    class="fas fa-download me-2"></i><?php echo e(admin_lang('Export')); ?></button>
        </form>
        <button class="btn btn-blue btn-lg" data-bs-toggle="modal" data-bs-target="#importModal"><i
                class="fas fa-upload me-2"></i><?php echo e(admin_lang('Import')); ?></button>
    </div>
    <div class="card translate-card">
        <div class="card-header">
            <ul class="nav <?php echo e(count($groups) > 13 ? 'nav-pills' : 'nav-tabs'); ?> card-header-tabs">
                <?php $__currentLoopData = $groups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <li class="nav-item">
                        <a class="nav-link <?php echo e($active == $group ? 'active' : ''); ?>"
                            href="<?php echo e(route('admin.settings.languages.translates.group', [$language->code, $group])); ?>"><?php echo e(str_replace('-', ' ', $group)); ?></a>
                    </li>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </ul>
        </div>
        <div class="card-body my-1">
            <form id="vironeer-submited-form"
                action="<?php echo e(route('admin.settings.languages.translates.update', $language->id)); ?>" method="POST">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="group" value="<?php echo e($active); ?>">
                <?php if(is_array($translates) && count($translates) > 0): ?>
                    <?php $__currentLoopData = $translates; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key1 => $value1): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php if(is_array($value1)): ?>
                            <h2 class="header"><?php echo e($key1); ?></h2>
                            <?php $__currentLoopData = $value1; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key2 => $value2): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <div class="vironeer-translated-item d-block d-lg-flex bd-highlight align-items-center">
                                    <div class="flex-grow-1 bd-highlight">
                                        <textarea id="autosizeInput" class="vironeer-translate-key translate-fields form-control" rows="1" readonly><?php echo e($defaultLanguage[$key1][$key2]); ?></textarea>
                                    </div>
                                    <div class="pe-3 ps-3 bd-highlight text-center text-success d-none d-lg-block"><i
                                            class="fas fa-chevron-right"></i></div>
                                    <div class="flex-grow-1 bd-highlight">
                                        <textarea id="autosizeInput" name="translates[<?php echo e($key1); ?>][<?php echo e($key2); ?>]"
                                            class="translate-fields form-control" rows="1" placeholder="<?php echo e($value2); ?>"><?php echo e($value2); ?></textarea>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        <?php else: ?>
                            <div class="vironeer-translated-item d-block d-lg-flex bd-highlight align-items-center">
                                <div class="flex-grow-1 bd-highlight">
                                    <textarea id="autosizeInput" class="vironeer-translate-key translate-fields form-control" rows="1" readonly><?php echo e($defaultLanguage[$key1]); ?></textarea>
                                </div>
                                <div class="pe-3 ps-3 bd-highlight text-center text-success d-none d-lg-block"><i
                                        class="fas fa-chevron-right"></i></div>
                                <div class="flex-grow-1 bd-highlight">
                                    <textarea id="autosizeInput" name="translates[<?php echo e($key1); ?>]" class="translate-fields form-control"
                                        rows="1" placeholder="<?php echo e($value1); ?>"><?php echo e($value1); ?></textarea>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php else: ?>
                    <div class="text-center">
                        <p class="mb-0 text-muted"><?php echo e(admin_lang('No translations found')); ?></p>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
    <div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="importModalLabel"><?php echo e($language->name); ?> <i
                            class="fas fa-angle-right ms-1 me-1"></i> <?php echo e(admin_lang('Import')); ?>

                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form action="<?php echo e(route('admin.settings.languages.translates.import', $language->code)); ?>"
                        method="POST" enctype="multipart/form-data">
                        <?php echo csrf_field(); ?>
                        <div class="alert alert-warning">
                            <h5 class="mb-2"><strong><?php echo e(admin_lang('Important!')); ?></strong></h5>
                            <p class="mb-2">
                                <?php echo e(admin_lang('Existing translations will be permanently deleted, make sure to take a backup before importing the new translations.')); ?>

                            </p>
                            <p class="mb-0">
                                <?php echo e(admin_lang('Uploading files other than translations exported may cause errors on your site, make sure you are importing the correct files.')); ?>

                            </p>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Language File (ZIP)')); ?> : <span
                                    class="red">*</span></label>
                            <input type="file" name="language_file" class="form-control">
                        </div>
                        <button class="btn btn-primary"><?php echo e(admin_lang('Import')); ?></button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/autosize/autosize.min.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('scripts'); ?>
        <script>
            autosize($('textarea'));
        </script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\settings\languages\translate.blade.php ENDPATH**/ ?>