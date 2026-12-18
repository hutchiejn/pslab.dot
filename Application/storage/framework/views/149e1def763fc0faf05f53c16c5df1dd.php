<?php if(data_get($settings ?? null, 'actions.language_menu_status', false) && count($languages ?? []) > 1): ?>
    <div class="drop-down languages" data-dropdown data-dropdown-position="top">
        <button type="button" class="drop-down-btn" aria-expanded="false" aria-controls="navbar-language-menu" aria-label="<?php echo e(lang('Language')); ?>">
            <div class="language-img">
                <img src="<?php echo e(getLangFlag()); ?>" alt="<?php echo e(getLangName()); ?>" />
            </div>
            <span><?php echo e(getLangName()); ?></span>
            <i class="fa fa-angle-down ms-2"></i>
        </button>
        <div class="drop-down-menu" id="navbar-language-menu">
            <?php $__currentLoopData = $languages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $language): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <a href="<?php echo e(langURL($language->code)); ?>"
                    class="drop-down-item <?php echo e(getLang() == $language->code ? 'active' : ''); ?>" <?php if(getLang() == $language->code): ?> aria-current="true" <?php endif; ?>>
                    <div class="language-img">
                        <img src="<?php echo e(asset($language->flag)); ?>" alt="<?php echo e($language->name); ?>" />
                    </div>
                    <span><?php echo e($language->name); ?></span>
                </a>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </div>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\global\language-menu.blade.php ENDPATH**/ ?>