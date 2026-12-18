
<?php $__env->startSection('title', admin_lang('Languages')); ?>
<?php $__env->startSection('section', admin_lang('Settings')); ?>
<?php $__env->startSection('link', route('admin.settings.languages.create')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php if($languages->count() == 0): ?>
    <?php $__env->startSection('btn_action', 'disabled'); ?>
<?php endif; ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.settings.languages.sort')); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <input name="ids" id="ids" value="" hidden>
    </form>
    <div class="card">
        <ul class="vironeer-sort-menu custom-list-group list-group list-group-flush">
            <?php $__currentLoopData = $languages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $language): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <li data-id="<?php echo e($language->id); ?>"
                    class="list-group-item d-flex justify-content-between align-items-center language-list-group-item">
                    <div class="item-title">
                        <span class="vironeer-navigation-handle me-2 text-muted"><i class="fas fa-arrows-alt"></i></span>
                        <img class="flag" src="<?php echo e(asset($language->flag)); ?>" alt="<?php echo e($language->name); ?>" width="25"
                            height="25">
                        <span><?php echo e($language->name); ?></span>
                        <small
                            class="text-muted"><?php echo e(env('DEFAULT_LANGUAGE') == $language->code ? admin_lang('(Default)') : ''); ?></small>
                    </div>
                    <div class="buttons">
                        <a href="<?php echo e(route('admin.settings.languages.translates', $language->code)); ?>"
                            class="btn btn-blue btn-sm me-2">
                            <i class="fas fa-language"></i>
                            <span class="ms-2 d-none d-lg-inline"><?php echo e(admin_lang('Translate')); ?></span>
                        </a>
                        <a class="btn btn-success btn-sm me-2"
                            href="<?php echo e(route('admin.settings.languages.edit', $language->id)); ?>">
                            <i class="fa fa-edit"></i>
                            <span class="ms-2 d-none d-lg-inline"><?php echo e(admin_lang('Edit')); ?></span>
                        </a>
                        <?php if($language->code != env('DEFAULT_LANGUAGE')): ?>
                            <form class="d-inline" action="<?php echo e(route('admin.settings.languages.destroy', $language->id)); ?>"
                                method="POST">
                                <?php echo method_field('DELETE'); ?>
                                <?php echo csrf_field(); ?>
                                <button class="vironeer-able-to-delete btn btn-danger btn-sm">
                                    <i class="far fa-trash-alt"></i>
                                    <span class="ms-2 d-none d-lg-inline"><?php echo e(admin_lang('Delete')); ?></span>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </ul>
    </div>
    <?php if($languages->count() > 0): ?>
        <?php $__env->startPush('styles_libs'); ?>
            <link href="<?php echo e(asset('assets/vendor/libs/jquery/jquery-ui.min.css')); ?>" />
        <?php $__env->stopPush(); ?>
        <?php $__env->startPush('scripts_libs'); ?>
            <script src="<?php echo e(asset('assets/vendor/libs/jquery/jquery-ui.min.js')); ?>"></script>
        <?php $__env->stopPush(); ?>
    <?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\settings\languages\index.blade.php ENDPATH**/ ?>