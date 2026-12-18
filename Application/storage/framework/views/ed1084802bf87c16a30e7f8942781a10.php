
<?php $__env->startSection('section', admin_lang('Blog')); ?>
<?php $__env->startSection('title', $article->title); ?>
<?php $__env->startSection('back', route('articles.index')); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('articles.update', $article->id)); ?>" method="POST"
        enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <?php echo method_field('PUT'); ?>
        <div class="row">
            <div class="col-lg-8">
                <div class="card p-2 mb-3">
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Article title')); ?> : <span
                                    class="red">*</span></label>
                            <input type="text" name="title" id="create_slug" class="form-control"
                                value="<?php echo e(old('title', $article->title)); ?>" required />
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Slug')); ?> : <span class="red">*</span></label>
                            <div class="input-group vironeer-input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><?php echo e($article->silo_path ? 'Blog alias' : url('blog/articles/') . '/'); ?></span>
                                </div>
                                <input type="text" name="slug" class="form-control" value="<?php echo e(old('slug', $article->slug)); ?>"
                                    required />
                            </div>
                        </div>
                        <?php echo $__env->make('admin.blog.articles.partials.content-editor', ['content' => old('content', $article->content)], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card p-2 mb-3">
                    <div class="card-body">
                        <div class="vironeer-file-preview-box mb-3 bg-light p-5 text-center">
                            <div class="file-preview-box mb-3 <?php echo e($article->image ? '' : 'd-none'); ?>">
                                <img id="filePreview" src="<?php echo e($article->coverUrl()); ?>" class="rounded-3 w-100"
                                    height="160px">
                            </div>
                            <button id="selectFileBtn" type="button"
                                class="btn btn-secondary mb-2"><?php echo e($article->image ? 'Replace cover' : 'Choose cover'); ?></button>
                            <input id="selectedFileInput" type="file" name="image"
                                accept="image/png, image/jpg, image/jpeg" hidden>
                            <small class="text-muted d-block"><?php echo e(admin_lang('Allowed (PNG, JPG, JPEG)')); ?></small>
                            <small
                                class="text-muted d-block"><?php echo e(admin_lang('Image will be resized into (1280x720)')); ?></small>
                            <small class="text-muted d-block">Selecting a new cover replaces the current image only after a successful save.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Language')); ?> :<span class="red">*</span></label>
                            <select id="articleLang" name="lang" class="form-select select2" required>
                                <option></option>
                                <?php $__currentLoopData = $adminLanguages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $adminLanguage): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($adminLanguage->code); ?>"
                                        <?php if(old('lang', $article->lang) == $adminLanguage->code): ?> selected <?php endif; ?>>
                                        <?php echo e($adminLanguage->name); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Article category')); ?> : <span
                                    class="red">*</span></label>
                            <select id="articleCategory" name="category" class="form-select" required>
                                <option value="" selected disabled><?php echo e(admin_lang('Choose')); ?></option>
                                <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $category): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($category->id); ?>" <?php if(old('category', $article->category_id) == $category->id): ?> selected <?php endif; ?>>
                                        <?php echo e($category->name); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                        <?php echo $__env->make('admin.blog.articles.partials.publishing', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        <?php echo $__env->make('admin.blog.articles.partials.editorial', ['article' => $article], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        <div class="mb-0">
                            <label class="form-label"><?php echo e(admin_lang('Short description')); ?></label>
                            <textarea name="short_description" rows="6" class="form-control"
                                placeholder="<?php echo e(admin_lang('50 to 200 character at most')); ?>"><?php echo e(old('short_description', $article->short_description)); ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\blog\articles\edit.blade.php ENDPATH**/ ?>