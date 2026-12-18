
<?php $__env->startSection('title', $active . ' ' . admin_lang('Navbar Menu')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('link', route('admin.navbarMenu.create')); ?>
<?php $__env->startSection('language', true); ?>
<?php if($navbarMenuLinks->count() == 0): ?>
    <?php $__env->startSection('btn_action', 'disabled'); ?>
<?php endif; ?>
<?php $__env->startSection('content'); ?>
    <div class="card mb-3">
        <div class="card-body">
            <h5 class="mb-2"><?php echo e(admin_lang('Shared public and user navigation')); ?></h5>
            <p class="mb-2 text-muted"><?php echo e(admin_lang('Drag links to reorder or group them, then save. Edit each link to choose its placement and audience.')); ?></p>
            <p class="mb-0 small"><?php echo e(admin_lang('Automatic preserves the standard layout. Primary promotes a link in saved tree order; More keeps it in secondary navigation. Group visibility applies to its children. Move or remove child links before deleting a group. Fixed workspace and account controls remain protected.')); ?></p>
        </div>
    </div>
    <?php if($navbarMenuLinks->count() > 0): ?>
        <form id="vironeer-submited-form" action="<?php echo e(route('admin.navbarMenu.nestable')); ?>" method="POST">
            <?php echo csrf_field(); ?>
            <input name="ids" id="ids" type="hidden" value="<?php echo e(json_encode($menuTree)); ?>">
            <input type="hidden" name="lang" value="<?php echo e($activeLanguageCode); ?>">
        </form>
        <div class="card border-0">
            <div class="dd nestable">
                <ol class="dd-list">
                    <?php $__currentLoopData = $navbarMenuLinks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $navbarMenuLink): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <li class="dd-item" data-id="<?php echo e($navbarMenuLink->id); ?>">
                            <div class="dd-handle">
                                <span class="drag-indicator"></span>
                                <span class="dd-title"><?php echo e($navbarMenuLink->name); ?></span>
                                <?php echo $__env->make('admin.navigation.navbarMenu.presentation-badges', ['menu' => $navbarMenuLink], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                                <div class="dd-nodrag ms-auto">
                                    <a href="<?php echo e(route('admin.navbarMenu.edit', $navbarMenuLink->id)); ?>"
                                        class="btn btn-sm btn-blue me-2"><i class="fa fa-edit"></i></a>
                                    <form class="d-inline"
                                        action="<?php echo e(route('admin.navbarMenu.destroy', $navbarMenuLink->id)); ?>"
                                        method="POST">
                                        <?php echo method_field('DELETE'); ?>
                                        <?php echo csrf_field(); ?>
                                        <button class="vironeer-able-to-delete btn btn-sm btn-danger"><i
                                                class="far fa-trash-alt"></i></button>
                                    </form>
                                </div>
                            </div>
                            <?php if(count($navbarMenuLink->children)): ?>
                                <ol class="dd-list">
                                    <?php $__currentLoopData = $navbarMenuLink->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $child): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <li class="dd-item" data-id="<?php echo e($child->id); ?>">
                                            <div class="dd-handle">
                                                <span class="drag-indicator"></span>
                                                <span class="dd-title"><?php echo e($child->name); ?></span>
                                                <?php echo $__env->make('admin.navigation.navbarMenu.presentation-badges', ['menu' => $child], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                                                <div class="dd-nodrag ms-auto">
                                                    <a href="<?php echo e(route('admin.navbarMenu.edit', $child->id)); ?>"
                                                        class="btn btn-sm btn-blue me-2"><i class="fa fa-edit"></i></a>
                                                    <form class="d-inline"
                                                        action="<?php echo e(route('admin.navbarMenu.destroy', $child->id)); ?>"
                                                        method="POST">
                                                        <?php echo method_field('DELETE'); ?>
                                                        <?php echo csrf_field(); ?>
                                                        <button class="vironeer-able-to-delete btn btn-sm btn-danger"><i
                                                                class="far fa-trash-alt"></i></button>
                                                    </form>
                                                </div>
                                            </div>
                                        </li>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </ol>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </ol>
            </div>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="card-body">
                <?php echo $__env->make('admin.includes.empty', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            </div>
        </div>
    <?php endif; ?>
    <?php if($navbarMenuLinks->count() > 0): ?>
        <?php $__env->startPush('styles_libs'); ?>
            <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/jquery/nestable/jquery.nestable.min.css')); ?>">
        <?php $__env->stopPush(); ?>
        <?php $__env->startPush('scripts_libs'); ?>
            <script src="<?php echo e(asset('assets/vendor/libs/jquery/nestable/jquery.nestable.min.js')); ?>"></script>
        <?php $__env->stopPush(); ?>
    <?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\navigation\navbarMenu\index.blade.php ENDPATH**/ ?>