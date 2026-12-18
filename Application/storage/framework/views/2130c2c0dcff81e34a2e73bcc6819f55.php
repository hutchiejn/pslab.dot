
<?php $__env->startSection('title', admin_lang('Edit SEO Configuration for ' . $configuration->lang . ' language')); ?>
<?php $__env->startSection('section', admin_lang('Settings')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('back', route('admin.settings.seo.index')); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.settings.seo.update', $configuration->id)); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <?php echo method_field('PUT'); ?>
        <div class="card">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Language')); ?> :<span class="red">*</span></label>
                    <select name="lang" class="form-select select2" required>
                        <option></option>
                        <?php $__currentLoopData = $languages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $language): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($language->code); ?>" <?php if($configuration->lang == $language->code): ?> selected <?php endif; ?>>
                                <?php echo e($language->name); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Site Title')); ?> :<span class="red">*</span></label>
                    <input type="text" name="title" class="form-control"
                        placeholder="Title must be within 70 Characters" value="<?php echo e($configuration->title); ?>" required>
                </div>
                <div class="row">
                    <div class="col-lg-6">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Site Description')); ?> :<span
                                    class="red">*</span></label>
                            <textarea name="description" class="form-control" rows="6" placeholder="Description must be within 150 Characters"
                                required><?php echo e($configuration->description); ?></textarea>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Site Keywords')); ?> : <span
                                    class="red">*</span></label>
                            <textarea id="keywords" name="keywords" class="form-control" rows="6" placeholder="keyword1, keyword2, keyword3"
                                required><?php echo e($configuration->keywords); ?></textarea>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Allow robots to index your website')); ?>? : <span
                                    class="red">*</span></label>
                            <select name="robots_index" class="form-select" required>
                                <option value="index" <?php if($configuration->robots_index == 'index'): ?> selected <?php endif; ?>>
                                    <?php echo e(admin_lang('Yes')); ?></option>
                                <option value="noindex" <?php if($configuration->robots_index == 'noindex'): ?> selected <?php endif; ?>>
                                    <?php echo e(admin_lang('No')); ?></option>
                            </select>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Allow robots to follow all links')); ?>? : <span
                                    class="red">*</span></label>
                            <select name="robots_follow_links" class="form-select" required>
                                <option value="follow" <?php if($configuration->robots_follow_links == 'follow'): ?> selected <?php endif; ?>>
                                    <?php echo e(admin_lang('Yes')); ?></option>
                                <option value="nofollow" <?php if($configuration->robots_follow_links == 'nofollow'): ?> selected <?php endif; ?>>
                                    <?php echo e(admin_lang('No')); ?></option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\settings\seo\edit.blade.php ENDPATH**/ ?>