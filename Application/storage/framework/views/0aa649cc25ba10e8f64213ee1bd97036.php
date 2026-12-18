<?php $__env->startSection('title', $material->exists ? 'Edit Marketing Material' : 'Upload Marketing Material'); ?>
<?php $__env->startSection('back', route('admin.affiliates.materials.index')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('content'); ?>
    <?php if($errors->any()): ?><div class="alert alert-danger" role="alert"><strong>Please review the upload.</strong><ul class="mb-0"><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($error); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul></div><?php endif; ?>
    <form id="vironeer-submited-form" method="POST" enctype="multipart/form-data" action="<?php echo e($material->exists ? route('admin.affiliates.materials.update', $material) : route('admin.affiliates.materials.store')); ?>">
        <?php echo csrf_field(); ?> <?php if($material->exists): ?> <?php echo method_field('PUT'); ?> <?php endif; ?>
        <div class="card custom-card mb-3"><div class="card-body p-4">
            <h2 class="h5 mb-4">Creative information</h2>
            <div class="mb-3"><label for="material-title" class="form-label">Title <span class="text-danger">*</span></label><input id="material-title" name="title" class="form-control form-control-lg <?php $__errorArgs = ['title'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" required maxlength="160" value="<?php echo e(old('title', $material->title)); ?>"></div>
            <div class="mb-3"><label for="material-description" class="form-label">Description</label><textarea id="material-description" name="description" rows="3" maxlength="2000" class="form-control"><?php echo e(old('description', $material->description)); ?></textarea></div>
            <div class="row g-3"><div class="col-md-6"><label for="material-category" class="form-label">Category <span class="text-danger">*</span></label><select id="material-category" name="category" class="form-select" required><option value="">Choose a category</option><?php $__currentLoopData = \App\Models\AffiliateMaterial::CATEGORIES; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($key); ?>" <?php if(old('category', $material->category) === $key): echo 'selected'; endif; ?>><?php echo e($label); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
            <div class="col-md-6"><label for="material-visibility" class="form-label">Visibility</label><select id="material-visibility" name="is_published" class="form-select"><option value="0" <?php if(!old('is_published', $material->is_published)): echo 'selected'; endif; ?>>Unpublished</option><option value="1" <?php if(old('is_published', $material->is_published)): echo 'selected'; endif; ?>>Published to affiliates</option></select></div></div>
        </div></div>
        <div class="card custom-card"><div class="card-body p-4">
            <h2 class="h5 mb-3">Files</h2>
            <div class="mb-4"><label for="material-file" class="form-label"><?php echo e($material->exists ? 'Replace creative (optional)' : 'Creative file *'); ?></label><input id="material-file" type="file" name="creative" accept=".png,.jpg,.jpeg,.webp,.pdf" class="form-control <?php $__errorArgs = ['creative'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" <?php if(!$material->exists): echo 'required'; endif; ?> aria-describedby="creative-help"><small id="creative-help" class="text-muted">PNG, JPG, WEBP or PDF. Maximum 20 MB. File format, size and image dimensions are recorded automatically.</small></div>
            <div class="mb-3"><label for="material-thumbnail" class="form-label">Thumbnail (optional)</label><input id="material-thumbnail" type="file" name="thumbnail" accept=".png,.jpg,.jpeg,.webp" class="form-control" aria-describedby="thumbnail-help"><small id="thumbnail-help" class="text-muted">PNG, JPG or WEBP, up to 2 MB and 6000 × 6000 px. Without a thumbnail, images preview themselves and PDFs use a document icon.</small></div>
            <?php if($material->exists): ?><p class="mb-0"><a href="<?php echo e(route('admin.affiliates.materials.preview', $material)); ?>" target="_blank" rel="noopener">Preview current creative</a> · <?php echo e(strtoupper($material->format)); ?></p><?php endif; ?>
        </div></div>
    </form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\affiliates\materials\form.blade.php ENDPATH**/ ?>