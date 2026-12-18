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
            <div class="vironeer-page-body px-1 px-sm-2 px-xxl-0">
                <div class="py-4 g-4">
                    <div class="row align-items-center">
                        <div class="col">
                            <?php echo $__env->make('admin.includes.breadcrumb', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        </div>
                        <div class="col-auto">
                            <?php if (! empty(trim($__env->yieldContent('back')))): ?>
                                <a href="<?php echo $__env->yieldContent('back'); ?>" class="btn btn-secondary ms-2"><i
                                        class="fas fa-arrow-left me-2"></i><?php echo e(admin_lang('Back')); ?></a>
                            <?php endif; ?>
                            <?php if(request()->routeIs('admin.advertisements.index') && !empty($headAd?->id)): ?>
                                <a href="<?php echo e(route('admin.advertisements.edit', $headAd->id)); ?>" class="btn btn-blue"><i
                                        class="fa fa-code me-2"></i><?php echo e(admin_lang('Head Code')); ?></a>
                            <?php endif; ?>
                            <?php if (! empty(trim($__env->yieldContent('language')))): ?>
                                <div class="dropdown d-inline ms-2">
                                    <button class="btn btn-secondary dropdown-toggle" type="button"
                                        id="dropdownMenuButton1" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa fa-globe me-2"></i><?php echo e($active); ?>

                                    </button>
                                    <ul class="dropdown-menu" aria-labelledby="dropdownMenuButton1">
                                        <?php $__currentLoopData = $adminLanguages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $adminLanguage): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <li><a class="dropdown-item <?php if($adminLanguage->name == $active): ?> active <?php endif; ?>"
                                                    href="?lang=<?php echo e($adminLanguage->code); ?>"><?php echo e($adminLanguage->name); ?></a>
                                            </li>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                            <?php if (! empty(trim($__env->yieldContent('modal')))): ?>
                                <button type="button" class="btn btn-dark ms-2" data-bs-toggle="modal"
                                    data-bs-target="#viewModal">
                                    <?php echo $__env->yieldContent('modal'); ?>
                                </button>
                            <?php endif; ?>
                            <?php if (! empty(trim($__env->yieldContent('custom_buttons')))): ?>
                                <?php echo $__env->yieldContent('custom_buttons'); ?>
                            <?php endif; ?>
                            <?php if (! empty(trim($__env->yieldContent('link')))): ?>
                                <a href="<?php echo $__env->yieldContent('link'); ?>" class="btn btn-primary ms-2"><i class="fa fa-plus"></i></a>
                            <?php endif; ?>
                            <?php if (! empty(trim($__env->yieldContent('add_modal')))): ?>
                                <button type="button" class="btn btn-primary ms-2" data-bs-toggle="modal"
                                    data-bs-target="#addModal">
                                    <i class="fa fa-plus me-2"></i><?php echo $__env->yieldContent('add_modal'); ?>
                                </button>
                            <?php endif; ?>
                            <?php if(request()->routeIs('admin.notifications.index')): ?>
                                <a class="vironeer-link-confirm btn btn-outline-success ms-2"
                                    href="<?php echo e(route('admin.notifications.readall')); ?>"><?php echo e(admin_lang('Make All as Read')); ?></a>
                                <form class="d-inline ms-2" action="<?php echo e(route('admin.notifications.deleteallread')); ?>"
                                    method="POST">
                                    <?php echo csrf_field(); ?>
                                    <?php echo method_field('DELETE'); ?>
                                    <button class="vironeer-able-to-delete btn btn-outline-danger">
                                        <?php echo e(admin_lang('Delete All Read')); ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="row g-3 g-xl-3">
                    <div class="col">
                        <?php echo $__env->yieldContent('content'); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php echo $__env->make('admin.includes.footer', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    </div>
    <?php echo $__env->make('admin.includes.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</body>

</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\layouts\grid.blade.php ENDPATH**/ ?>