
<?php $__env->startSection('title', $navbarMenu->name); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('back', route('admin.navbarMenu.index')); ?>
<?php $__env->startSection('content'); ?>
    <div class="card custom-card mb-3">
        <div class="card-body">
            <form id="vironeer-submited-form" action="<?php echo e(route('admin.navbarMenu.update', $navbarMenu->id)); ?>" method="POST">
                <?php echo csrf_field(); ?>
                <?php echo method_field('PUT'); ?>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Language')); ?> :<span class="red">*</span></label>
                    <select name="lang" class="form-select select2" required>
                        <option value="" selected disabled><?php echo e(admin_lang('Choose')); ?></option>
                        <?php $__currentLoopData = $adminLanguages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $adminLanguage): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($adminLanguage->code); ?>" <?php if(old('lang', $navbarMenu->lang) == $adminLanguage->code): ?> selected <?php endif; ?>>
                                <?php echo e($adminLanguage->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Name')); ?> : <span class="red">*</span></label>
                    <input type="text" name="name" class="form-control" value="<?php echo e(old('name', $navbarMenu->name)); ?>" required>
                </div>
                <div class="mb-2">
                    <label class="form-label"><?php echo e(admin_lang('Link')); ?> : <span class="red">*</span></label>
                    <input type="text" name="link" class="form-control" placeholder="/"
                        value="<?php echo e(old('link', $navbarMenu->link)); ?>" required>
                </div>
                <?php echo $__env->make('admin.navigation.navbarMenu.presentation-fields', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            </form>
        </div>
    </div>
    <div class="note note-warning">
        <h5><?php echo e(admin_lang('Ready pages')); ?></h5>
        <?php if($settings->actions->features_page): ?>
            <li class="mb-1"><strong><?php echo e(admin_lang('Features')); ?></strong> : <a href="<?php echo e(route('features')); ?>"
                    target="_blank"><?php echo e(route('features')); ?></a>
            </li>
        <?php endif; ?>
        <li class="mb-1"><strong><?php echo e(admin_lang('Pricing')); ?></strong> : <a href="<?php echo e(route('pricing')); ?>"
                target="_blank"><?php echo e(route('pricing')); ?></a>
        </li>
        <?php if($settings->actions->faqs_status): ?>
            <li class="mb-1"><strong><?php echo e(admin_lang('FAQs')); ?></strong> : <a href="<?php echo e(route('faqs')); ?>"
                    target="_blank"><?php echo e(route('faqs')); ?></a>
            </li>
        <?php endif; ?>
        <?php if($settings->actions->blog_status): ?>
            <li class="mb-1"><strong><?php echo e(admin_lang('Blog')); ?></strong> : <a href="<?php echo e(route('blog.index')); ?>"
                    target="_blank"><?php echo e(route('blog.index')); ?></a>
            </li>
        <?php endif; ?>
        <?php if($settings->actions->contact_page): ?>
            <li><strong><?php echo e(admin_lang('Contact')); ?></strong> : <a href="<?php echo e(route('contact')); ?>"
                    target="_blank"><?php echo e(route('contact')); ?></a>
            </li>
        <?php endif; ?>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\navigation\navbarMenu\edit.blade.php ENDPATH**/ ?>