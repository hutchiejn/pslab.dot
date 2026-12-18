<!DOCTYPE html>
<html lang="<?php echo e(getLang()); ?>">

<head>
    <?php echo $__env->make('admin.includes.head', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('admin.includes.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</head>

<body>
    <?php echo $__env->make('admin.includes.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <div class="vironeer-page-content">
        <?php echo $__env->make('admin.includes.header', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        <div class="container <?php echo $__env->yieldContent('container'); ?>">
            <div class="vironeer-page-body">
                <div class="py-4 g-4">
                    <div class="row align-items-center">
                        <div class="col">
                            <?php echo $__env->make('admin.includes.breadcrumb', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        </div>
                        <div class="col-auto">
                            <?php if (! empty(trim($__env->yieldContent('back')))): ?>
                                <a href="<?php echo $__env->yieldContent('back'); ?>" class="btn btn-secondary"><i
                                        class="fas fa-arrow-left me-2"></i><?php echo e(admin_lang('Back')); ?></a>
                            <?php endif; ?>
                            <?php if (! empty(trim($__env->yieldContent('access')))): ?>
                                <div class="dropdown">
                                    <button class="btn btn-secondary dropdown-toggle" type="button"
                                        id="dropdownMenuButton1" data-bs-toggle="dropdown" aria-expanded="false">
                                        <?php echo $__env->yieldContent('access'); ?>
                                    </button>
                                    <ul class="dropdown-menu" aria-labelledby="dropdownMenuButton1">
                                        <li><a class="dropdown-item"
                                                href="<?php echo e(route('admin.settings.general')); ?>"><?php echo e(admin_lang('General Settings')); ?></a>
                                        </li>
                                        <li><a class="dropdown-item"
                                                href="<?php echo e(route('admin.settings.pages.index')); ?>"><?php echo e(admin_lang('Website Pages')); ?></a>
                                        </li>
                                        <li><a class="dropdown-item"
                                                href="<?php echo e(route('admin.settings.languages.index')); ?>"><?php echo e(admin_lang('Languages')); ?></a>
                                        </li>
                                    </ul>
                                </div>
                            <?php endif; ?>
                            <?php if(request()->routeIs('admin.system.index')): ?>
                                <a href="<?php echo e($system->profile); ?>" target="_blank" class="btn btn-secondary btn-lg"><i
                                        class="far fa-question-circle me-2"></i><?php echo e(admin_lang('Get Help')); ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php echo $__env->yieldContent('content'); ?>
            </div>
        </div>
        <?php echo $__env->make('admin.includes.footer', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    </div>
    <?php echo $__env->make('admin.includes.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</body>

</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\layouts\application.blade.php ENDPATH**/ ?>